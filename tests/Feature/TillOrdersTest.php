<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\Data\PlaceOrderData;
use App\Services\Orders\Data\PlaceOrderItemData;
use App\Services\Orders\OrderCreationService;
use App\Services\Orders\OrderStateMachine;
use App\Services\Settings\BusinessType;
use App\Services\Settings\SettingsService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Owner's page updates, second group (2026-11-28): Counter as a fulfilment
 * type for pharmacies and shops; till orders off the Orders tab (always for
 * a pharmacy or shop, a restaurant's choice); handed-over orders leave the
 * board; the cash question at the till as a setting.
 */
class TillOrdersTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private MenuItem $item;

    private User $staff;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->branch = Branch::create([
            'name' => 'Osu', 'slug' => 'osu', 'phone' => '+233200000001', 'address' => 'A',
            'lat' => 5.5, 'lng' => -0.1, 'opens_at' => '00:00', 'closes_at' => '23:59', 'is_active' => true,
        ]);
        $category = Category::create(['name' => 'Wraps', 'slug' => 'wraps']);
        $this->item = MenuItem::create(['category_id' => $category->id, 'name' => 'Wrap', 'slug' => 'wrap', 'base_price' => 5000, 'is_active' => true]);
        $this->branch->menuItems()->attach($this->item->id, ['is_available' => true]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $this->staff = User::factory()->create();
        $this->staff->assignRole('staff');
        $this->owner = User::factory()->create();
        $this->owner->assignRole('owner');
    }

    private function order(string $fulfilment, string $channel = 'pos'): Order
    {
        return app(OrderCreationService::class)->create(new PlaceOrderData(
            customerPhone: '+233241111111', customerName: 'Ama', branchId: $this->branch->id,
            fulfilmentType: $fulfilment, paymentMethod: 'cash',
            items: [new PlaceOrderItemData(menuItemId: $this->item->id, quantity: 1, optionQuantities: [])],
            channel: $channel,
            actorType: $channel === 'pos' ? 'staff' : null,
            actorId: $channel === 'pos' ? $this->staff->id : null,
        ));
    }

    private function board(): array
    {
        return collect($this->actingAs($this->staff)->withSession(['current_branch_id' => $this->branch->id])
            ->getJson(route('dashboard.orders.data'))->assertOk()->json('data'))->pluck('id')->all();
    }

    private function placeAtTill(string $fulfilment)
    {
        $till = $this->actingAs($this->staff)->withSession(['current_branch_id' => $this->branch->id]);
        $till->postJson(route('dashboard.pos.cart.add'), ['menu_item_id' => $this->item->id, 'quantity' => 1, 'option_ids' => []]);

        return $till->postJson(route('dashboard.pos.orders.store'), ['fulfilment_type' => $fulfilment, 'payment_method' => 'cash']);
    }

    public function test_counter_is_a_shops_and_pharmacys_and_dine_in_a_restaurants(): void
    {
        app(BusinessType::class)->set(BusinessType::SHOP);
        $this->placeAtTill('dine_in')->assertStatus(422);
        $this->placeAtTill('counter')->assertOk();
        $this->assertSame(['counter', 'dispatched', 'paid'], [Order::sole()->fulfilment_type, Order::sole()->status, Order::sole()->payment_status]);

        app(BusinessType::class)->set(BusinessType::RESTAURANT);
        $this->placeAtTill('counter')->assertStatus(422);
    }

    public function test_a_shops_till_sales_stay_off_the_orders_tab_and_its_website_orders_show(): void
    {
        app(BusinessType::class)->set(BusinessType::PHARMACY);
        $counter = $this->order('counter');
        $pickup = $this->order('pickup');
        $web = $this->order('pickup', 'web');

        $this->assertSame(['dispatched', 'dispatched'], [$counter->status, $pickup->status]);
        $this->assertSame([$web->id], $this->board());
    }

    public function test_a_restaurant_shows_till_orders_unless_it_chooses_not_to(): void
    {
        $paid = $this->order('pickup');
        $this->assertContains($paid->id, $this->board(), 'off by default: a restaurant sees every order');

        app(SettingsService::class)->setBool(SettingsService::TILL_ORDERS_OFF_BOARD, true);
        $later = $this->order('pickup');
        $this->assertNotContains($later->id, $this->board());

        // With a kitchen screen: the kitchen's Ready finishes it.
        $states = app(OrderStateMachine::class);
        foreach (['accepted', 'preparing', 'ready'] as $to) {
            $later = $states->transition($later->fresh(), $to, 'staff', $this->staff->id);
        }
        $this->assertSame('dispatched', $later->fresh()->status);
        $this->assertSame('till_order', $later->events()->latest('id')->first()->meta['action']);

        // Without one: done as it's paid.
        app(SettingsService::class)->setBranchKitchenScreen($this->branch->id, false);
        $this->assertSame('dispatched', $this->order('pickup')->status);
    }

    public function test_the_cash_question_is_the_owners_choice_and_on_by_default(): void
    {
        $settings = app(SettingsService::class);
        $this->assertTrue($settings->confirmsCash());

        $this->actingAs($this->owner)->withSession(['current_branch_id' => $this->branch->id])
            ->get(route('dashboard.settings.index'))->assertOk()->assertSee('Ask the cashier to confirm the cash is received')->assertSee('Keep till orders off the Orders tab');

        $settings->setBool(SettingsService::CONFIRM_CASH, false);
        $this->assertFalse($settings->confirmsCash());
    }
}
