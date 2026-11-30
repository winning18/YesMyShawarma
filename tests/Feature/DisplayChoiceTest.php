<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use App\Services\Settings\BusinessType;
use App\Services\Users\DisplayChoiceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Display choices (owner-approved 2026-11-30; DisplayChoiceService): large
 * tiles, small tiles or a list on Item availability, the Menu Editor or
 * Products list and a restaurant's till, chosen per person and kept for
 * every device. Until someone picks, each screen shows what it always has.
 */
class DisplayChoiceTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->branch = Branch::create(['name' => 'Osu', 'slug' => 'osu', 'phone' => '+233200000001', 'address' => 'A', 'lat' => 5.5, 'lng' => -0.1, 'opens_at' => '00:00', 'closes_at' => '23:59', 'is_active' => true]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $this->owner = User::factory()->create(['current_branch_id' => $this->branch->id]);
        $this->owner->assignRole('owner');
    }

    private function as(User $user): static
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);

        return $this->actingAs($user)->withSession(['current_branch_id' => $this->branch->id]);
    }

    public function test_every_screen_starts_on_todays_display(): void
    {
        $displays = app(DisplayChoiceService::class);

        $this->assertSame('large', $displays->for($this->owner, 'availability'));
        $this->assertSame('large', $displays->for($this->owner, 'products'), 'a restaurant menu: its cards');
        $this->assertSame('large', $displays->for($this->owner, 'till'));

        app(BusinessType::class)->set('shop');
        $this->assertSame('list', app(DisplayChoiceService::class)->for($this->owner, 'products'), 'a shop: its product table');

        $this->as($this->owner)->get(route('dashboard.menu-items.availability'))->assertOk()
            ->assertSee("displayChoice('availability', 'large')", false)->assertSee('Small tiles');
    }

    public function test_a_choice_is_saved_and_shown_next_time(): void
    {
        $this->as($this->owner)->putJson(route('display-choices.update'), ['screen' => 'availability', 'format' => 'small'])
            ->assertOk()->assertJson(['format' => 'small']);
        $this->as($this->owner)->putJson(route('display-choices.update'), ['screen' => 'products', 'format' => 'list'])->assertOk();

        $this->assertSame(['availability' => 'small', 'products' => 'list'], $this->owner->fresh()->display_choices);
        $this->as($this->owner->fresh())->get(route('dashboard.menu-items.availability'))
            ->assertSee("displayChoice('availability', 'small')", false);
        $this->as($this->owner->fresh())->get(route('dashboard.menu-items.index'))
            ->assertSee("displayChoice('products', 'list')", false);
    }

    public function test_choosing_the_usual_display_keeps_no_record(): void
    {
        $this->as($this->owner)->putJson(route('display-choices.update'), ['screen' => 'till', 'format' => 'list']);
        $this->as($this->owner)->putJson(route('display-choices.update'), ['screen' => 'till', 'format' => 'large']);

        $this->assertNull($this->owner->fresh()->display_choices);
    }

    public function test_unknown_screens_and_formats_are_refused(): void
    {
        $this->as($this->owner)->putJson(route('display-choices.update'), ['screen' => 'reports', 'format' => 'small'])->assertUnprocessable();
        $this->as($this->owner)->putJson(route('display-choices.update'), ['screen' => 'till', 'format' => 'huge'])->assertUnprocessable();
        $this->assertNull($this->owner->fresh()->display_choices);
    }

    public function test_guests_cant_save_a_choice(): void
    {
        $this->putJson(route('display-choices.update'), ['screen' => 'till', 'format' => 'small'])->assertUnauthorized();
    }

    public function test_a_shops_product_list_offers_tiles_too(): void
    {
        app(BusinessType::class)->set('shop');

        $this->as($this->owner)->get(route('dashboard.menu-items.index'))->assertOk()
            ->assertSee("displayChoice('products', 'list')", false)->assertSee('Large tiles');
    }
}
