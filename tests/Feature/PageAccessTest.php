<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use App\Models\UserPageAccess;
use App\Services\Users\PageAccessService;
use App\Services\Users\UserManagementService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Pages per user (owner-approved 2026-11-28; PageAccessService): owners and
 * managers tick which sidebar pages each person has. Untouched, the role
 * decides, as before.
 */
class PageAccessTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Branch $other;

    private User $owner;

    private User $manager;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $make = fn (string $n) => Branch::create(['name' => $n, 'slug' => strtolower($n), 'phone' => '+233200000001', 'address' => 'A', 'lat' => 5.5, 'lng' => -0.1, 'opens_at' => '00:00', 'closes_at' => '23:59', 'is_active' => true]);
        $this->branch = $make('Osu');
        $this->other = $make('Madina');

        $this->owner = $this->make('owner', $this->branch);
        $this->manager = $this->make('manager', $this->branch);
        $this->cashier = $this->make('staff', $this->branch);
    }

    private function make(string $role, Branch $branch): User
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($branch->id);
        $user = User::factory()->create(['current_branch_id' => $branch->id]);
        $user->assignRole($role);

        return $user;
    }

    private function as(User $user): static
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);

        return $this->actingAs($user)->withSession(['current_branch_id' => $this->branch->id]);
    }

    private function tick(User $editor, User $target, array $pages): void
    {
        $this->as($editor)->put(route('dashboard.users.pages.update', $target), ['pages' => $pages])->assertRedirect()->assertSessionHasNoErrors();
        app()->forgetScopedInstances();
    }

    /** Every page as it is now, with one changed. */
    private function allAsNowWith(User $target, string $page, bool $on): array
    {
        return collect(app(PageAccessService::class)->ticksFor($this->owner, $target))->mapWithKeys(fn ($t) => [$t['key'] => $t['key'] === $page ? $on : $t['on']])->map(fn ($v) => $v ? '1' : '0')->all();
    }

    public function test_nobody_ticked_works_as_before(): void
    {
        $this->as($this->cashier)->get(route('dashboard.reports.index'))->assertOk();
        $this->as($this->cashier)->get(route('dashboard.market-lists.index'))->assertOk();
        $this->assertSame(0, UserPageAccess::count());
    }

    public function test_a_page_taken_away_leaves_the_menu_and_its_address_is_closed(): void
    {
        $this->tick($this->manager, $this->cashier, $this->allAsNowWith($this->cashier, 'reports', false));

        $this->as($this->cashier)->get(route('dashboard.reports.index'))->assertForbidden();
        $this->as($this->cashier)->get(route('dashboard.market-lists.index'))->assertOk()
            ->assertDontSee('href="'.route('dashboard.reports.index').'"', false);
        $this->assertSame(1, UserPageAccess::count(), 'only the difference is kept');
    }

    public function test_a_page_added_opens_that_page_and_nothing_else(): void
    {
        $this->as($this->cashier)->get(route('dashboard.promotions.index'))->assertForbidden();

        $this->tick($this->owner, $this->cashier, $this->allAsNowWith($this->cashier, 'promotions', true));

        $this->as($this->cashier)->get(route('dashboard.promotions.index'))->assertOk()
            ->assertSee('href="'.route('dashboard.promotions.index').'"', false);
        $this->as($this->cashier)->get(route('dashboard.customers.index'))->assertForbidden();
        $this->assertFalse($this->cashier->fresh()->can('promotions.manage'), 'only on the page itself');
    }

    public function test_ticking_back_to_the_role_leaves_no_record(): void
    {
        $this->tick($this->owner, $this->cashier, $this->allAsNowWith($this->cashier, 'reports', false));
        $this->tick($this->owner, $this->cashier, $this->allAsNowWith($this->cashier, 'reports', true));

        $this->assertSame(0, UserPageAccess::count());
    }

    public function test_who_can_tick_whom(): void
    {
        $pages = app(PageAccessService::class);
        $otherCashier = $this->make('staff', $this->other);
        $otherManager = $this->make('manager', $this->branch);

        $this->assertTrue($pages->canTick($this->manager, $this->cashier));
        $this->assertFalse($pages->canTick($this->manager, $otherCashier), 'not another branch\'s staff');
        $this->assertFalse($pages->canTick($this->manager, $otherManager), 'not another manager');
        $this->assertTrue($pages->canTick($this->owner, $this->manager));
        $this->assertFalse($pages->canTick($this->manager, $this->owner));
        $this->assertFalse($pages->canTick($this->cashier, $this->cashier));

        $this->as($this->manager)->put(route('dashboard.users.pages.update', $otherManager), ['pages' => []])->assertForbidden();
        $this->as($this->manager)->get(route('dashboard.users.edit', $this->cashier))->assertOk()->assertSee('Save pages');
    }

    public function test_new_staff_start_with_the_owners_default_pages(): void
    {
        $made = app(UserManagementService::class)->create(['name' => 'Esi', 'email' => 'esi@example.test'], 'staff', $this->branch->id)['user'];
        $made->forceFill(['must_change_password' => false, 'current_branch_id' => $this->branch->id])->save();
        app()->forgetScopedInstances();

        $this->as($made)->get(route('dashboard.market-lists.index'))->assertForbidden();
        $this->as($made)->get(route('dashboard.reports.index'))->assertOk();
        $this->as($this->cashier)->get(route('dashboard.market-lists.index'))->assertOk();
    }
}
