<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\ProductPack;
use App\Models\User;
use App\Services\Menu\PackPriceCheck;
use App\Services\Menu\VariantService;
use App\Services\Settings\BusinessType;
use App\Services\Settings\SettingsService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Sizes, colours and packs priced in bulk (owner, 2026-11-30): one Save all
 * for each, a cost per variant, variants following the parent's price, and
 * warnings on a pack's price.
 */
class BulkPricingTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Category $category;

    private MenuItem $shirt;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BusinessType::class)->set(BusinessType::SHOP);
        $this->branch = Branch::create(['name' => 'Osu', 'slug' => 'osu', 'phone' => '+233200000001', 'address' => 'A', 'lat' => 5.6, 'lng' => -0.1, 'opens_at' => '00:00', 'closes_at' => '23:59', 'is_active' => true, 'is_accepting_orders' => true]);
        $this->category = Category::create(['name' => 'Shirts', 'slug' => 'shirts', 'is_active' => true]);
        $this->shirt = MenuItem::create(['category_id' => $this->category->id, 'name' => 'Linen shirt', 'slug' => 'linen-shirt', 'base_price' => 10000, 'cost_price' => 6000, 'sku' => 'LIN', 'is_active' => true]);
        $this->branch->menuItems()->attach($this->shirt->id, ['is_available' => true]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $this->owner = User::factory()->create();
        $this->owner->assignRole('owner');
    }

    private function asOwner(): static
    {
        return $this->actingAs($this->owner)->withSession(['current_branch_id' => $this->branch->id]);
    }

    /** @return array<string, MenuItem> label => variant */
    private function sizes(): array
    {
        app(VariantService::class)->setOptions($this->shirt, ['Size' => 'M, L, XL']);

        return $this->shirt->variants()->get()->keyBy(fn (MenuItem $v) => $v->variant_values['Size'])->all();
    }

    private function rows(array $variants, array $changes = []): array
    {
        return collect($variants)->mapWithKeys(fn (MenuItem $v, string $size) => [$v->id => [
            'price' => number_format($v->base_price / 100, 2, '.', ''), 'cost_price' => $v->cost_price === null ? '' : number_format($v->cost_price / 100, 2, '.', ''),
            'barcode' => $v->barcode, 'sku' => $v->sku, 'is_active' => '1', ...($changes[$size] ?? []),
        ]])->all();
    }

    public function test_every_variant_row_saves_at_once_with_its_own_cost(): void
    {
        $v = $this->sizes();

        $this->asOwner()->put(route('dashboard.menu-items.variants.save-all', $this->shirt), ['variants' => $this->rows($v, [
            'XL' => ['price' => '130.00', 'cost_price' => '90.00', 'barcode' => '600100'],
            'L' => ['is_active' => '0'],
        ])])->assertSessionHasNoErrors()->assertSessionHas('status', '3 variants saved.');

        $xl = $v['XL']->fresh();
        $this->assertSame(13000, $xl->base_price);
        $this->assertSame(9000, $xl->cost_price);
        $this->assertSame('600100', $xl->barcode);
        $this->assertFalse($v['L']->fresh()->is_active);
        $this->assertSame(10000, $v['M']->fresh()->base_price);
    }

    public function test_one_wrong_row_saves_nothing_and_codes_can_swap(): void
    {
        $v = $this->sizes();
        $this->asOwner()->put(route('dashboard.menu-items.variants.save-all', $this->shirt), ['variants' => $this->rows($v, ['M' => ['barcode' => '111'], 'L' => ['barcode' => '222']])]);

        // A bad price on one row: nothing saved, that row named.
        $this->asOwner()->put(route('dashboard.menu-items.variants.save-all', $this->shirt), ['variants' => $this->rows($v, ['M' => ['price' => '125.00'], 'XL' => ['price' => '0']])])
            ->assertSessionHasErrors(["variants.{$v['XL']->id}.price"]);
        $this->assertSame(10000, $v['M']->fresh()->base_price);

        // The same barcode on two rows: refused.
        $this->asOwner()->put(route('dashboard.menu-items.variants.save-all', $this->shirt), ['variants' => $this->rows($v, ['M' => ['barcode' => '333'], 'L' => ['barcode' => '333']])])
            ->assertSessionHasErrors(["variants.{$v['L']->id}.barcode"]);

        // Two rows swapping barcodes: fine.
        $this->asOwner()->put(route('dashboard.menu-items.variants.save-all', $this->shirt), ['variants' => $this->rows($v, ['M' => ['barcode' => '222'], 'L' => ['barcode' => '111']])])
            ->assertSessionHasNoErrors();
        $this->assertSame('222', $v['M']->fresh()->barcode);
        $this->assertSame('111', $v['L']->fresh()->barcode);
    }

    public function test_variants_still_at_the_old_price_follow_the_parent(): void
    {
        $v = $this->sizes();
        $v['XL']->update(['base_price' => 13000]);

        $this->asOwner()->put(route('dashboard.menu-items.update', $this->shirt), [
            'category_id' => $this->category->id, 'name' => 'Linen shirt', 'slug' => 'linen-shirt', 'base_price' => '110.00', 'is_active' => '1',
        ])->assertSessionHasNoErrors()->assertSessionHas('status', fn ($s) => str_contains($s, '2 sizes and colours'));

        $this->assertSame(11000, $v['M']->fresh()->base_price);
        $this->assertSame(11000, $v['L']->fresh()->base_price);
        $this->assertSame(13000, $v['XL']->fresh()->base_price);
    }

    public function test_packs_save_at_once_new_ones_included_and_a_mistake_saves_nothing(): void
    {
        $strip = $this->shirt->packs()->create(['name' => 'Pair', 'units' => 2, 'price' => 19000, 'sort_order' => 0]);

        $this->asOwner()->put(route('dashboard.menu-items.packs.save-all', $this->shirt), ['packs' => [
            ['id' => $strip->id, 'name' => 'Pair', 'units' => '2', 'price' => '185.00', 'cost_price' => '', 'barcode' => ''],
            ['id' => '', 'name' => 'Box of 6', 'units' => '6', 'price' => '540.00', 'cost_price' => '380.00', 'barcode' => '700100'],
            ['id' => '', 'name' => 'Box of 12', 'units' => '12', 'price' => '1000.00', 'cost_price' => '', 'barcode' => ''],
            ['id' => '', 'name' => '', 'units' => '', 'price' => '', 'cost_price' => '', 'barcode' => ''],
        ]])->assertSessionHasNoErrors()->assertSessionHas('status', '3 packs saved.');

        $this->assertSame(18500, $strip->fresh()->price);
        $this->assertEqualsCanonicalizing(['Box of 12', 'Box of 6', 'Pair'], $this->shirt->packs()->pluck('name')->all());

        // Two packs with one name, and a bad price: nothing saved.
        $this->asOwner()->put(route('dashboard.menu-items.packs.save-all', $this->shirt), ['packs' => [
            ['id' => $strip->id, 'name' => 'Pair', 'units' => '2', 'price' => '150.00'],
            ['id' => '', 'name' => 'pair', 'units' => '2', 'price' => '150.00'],
            ['id' => '', 'name' => 'Crate', 'units' => '20', 'price' => 'abc'],
        ]])->assertSessionHasErrors(['packs.1.name', 'packs.2.price']);
        $this->assertSame(18500, $strip->fresh()->price);
        $this->assertSame(3, ProductPack::count());
    }

    public function test_pack_prices_warn_but_still_save(): void
    {
        $check = app(PackPriceCheck::class);

        // 2 singles = GH₵200: GH₵210 is dearer than singles.
        $this->assertStringContainsString('costs more than 2 bought one at a time', $check->warnings($this->shirt, 'Pair', 2, 21000, null)[0]);
        // Below cost.
        $this->assertStringContainsString('sells below its cost', $check->warnings($this->shirt, 'Pair', 2, 15000, 16000)[0]);
        // 10 singles = GH₵1,000: GH₵600 is 40% off, over the 30% default; GH₵800 (20%) isn't.
        $this->assertStringContainsString('40% cheaper', $check->warnings($this->shirt, 'Box of 10', 10, 60000, null)[0]);
        $this->assertSame([], $check->warnings($this->shirt, 'Box of 10', 10, 80000, null));

        // The owner's setting moves the line.
        app(SettingsService::class)->set(SettingsService::PACK_DISCOUNT_WARNING_PERCENT, '50');
        $this->assertSame([], $check->warnings($this->shirt, 'Box of 10', 10, 60000, null));

        // Saved anyway, with the warning shown.
        $this->asOwner()->put(route('dashboard.menu-items.packs.save-all', $this->shirt), ['packs' => [
            ['id' => '', 'name' => 'Pair', 'units' => '2', 'price' => '150.00', 'cost_price' => '160.00'],
        ]])->assertSessionHasNoErrors()->assertSessionHas('pack_warnings', fn ($w) => count($w) === 1 && str_contains($w[0], 'below its cost'));
        $this->assertSame(1, ProductPack::count());
    }

    public function test_the_owner_sets_the_pack_warning_percent_in_settings(): void
    {
        $this->asOwner()->get(route('dashboard.settings.index'))->assertOk()->assertSee('Pack price warning');
        $this->asOwner()->put(route('dashboard.settings.update'), ['order_reference_prefix_pos' => 'POS', 'order_reference_prefix_web' => 'WEB', 'pack_discount_warning_percent' => '25'])->assertSessionHasNoErrors();

        $this->assertSame(25, app(PackPriceCheck::class)->percent());
    }

    public function test_the_edit_page_shows_the_new_tools(): void
    {
        $this->sizes();
        $this->shirt->packs()->create(['name' => 'Pair', 'units' => 2, 'price' => 21000, 'sort_order' => 0]);

        $this->asOwner()->get(route('dashboard.menu-items.edit', $this->shirt))->assertOk()
            ->assertSee('Change prices')->assertSee('Save all variants')->assertSee('Size = XL')
            ->assertSee('Save all packs')->assertSee('+ Add a pack')->assertSee('costs more than 2 bought one at a time');
    }
}
