<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\User;
use App\Services\Modules\ModuleService;
use App\Services\Pos\ScaleLabelService;
use App\Services\Settings\BusinessType;
use App\Services\Settings\SettingsService;
use App\Services\Stock\ProductStockService;
use App\Services\Stock\StockService;
use App\Services\Users\PinService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Weighed items (owner-approved 2026-11-28; plan step R8; the
 * weighed_items module): a price per kg, a typed weight or a scale label at
 * the till, stock in kg, fixed weights on the website.
 */
class WeighedItemsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Category $category;

    private MenuItem $tomatoes;

    private User $cashier;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BusinessType::class)->set(BusinessType::SHOP);
        $this->branch = Branch::create(['name' => 'Osu', 'slug' => 'osu', 'phone' => '+233200000001', 'address' => 'A', 'lat' => 5.6, 'lng' => -0.1, 'opens_at' => '00:00', 'closes_at' => '23:59', 'is_active' => true, 'is_accepting_orders' => true]);
        $this->category = Category::create(['name' => 'Fresh', 'slug' => 'fresh', 'is_active' => true]);
        $this->tomatoes = MenuItem::create(['category_id' => $this->category->id, 'name' => 'Tomatoes', 'slug' => 'tomatoes', 'base_price' => 1200, 'cost_price' => 800, 'unit_name' => 'kg', 'sold_by_weight' => true, 'scale_code' => '1234', 'is_active' => true]);
        $this->branch->menuItems()->attach($this->tomatoes->id, ['is_available' => true]);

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

    /** A scale label: the prefix 20, the 5-digit scale code, 5 digits of value, the check digit. */
    private function label(string $plu, int $value): string
    {
        $code = '20'.str_pad($plu, 5, '0', STR_PAD_LEFT).str_pad((string) $value, 5, '0', STR_PAD_LEFT);
        $sum = 0;
        foreach (str_split($code) as $i => $d) {
            $sum += (int) $d * ($i % 2 === 0 ? 1 : 3);
        }

        return $code.((10 - $sum % 10) % 10);
    }

    public function test_the_product_form_sets_a_weighed_item_and_its_scale_code(): void
    {
        $owner = $this->actingAs($this->owner)->withSession(['current_branch_id' => $this->branch->id]);
        $owner->get(route('dashboard.menu-items.create'))->assertOk()->assertSee('Sold by weight')->assertSee('Scale code (PLU)');
        $owner->post(route('dashboard.menu-items.store'), ['category_id' => $this->category->id, 'name' => 'Onions', 'base_price' => '9.00', 'is_active' => '1', 'sold_by_weight' => '1', 'scale_code' => '01235', 'low_stock_threshold' => '0'])->assertRedirect();
        $this->assertSame([true, '1235', 'kg'], array_values(MenuItem::where('name', 'Onions')->first()->only(['sold_by_weight', 'scale_code', 'unit_name'])));

        $owner->post(route('dashboard.menu-items.store'), ['category_id' => $this->category->id, 'name' => 'Peppers', 'base_price' => '9.00', 'is_active' => '1', 'sold_by_weight' => '1', 'scale_code' => '1234', 'low_stock_threshold' => '0'])
            ->assertSessionHasErrors(['scale_code' => 'Scale code 1234 is already on another product. Each product needs its own code on the scale.']);
    }

    public function test_a_typed_weight_is_priced_per_kg_and_stock_goes_down_in_kg(): void
    {
        $item = app(ProductStockService::class)->itemFor($this->tomatoes, $this->branch->id, $this->owner);
        app(StockService::class)->record($item, $this->owner, 'received', 10);

        $this->till()->postJson(route('dashboard.pos.add-product'), ['menu_item_id' => $this->tomatoes->id, 'quantity' => 1])->assertStatus(422)
            ->assertJsonPath('message', 'Tomatoes is sold by weight: enter the weight, or scan its scale label.');
        $this->till()->postJson(route('dashboard.pos.add-product'), ['menu_item_id' => $this->tomatoes->id, 'quantity' => 1, 'weight_kg' => '0.750'])->assertOk()
            ->assertJsonPath('lines.0.name_snapshot', 'Tomatoes 0.750 kg')->assertJsonPath('lines.0.line_total', 900);
        $this->till()->postJson(route('dashboard.pos.orders.store'), ['fulfilment_type' => 'pickup', 'payment_method' => 'cash'])->assertOk();

        $line = Order::sole()->items->sole();
        $this->assertSame([750, 900, 600], [$line->weight_grams, $line->line_total, $line->cost_snapshot]);
        $this->assertSame(9.25, app(ProductStockService::class)->onHand($this->branch->id, [$this->tomatoes->id])[$this->tomatoes->id]);

        // Returned: the kilos go back on the shelf.
        $this->till()->postJson(route('dashboard.pos.returns.store', Order::sole()), ['quantities' => [$line->id => 1], 'reason' => 'Bruised', 'staff_code' => $this->owner->staff_code, 'pin' => '4321'])->assertOk();
        $this->assertSame(10.0, app(ProductStockService::class)->onHand($this->branch->id, [$this->tomatoes->id])[$this->tomatoes->id]);
    }

    public function test_a_scale_label_scans_in_with_its_weight_or_price(): void
    {
        $this->till()->postJson(route('dashboard.pos.scan'), ['code' => $this->label('1234', 750)])->assertOk()
            ->assertJsonPath('added', 'Tomatoes 0.750 kg')->assertJsonPath('lines.0.line_total', 900);

        // Labels carrying the price: GH₵18.00 at GH₵12.00/kg is 1.5 kg.
        app(SettingsService::class)->set(ScaleLabelService::SETTING, ScaleLabelService::PRICE);
        $this->till()->postJson(route('dashboard.pos.scan'), ['code' => $this->label('1234', 1800)])->assertOk()->assertJsonPath('lines.1.name_snapshot', 'Tomatoes 1.500 kg');

        // A bad check digit is no label at all.
        $bad = substr($this->label('1234', 750), 0, 12).'9';
        $this->assertNull(app(ScaleLabelService::class)->read($bad === $this->label('1234', 750) ? '2000000000000' : $bad));
    }

    public function test_the_website_sells_fixed_weights(): void
    {
        $this->get(route('menu.show', $this->tomatoes))->assertOk()->assertSee('per kg')->assertSee('1.5 kg · GH₵18.00');

        $add = fn (array $extra) => $this->post(route('cart.add'), ['branch_id' => $this->branch->id, 'menu_item_id' => $this->tomatoes->id, 'quantity' => 1, ...$extra]);
        $add([])->assertSessionHasErrors('menu_item_id');
        $add(['weight_grams' => 700])->assertSessionHasErrors('weight_grams');
        $add(['weight_grams' => 1000])->assertSessionHasNoErrors();
        $this->assertSame(1000, session('cart')['items'][0]['weight_grams']);
    }

    public function test_a_restaurant_has_no_weighed_items(): void
    {
        app(BusinessType::class)->set(BusinessType::RESTAURANT);
        $this->assertFalse(app(ModuleService::class)->enabled(ModuleService::WEIGHED_ITEMS));
        $this->assertNull(app(ScaleLabelService::class)->read($this->label('1234', 750)));
    }
}
