<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Refund;
use App\Models\Shift;
use App\Models\User;
use App\Services\Modules\ModuleService;
use App\Services\Navigation\AttentionService;
use App\Services\Navigation\SectionTabs;
use App\Services\Settings\BusinessType;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Navigation (owner, 2026-11-30): Products, Stock and Settings as one link
 * with tabs; "Back to …" on inner pages; dark mode and the alert bell in the
 * top bar; the Dashboard's Needs attention panel.
 */
class NavigationTabsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BusinessType::class)->set(BusinessType::SHOP);
        $this->branch = Branch::create(['name' => 'Osu', 'slug' => 'osu', 'phone' => '+233200000001', 'address' => 'A', 'lat' => 5.6, 'lng' => -0.1, 'opens_at' => '00:00', 'closes_at' => '23:59', 'is_active' => true, 'is_accepting_orders' => true]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $this->owner = User::factory()->create();
        $this->owner->assignRole('owner');
    }

    private function as(User $user): static
    {
        return $this->actingAs($user)->withSession(['current_branch_id' => $this->branch->id]);
    }

    public function test_stock_settings_and_products_are_one_link_each_opening_their_first_tab(): void
    {
        $html = $this->as($this->owner)->get(route('dashboard.inventory.suppliers.index'))->assertOk()->getContent();

        // One sidebar link each, to the first tab.
        $this->assertStringContainsString('href="'.route('dashboard.menu-items.index').'"', $html);
        $this->assertStringContainsString('href="'.route('dashboard.inventory.index').'"', $html);
        $this->assertStringContainsString('href="'.route('dashboard.business-profile.edit').'"', $html);
        $this->assertStringNotContainsString('inventoryOpen', $html);
        $this->assertStringNotContainsString('settingsOpen', $html);

        // The Stock tabs, in the old sidebar order, with Suppliers current.
        $this->assertMatchesRegularExpression('/Stock levels.*Purchase orders.*aria-current="page"[^>]*>Suppliers<.*Stock counts.*Transfers.*Stock reports.*Expiry/s', $html);
    }

    public function test_a_managers_settings_opens_the_first_tab_they_may_see(): void
    {
        $manager = User::factory()->create();
        $manager->assignRole('manager');

        $first = app(SectionTabs::class)->firstUrl('settings', $manager);
        $this->assertNotSame(route('dashboard.business-profile.edit'), $first, 'Business profile is the owner\'s.');
        $this->as($manager)->get($first)->assertOk()->assertDontSee('>Business profile<', false);
    }

    public function test_inner_pages_link_back_to_their_list(): void
    {
        $category = Category::create(['name' => 'Grocery', 'slug' => 'grocery', 'is_active' => true]);
        $item = MenuItem::create(['category_id' => $category->id, 'name' => 'Rice', 'slug' => 'rice', 'base_price' => 1000, 'is_active' => true]);

        $this->as($this->owner)->get(route('dashboard.menu-items.edit', $item))->assertOk()
            ->assertSee('Back to Products')->assertSee('href="'.route('dashboard.menu-items.index').'"', false);
        $this->as($this->owner)->get(route('dashboard.inventory.suppliers.create'))->assertOk()->assertSee('Back to Suppliers');
        // A list itself has none.
        $this->as($this->owner)->get(route('dashboard.inventory.suppliers.index'))->assertOk()->assertDontSee('Back to Suppliers');
    }

    public function test_dark_mode_is_a_top_bar_button_not_in_the_user_card(): void
    {
        $html = $this->as($this->owner)->get(route('dashboard.inventory.index'))->assertOk()->getContent();

        $this->assertStringContainsString('Switch to dark mode', $html);
        $this->assertStringNotContainsString('data-switch name="dark"', $html);
    }

    public function test_needs_attention_lists_what_waits_and_the_bell_is_a_module(): void
    {
        app(BusinessType::class)->set(BusinessType::RESTAURANT);
        $customer = Customer::create(['phone' => '+233241111111', 'name' => 'Ama']);
        $order = Order::create(['reference' => 'WEB-1', 'track_token' => str_repeat('a', 32), 'customer_id' => $customer->id, 'branch_id' => $this->branch->id, 'fulfilment_type' => 'pickup', 'status' => 'paid', 'subtotal' => 1000, 'total' => 1000, 'payment_method' => 'cash', 'payment_status' => 'paid', 'channel' => 'web', 'placed_at' => now()]);
        $order->forceFill(['status' => 'paid'])->save();
        Refund::create(['order_id' => $order->id, 'branch_id' => $this->branch->id, 'amount' => 500, 'reason' => 'Cold', 'status' => Refund::STATUS_PENDING, 'requested_by' => $this->owner->id]);
        Shift::create(['user_id' => $this->owner->id, 'branch_id' => $this->branch->id, 'started_at' => now()->subDays(2)]);

        $this->as($this->owner)->get(route('dashboard.performance'))->assertOk()
            ->assertSee('Needs attention')->assertSee('1 refund to approve')->assertSee('1 website order not accepted yet')->assertSee('1 till still open from an earlier day');

        // The bell: off, none; on, with its count.
        app(ModuleService::class)->set(ModuleService::ALERT_BELL, false);
        $this->as($this->owner)->get(route('dashboard.performance'))->assertDontSee('Alerts:', false);
        app(ModuleService::class)->set(ModuleService::ALERT_BELL, true);
        $this->as($this->owner)->get(route('dashboard.performance'))->assertSee('Alerts: 3 things need attention');

        // A cashier sees only what they can act on: no refunds to approve.
        $cashier = User::factory()->create();
        $cashier->assignRole('staff');
        $items = collect(app(AttentionService::class)->items($cashier))->pluck('key');
        $this->assertNotContains('refunds', $items);
    }
}
