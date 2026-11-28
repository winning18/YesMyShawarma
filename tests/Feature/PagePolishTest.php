<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Owner's page updates, first group (2026-11-28): password eye buttons,
 * Help guides in sections, copy Monday's hours, Users as cards, and a
 * search on the Users, Menu and Item availability pages. The behaviour is
 * in the browser; these keep the pieces on the pages.
 */
class PagePolishTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->branch = Branch::create([
            'name' => 'Osu', 'slug' => 'osu', 'phone' => '+233241112222', 'address' => 'A',
            'lat' => 5.5, 'lng' => -0.1, 'opens_at' => '00:00', 'closes_at' => '23:59',
        ]);
        $category = Category::create(['name' => 'Rice Dishes', 'slug' => 'rice-dishes']);
        $item = MenuItem::create(['category_id' => $category->id, 'name' => 'Jollof Rice', 'slug' => 'jollof', 'base_price' => 4500, 'is_active' => true]);
        $this->branch->menuItems()->attach($item->id, ['is_available' => true]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $this->owner = User::factory()->create(['name' => 'Ama Owusu']);
        $this->owner->assignRole('owner');
    }

    private function asOwner(): static
    {
        return $this->actingAs($this->owner)->withSession(['current_branch_id' => $this->branch->id]);
    }

    public function test_password_boxes_get_an_eye_and_the_sign_in_keeps_its_own(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('data-reveal="off"', false)->assertSee('Show password');
    }

    public function test_the_users_page_is_searchable_cards(): void
    {
        $this->asOwner()->get(route('dashboard.users.index'))->assertOk()
            ->assertSee('Search by name, email, Staff ID, role or branch')
            ->assertSee('data-search="ama owusu', false)
            ->assertSee('AO');
    }

    public function test_the_menu_and_availability_pages_are_searchable(): void
    {
        foreach (['dashboard.menu-items.index', 'dashboard.menu-items.availability'] as $page) {
            $this->asOwner()->get(route($page))->assertOk()
                ->assertSee('data-search-group="rice dishes"', false)
                ->assertSee('data-search="jollof rice', false);
        }
    }

    public function test_working_hours_can_copy_mondays_hours(): void
    {
        $this->asOwner()->get(route('dashboard.working-hours.index'))->assertOk()->assertSee("Copy Monday's hours to every day");
    }

    public function test_help_guides_show_one_section_at_a_time(): void
    {
        $this->asOwner()->get(route('dashboard.help.show', 'staff'))->assertOk()
            ->assertSee('helpSections()', false)->assertSee('Next:');
    }
}
