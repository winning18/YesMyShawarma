<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchPrice;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\ProductPack;
use App\Models\Shift;
use App\Models\User;
use App\Services\Menu\BranchPriceService;
use App\Services\Menu\MenuPricingService;
use App\Services\Orders\Data\PlaceOrderItemData;
use App\Services\Settings\BusinessType;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Prices per branch and online prices (owner-approved 2026-11-30, GAP 16).
 */
class BranchPricesTest extends TestCase
{
    use RefreshDatabase;

    private Branch $madina;

    private Branch $osu;

    private MenuItem $milo;

    private ProductPack $box;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BusinessType::class)->set(BusinessType::SHOP);
        $make = fn (string $name) => Branch::create(['name' => $name, 'slug' => strtolower($name), 'phone' => '+233200000001', 'address' => 'A', 'lat' => 5.6, 'lng' => -0.1, 'opens_at' => '00:00', 'closes_at' => '23:59', 'is_active' => true, 'is_accepting_orders' => true]);
        [$this->madina, $this->osu] = [$make('Madina'), $make('Osu')];
        $category = Category::create(['name' => 'Drinks', 'slug' => 'drinks', 'is_active' => true]);
        $this->milo = MenuItem::create(['category_id' => $category->id, 'name' => 'Milo', 'slug' => 'milo', 'base_price' => 4500, 'is_active' => true, 'sku' => 'MILO']);
        $this->box = $this->milo->packs()->create(['name' => 'Box of 12', 'units' => 12, 'price' => 50000, 'sort_order' => 0]);
        foreach ([$this->madina, $this->osu] as $b) {
            $b->menuItems()->attach($this->milo->id, ['is_available' => true]);
        }
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->madina->id);
        $this->owner = User::factory()->create();
        $this->owner->assignRole('owner');
    }

    private function price(Branch $branch, bool $online = false, ?int $packId = null): int
    {
        return app(MenuPricingService::class)->priceItem($branch, new PlaceOrderItemData(menuItemId: $this->milo->id, quantity: 1, packId: $packId), $online)['unit_price_snapshot'];
    }

    private function prices(): BranchPriceService
    {
        return app(BranchPriceService::class);
    }

    public function test_off_by_default_every_branch_sells_at_the_usual_price(): void
    {
        BranchPrice::create(['branch_id' => $this->osu->id, 'menu_item_id' => $this->milo->id, 'price' => 5000]);

        $this->assertFalse($this->prices()->enabled());
        $this->assertSame(4500, $this->price($this->osu));
        $this->assertSame(4500, $this->price($this->madina));
    }

    public function test_on_a_branch_uses_its_own_price_for_the_product_and_its_packs(): void
    {
        $this->prices()->setEnabled(true);
        $this->asOwner()->put(route('dashboard.menu-items.branch-prices.update', $this->milo), ['prices' => [
            $this->osu->id => ['item' => ['price' => '50.00', 'online_price' => '52.00'], $this->box->id => ['price' => '540.00', 'online_price' => '']],
            $this->madina->id => ['item' => ['price' => '', 'online_price' => '']],
        ]])->assertSessionHasNoErrors();

        $this->assertSame(5000, $this->price($this->osu));
        $this->assertSame(5200, $this->price($this->osu, true));
        $this->assertSame(54000, $this->price($this->osu, false, $this->box->id));
        $this->assertSame(54000, $this->price($this->osu, true, $this->box->id), 'No online price: the branch\'s own.');
        $this->assertSame(4500, $this->price($this->madina), 'No row: the usual price.');
        $this->assertSame(4500, $this->milo->fresh()->base_price, 'The product itself is untouched.');
    }

    public function test_the_usual_online_price_applies_when_branches_share_prices(): void
    {
        $this->milo->update(['online_price' => 4800]);
        $this->box->update(['online_price' => 52000]);

        $this->assertSame(4500, $this->price($this->madina));
        $this->assertSame(4800, $this->price($this->madina, true));
        $this->assertSame(52000, $this->price($this->madina, true, $this->box->id));
    }

    public function test_a_gm_sets_prices_only_at_their_branches_and_a_manager_cant(): void
    {
        $this->prices()->setEnabled(true);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->osu->id);
        $gm = User::factory()->create();
        $gm->assignRole('general_manager');

        $this->actingAs($gm)->withSession(['current_branch_id' => $this->osu->id])->put(route('dashboard.menu-items.branch-prices.update', $this->milo), ['prices' => [
            $this->osu->id => ['item' => ['price' => '49.00']],
            $this->madina->id => ['item' => ['price' => '10.00']],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(4900, $this->price($this->osu));
        $this->assertSame(4500, $this->price($this->madina));

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->madina->id);
        $manager = User::factory()->create();
        $manager->assignRole('manager');
        $this->actingAs($manager)->withSession(['current_branch_id' => $this->madina->id])->put(route('dashboard.menu-items.branch-prices.update', $this->milo), ['prices' => [
            $this->madina->id => ['item' => ['price' => '10.00']],
        ]])->assertForbidden();
    }

    public function test_switching_off_makes_one_branchs_prices_everyones(): void
    {
        $this->prices()->setEnabled(true);
        BranchPrice::create(['branch_id' => $this->osu->id, 'menu_item_id' => $this->milo->id, 'price' => 5000, 'online_price' => 5200]);
        BranchPrice::create(['branch_id' => $this->osu->id, 'menu_item_id' => $this->milo->id, 'product_pack_id' => $this->box->id, 'price' => 54000]);
        BranchPrice::create(['branch_id' => $this->madina->id, 'menu_item_id' => $this->milo->id, 'price' => 4000]);

        // Off without choosing a branch: refused.
        $this->asOwner()->put(route('dashboard.settings.update'), $this->settings(['prices_by_branch' => '0']))->assertSessionHasErrors('from_branch_id');
        $this->assertTrue($this->prices()->enabled());

        $this->asOwner()->put(route('dashboard.settings.update'), $this->settings(['prices_by_branch' => '0', 'prices_from_branch_id' => $this->osu->id]))->assertSessionHasNoErrors();
        $this->assertFalse(app(BranchPriceService::class)->enabled());
        $this->assertSame(0, BranchPrice::count());
        $this->assertSame(5000, $this->milo->fresh()->base_price);
        $this->assertSame(5200, $this->milo->fresh()->online_price);
        $this->assertSame(54000, $this->box->fresh()->price);
    }

    public function test_the_website_shows_the_chosen_branchs_online_price(): void
    {
        $this->prices()->setEnabled(true);
        BranchPrice::create(['branch_id' => $this->osu->id, 'menu_item_id' => $this->milo->id, 'price' => 5000, 'online_price' => 5200]);

        // The display swap: a page for Osu online shows 52.00, and nothing is saved.
        $this->prices()->useFor($this->osu, true);
        $shown = MenuItem::find($this->milo->id);
        $this->assertSame(5200, $shown->base_price);
        $shown->update(['name' => 'Milo tin']);
        $this->assertSame(4500, MenuItem::withoutEvents(fn () => MenuItem::find($this->milo->id))->base_price, 'Saving never writes the shown price.');
        $this->assertSame(5200, $this->price($this->osu, true), 'Pricing reads the real price, not the shown one.');
        $this->assertSame(5000, $this->price($this->osu));
    }

    public function test_the_till_says_a_price_changed_once_and_stops_payment_once(): void
    {
        $this->prices()->setEnabled(true);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->osu->id);
        $cashier = User::factory()->create();
        $cashier->assignRole('staff');
        $till = fn () => $this->actingAs($cashier)->withSession(['current_branch_id' => $this->osu->id]);
        $this->osu->forceFill(['is_active' => true])->save();
        Shift::create(['user_id' => $cashier->id, 'branch_id' => $this->osu->id, 'started_at' => now()]);

        $till()->postJson(route('dashboard.pos.add-product'), ['menu_item_id' => $this->milo->id, 'quantity' => 1])->assertOk();

        BranchPrice::create(['branch_id' => $this->osu->id, 'menu_item_id' => $this->milo->id, 'price' => 5000]);

        $place = fn () => $till()->postJson(route('dashboard.pos.orders.store'), ['fulfilment_type' => 'pickup', 'payment_method' => 'cash', 'customer_phone' => '']);
        $place()->assertStatus(422)->assertJson(['price_changed' => true])->assertJsonFragment(['message' => 'Price of Milo changed to GH₵ 50.00. Check the new total, then take payment again.']);

        $place()->assertOk();
        $this->assertSame(5000, Order::first()->items()->first()->unit_price_snapshot);
    }

    private function asOwner(): static
    {
        return $this->actingAs($this->owner)->withSession(['current_branch_id' => $this->madina->id]);
    }

    private function settings(array $extra): array
    {
        return ['order_reference_prefix_pos' => 'POS', 'order_reference_prefix_web' => 'WEB', ...$extra];
    }
}
