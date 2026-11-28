<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\User;
use App\Services\Menu\VariantService;
use App\Services\Modules\ModuleService;
use App\Services\Settings\BusinessType;
use App\Services\Stock\ProductStockService;
use App\Services\Stock\StockService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Sizes and colours (owner-approved 2026-11-28; plan step R7; the variants
 * module): each variant its own product, the parent never sold itself, a
 * picker on the website.
 */
class VariantsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Category $category;

    private MenuItem $shirt;

    private User $cashier;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BusinessType::class)->set(BusinessType::SHOP);
        $this->branch = Branch::create(['name' => 'Osu', 'slug' => 'osu', 'phone' => '+233200000001', 'address' => 'A', 'lat' => 5.6, 'lng' => -0.1, 'opens_at' => '00:00', 'closes_at' => '23:59', 'is_active' => true, 'is_accepting_orders' => true]);
        $this->category = Category::create(['name' => 'Shirts', 'slug' => 'shirts', 'is_active' => true]);
        $this->shirt = MenuItem::create(['category_id' => $this->category->id, 'name' => 'Linen shirt', 'slug' => 'linen-shirt', 'base_price' => 15000, 'sku' => 'LIN', 'is_active' => true]);
        $this->branch->menuItems()->attach($this->shirt->id, ['is_available' => true]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $this->cashier = User::factory()->create();
        $this->cashier->assignRole('staff');
        $this->owner = User::factory()->create();
        $this->owner->assignRole('owner');
    }

    private function asOwner(): static
    {
        return $this->actingAs($this->owner)->withSession(['current_branch_id' => $this->branch->id]);
    }

    private function till(): static
    {
        return $this->actingAs($this->cashier)->withSession(['current_branch_id' => $this->branch->id]);
    }

    private function makeVariants(): void
    {
        $this->asOwner()->post(route('dashboard.menu-items.variants.options', $this->shirt), ['options' => [
            ['name' => 'Size', 'values' => 'M, L'], ['name' => 'Colour', 'values' => 'White, Blue'], ['name' => '', 'values' => ''],
        ]])->assertSessionHas('status', 'Options saved: 4 new variants.');
    }

    public function test_options_make_a_variant_for_every_combination(): void
    {
        $this->makeVariants();

        $variants = $this->shirt->variants()->get();
        $this->assertSame(['M / White', 'M / Blue', 'L / White', 'L / Blue'], $variants->map->variantLabel()->all());
        $this->assertSame(['Linen shirt — M / White', 15000, true], [$variants[0]->name, $variants[0]->base_price, $this->branch->menuItems()->whereKey($variants[0]->id)->exists()]);
        $this->assertStringStartsWith('P-', $variants[0]->sku);

        // Dropping Blue switches those off, history kept; adding XL makes two more.
        $this->asOwner()->post(route('dashboard.menu-items.variants.options', $this->shirt), ['options' => [['name' => 'Size', 'values' => 'M, L, XL'], ['name' => 'Colour', 'values' => 'White']]])
            ->assertSessionHas('status', 'Options saved: 1 new variant.');
        $this->assertSame(3, $this->shirt->variants()->where('is_active', true)->count());
        $this->assertSame(5, $this->shirt->variants()->count());

        $this->asOwner()->get(route('dashboard.menu-items.edit', $this->shirt))->assertOk()->assertSee('Sizes and colours')->assertSee('XL / White');
    }

    public function test_each_variant_has_its_own_price_barcode_and_stock_and_the_parent_isnt_sold(): void
    {
        $this->makeVariants();
        $mWhite = $this->shirt->variants()->first();
        $this->asOwner()->put(route('dashboard.menu-items.variants.update', [$this->shirt, $mWhite]), ['price' => '160.00', 'barcode' => '600100', 'is_active' => '1'])->assertRedirect();
        $item = app(ProductStockService::class)->itemFor($mWhite->fresh(), $this->branch->id, $this->owner);
        app(StockService::class)->record($item, $this->owner, 'received', 5);

        $this->till()->postJson(route('dashboard.pos.add-product'), ['menu_item_id' => $this->shirt->id, 'quantity' => 1])->assertStatus(422);
        $this->till()->getJson(route('dashboard.pos.products', ['q' => 'linen']))->assertJsonCount(1, 'products')->assertJsonCount(4, 'products.0.variants')
            ->assertJsonPath('products.0.variants.0.label', 'M / White')->assertJsonPath('products.0.variants.0.stock', 5);
        $this->till()->postJson(route('dashboard.pos.scan'), ['code' => '600100'])->assertOk()->assertJsonPath('added', 'Linen shirt — M / White');
        $this->till()->postJson(route('dashboard.pos.orders.store'), ['fulfilment_type' => 'pickup', 'payment_method' => 'cash'])->assertOk();

        $this->assertSame(16000, Order::sole()->total);
        $this->assertSame(4.0, app(ProductStockService::class)->onHand($this->branch->id, [$mWhite->id])[$mWhite->id]);
    }

    public function test_the_website_lists_the_parent_and_offers_a_picker(): void
    {
        $this->makeVariants();
        $lBlue = $this->shirt->variants()->get()[3];
        $this->branch->menuItems()->updateExistingPivot($lBlue->id, ['is_available' => false]);

        $this->get(route('menu.show', $this->shirt))->assertOk()->assertSee('Size / Colour')->assertSee('M / White')->assertSee('L / Blue · GH₵150.00 · sold out');
        $this->get(route('menu.show', $lBlue))->assertRedirect(route('menu.show', $this->shirt));

        $this->post(route('cart.add'), ['branch_id' => $this->branch->id, 'menu_item_id' => $this->shirt->id, 'quantity' => 1])->assertSessionHasErrors('menu_item_id');
        $this->post(route('cart.add'), ['branch_id' => $this->branch->id, 'menu_item_id' => $this->shirt->variants()->first()->id, 'quantity' => 1])->assertSessionHasNoErrors();
    }

    public function test_an_import_adds_variants_under_their_parent(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'shirts').'.csv';
        file_put_contents($path, "Name,Category,Price,SKU,Variant of,Size,Colour,Barcode\nPolo,Shirts,90.00,POLO,,,,\n,,,POLO-S-R,POLO,S,Red,700001\n,,95.00,POLO-M-R,POLO,M,Red,700002\n");

        $this->artisan('expresspos:import-products', ['file' => $path])->assertSuccessful();

        $polo = MenuItem::where('sku', 'POLO')->sole();
        $this->assertSame(['Size' => ['S', 'M'], 'Colour' => ['Red']], $polo->variant_attributes);
        $this->assertSame([['Polo — S / Red', 9000, '700001'], ['Polo — M / Red', 9500, '700002']], $polo->variants()->get()->map(fn ($v) => [$v->name, $v->base_price, $v->barcode])->all());

        file_put_contents($path, "Name,Category,Price,Variant of,Size\n,,,NOPE,S\n");
        $this->artisan('expresspos:import-products', ['file' => $path])->assertFailed();
    }

    public function test_only_shops_and_pharmacies_have_variants(): void
    {
        app(BusinessType::class)->set(BusinessType::RESTAURANT);
        $this->assertFalse(app(ModuleService::class)->enabled(ModuleService::VARIANTS));
        $this->asOwner()->post(route('dashboard.menu-items.variants.options', $this->shirt), ['options' => [['name' => 'Size', 'values' => 'S']]])->assertNotFound();

        app(BusinessType::class)->set(BusinessType::PHARMACY);
        $this->assertTrue(app(VariantService::class)->enabled());
    }
}
