<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\SerialNumber;
use App\Models\User;
use App\Services\Modules\ModuleService;
use App\Services\Printing\ReceiptService;
use App\Services\Settings\BusinessType;
use App\Services\Stock\PurchaseOrderService;
use App\Services\Stock\StockTransferService;
use App\Services\Users\PinService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Serial numbers and warranty (owner-approved 2026-11-28; plan step R9; the
 * serials module): scanned in, sold only by scanning, warranty on the
 * receipt, looked up, returned, transferred.
 */
class SerialsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Branch $other;

    private MenuItem $phone;

    private User $cashier;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BusinessType::class)->set(BusinessType::SHOP);
        $make = fn (string $n) => Branch::create(['name' => $n, 'slug' => strtolower($n), 'phone' => '+233200000001', 'address' => 'A', 'lat' => 5.6, 'lng' => -0.1, 'opens_at' => '00:00', 'closes_at' => '23:59', 'is_active' => true]);
        $this->branch = $make('Circle');
        $this->other = $make('Osu');
        $category = Category::create(['name' => 'Phones', 'slug' => 'phones']);
        $this->phone = MenuItem::create(['category_id' => $category->id, 'name' => 'Tecno Spark 20', 'slug' => 'spark-20', 'base_price' => 150000, 'barcode' => '690001', 'tracks_serials' => true, 'warranty_months' => 12, 'is_active' => true]);
        foreach ([$this->branch, $this->other] as $b) {
            $b->menuItems()->attach($this->phone->id, ['is_available' => true]);
        }

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $this->cashier = User::factory()->create();
        $this->cashier->assignRole('staff');
        $this->owner = User::factory()->create();
        $this->owner->assignRole('owner');
        app(PinService::class)->set($this->owner, '4321');
        $this->owner->refresh();
    }

    private function till(): static
    {
        return $this->actingAs($this->cashier)->withSession(['current_branch_id' => $this->branch->id]);
    }

    private function receive(array $serials): void
    {
        app(PurchaseOrderService::class)->receiveWithoutOrder($this->branch->id, null, [
            ['menu_item_id' => $this->phone->id, 'quantity' => count($serials), 'unit_cost' => '1200', 'serials' => implode("\n", $serials)],
        ], $this->owner);
    }

    public function test_each_unit_is_scanned_in_once(): void
    {
        $this->expectsMessage(fn () => $this->receive([]) ?? null, '1 serial for 2 units', fn () => app(PurchaseOrderService::class)->receiveWithoutOrder($this->branch->id, null, [['menu_item_id' => $this->phone->id, 'quantity' => 2, 'unit_cost' => '1', 'serials' => '35000001']], $this->owner));
        $this->receive(['35000001', '35000002']);
        $this->assertSame(2, SerialNumber::where('status', SerialNumber::IN_STOCK)->count());

        $this->expectsMessage(null, 'already in the system', fn () => $this->receive(['35000002']));
    }

    public function test_a_phone_is_sold_only_by_scanning_its_serial_with_warranty_on_the_receipt(): void
    {
        $this->receive(['35000001', '35000002']);

        $this->till()->postJson(route('dashboard.pos.scan'), ['code' => '690001'])->assertStatus(422)
            ->assertJsonPath('errors.code.0', 'Tecno Spark 20 has serial numbers: scan the serial or IMEI on the unit, not the box barcode.');
        $this->till()->postJson(route('dashboard.pos.add-product'), ['menu_item_id' => $this->phone->id, 'quantity' => 1])->assertStatus(422);

        $this->till()->postJson(route('dashboard.pos.scan'), ['code' => '35000002'])->assertOk()->assertJsonPath('added', 'Tecno Spark 20 · 35000002');
        $this->till()->postJson(route('dashboard.pos.scan'), ['code' => '35000002'])->assertStatus(422)->assertJsonPath('errors.code.0', '35000002 is already in this sale.');
        $this->till()->postJson(route('dashboard.pos.orders.store'), ['fulfilment_type' => 'pickup', 'payment_method' => 'cash'])->assertOk();

        $sold = SerialNumber::where('serial', '35000002')->sole();
        $this->assertSame([SerialNumber::SOLD, now('Africa/Accra')->addMonths(12)->toDateString()], [$sold->status, $sold->warranty_until->toDateString()]);
        $lines = app(ReceiptService::class)->receipt(Order::sole())['lines'];
        $this->assertSame('S/N 35000002 · warranty to '.now('Africa/Accra')->addMonths(12)->format('d/m/Y'), $lines[0]['options'][0]);

        $this->till()->get(route('dashboard.inventory.serials.lookup', ['q' => '0002']))->assertOk()->assertSee('Under warranty until')->assertSee(Order::sole()->reference);
    }

    public function test_a_returned_phone_goes_back_in_stock_or_is_written_off(): void
    {
        $this->receive(['35000001', '35000002']);
        $this->till()->postJson(route('dashboard.pos.scan'), ['code' => '35000001']);
        $this->till()->postJson(route('dashboard.pos.scan'), ['code' => '35000002']);
        $this->till()->postJson(route('dashboard.pos.orders.store'), ['fulfilment_type' => 'pickup', 'payment_method' => 'cash'])->assertOk();
        $order = Order::sole();
        $line = $order->items->sole();
        $approval = ['reason' => 'Faulty', 'staff_code' => $this->owner->staff_code, 'pin' => '4321'];

        $this->till()->postJson(route('dashboard.pos.returns.store', $order), ['quantities' => [$line->id => 1], ...$approval])->assertOk();
        $this->till()->postJson(route('dashboard.pos.returns.store', $order), ['quantities' => [$line->id => 1], 'damaged' => [$line->id], ...$approval])->assertOk();

        $this->assertEqualsCanonicalizing([SerialNumber::IN_STOCK, SerialNumber::WRITTEN_OFF], SerialNumber::pluck('status')->all());
    }

    public function test_a_transfer_moves_the_units_scanned_on_arrival(): void
    {
        $this->receive(['35000001', '35000002']);
        $transfer = app(StockTransferService::class)->send($this->branch->id, $this->other->id, [['menu_item_id' => $this->phone->id, 'units' => 1]], $this->owner);

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->other->id);
        $line = $transfer->items()->sole();
        $this->actingAs($this->owner)->withSession(['current_branch_id' => $this->other->id])
            ->post(route('dashboard.inventory.transfers.receive', $transfer), ['received' => [$line->id => 1], 'serials' => [$line->id => '35000001']])->assertSessionHasNoErrors();

        $this->assertSame($this->other->id, SerialNumber::withoutGlobalScopes()->where('serial', '35000001')->value('branch_id'));
    }

    public function test_units_already_on_the_shelf_get_their_serials_added_once(): void
    {
        $owner = $this->actingAs($this->owner)->withSession(['current_branch_id' => $this->branch->id]);
        $owner->get(route('dashboard.inventory.serials.index', $this->phone))->assertOk()->assertSee('none in stock');
        $owner->post(route('dashboard.inventory.serials.store', $this->phone), ['serials' => "35000009\n35000010"])->assertSessionHas('status', '2 serials added.');
        $this->till()->postJson(route('dashboard.pos.scan'), ['code' => '35000010'])->assertOk();
    }

    public function test_a_restaurant_has_no_serials(): void
    {
        app(BusinessType::class)->set(BusinessType::RESTAURANT);
        $this->assertFalse(app(ModuleService::class)->enabled(ModuleService::SERIALS));
        $this->till()->get(route('dashboard.inventory.serials.lookup'))->assertNotFound();
    }

    private function expectsMessage(?\Closure $unused, string $message, \Closure $action): void
    {
        try {
            $action();
            $this->fail('Expected it to be refused.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, collect($e->errors())->flatten()->implode(' '));
        }
    }
}
