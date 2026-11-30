<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\PurchaseOrder;
use App\Models\StockBatch;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Settings\BusinessType;
use App\Services\Stock\ProductStockService;
use App\Services\Stock\StockService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Working across branches (owner, 2026-11-30): every branch's stock side by
 * side, choosing where a new product is sold (form and import), and one
 * delivery split between branches.
 */
class BranchToolsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $madina;

    private Branch $osu;

    private Branch $tema;

    private Category $category;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BusinessType::class)->set(BusinessType::SHOP);
        $make = fn (string $name) => Branch::create(['name' => $name, 'slug' => strtolower($name), 'phone' => '+233200000001', 'address' => 'A', 'lat' => 5.6, 'lng' => -0.1, 'opens_at' => '00:00', 'closes_at' => '23:59']);
        [$this->madina, $this->osu, $this->tema] = [$make('Madina'), $make('Osu'), $make('Tema')];
        $this->category = Category::create(['name' => 'Grocery', 'slug' => 'grocery']);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->madina->id);
        $this->owner = User::factory()->create();
        $this->owner->assignRole('owner');
    }

    private function as(User $user): static
    {
        return $this->actingAs($user)->withSession(['current_branch_id' => $this->madina->id]);
    }

    private function product(string $name, array $fields = []): MenuItem
    {
        $item = MenuItem::create(['category_id' => $this->category->id, 'name' => $name, 'slug' => str($name)->slug(), 'base_price' => 1000, 'unit_name' => 'bag', ...$fields]);
        $item->branches()->attach([$this->madina->id, $this->osu->id, $this->tema->id], ['is_available' => true]);

        return $item;
    }

    private function availableAt(MenuItem $item): array
    {
        return $item->branches()->wherePivot('is_available', true)->orderBy('name')->pluck('name')->all();
    }

    public function test_the_owner_sees_every_branchs_stock_side_by_side_and_a_gm_their_own(): void
    {
        $rice = $this->product('Rice 5kg');
        foreach ([[$this->madina, 12], [$this->osu, 3]] as [$branch, $qty]) {
            $item = app(ProductStockService::class)->itemFor($rice, $branch->id, $this->owner);
            app(StockService::class)->record($item, $this->owner, StockMovement::TYPE_RECEIVED, $qty);
        }

        $this->as($this->owner)->get(route('dashboard.inventory.all-branches'))->assertOk()
            ->assertSeeInOrder(['Madina', 'Osu', 'Tema', 'Total', 'Rice 5kg', '12', '3', '0', '15']);

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->osu->id);
        $gm = User::factory()->create();
        $gm->assignRole('general_manager');
        $this->as($gm)->get(route('dashboard.inventory.all-branches'))->assertOk()
            ->assertSee('Osu')->assertDontSee('Madina</th>', false);

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->madina->id);
        $manager = User::factory()->create();
        $manager->assignRole('manager');
        $this->as($manager)->get(route('dashboard.inventory.all-branches'))->assertForbidden();
    }

    public function test_a_new_product_is_sold_only_at_the_ticked_branches(): void
    {
        $base = ['category_id' => $this->category->id, 'name' => 'Ice cream', 'base_price' => '15.00', 'is_active' => '1', 'low_stock_threshold' => '0', 'branch_ids_shown' => '1'];

        $this->as($this->owner)->post(route('dashboard.menu-items.store'), $base)->assertSessionHasErrors('branch_ids');

        $this->as($this->owner)->post(route('dashboard.menu-items.store'), [...$base, 'branch_ids' => [$this->osu->id]])->assertSessionHasNoErrors();
        $this->assertSame(['Osu'], $this->availableAt(MenuItem::where('name', 'Ice cream')->first()));

        // The form shows a tick per branch, all ticked.
        $this->as($this->owner)->get(route('dashboard.menu-items.create'))->assertOk()->assertSee('Sold at')->assertSee('name="branch_ids[]"', false);
    }

    public function test_the_import_branches_column_chooses_where_its_sold(): void
    {
        $csv = function (string $content) {
            $path = tempnam(sys_get_temp_dir(), 'products').'.csv';
            file_put_contents($path, $content);

            return new UploadedFile($path, 'products.csv', 'text/csv', null, true);
        };
        $import = fn (string $content) => $this->as($this->owner)->post(route('dashboard.products.import.store'), ['file' => $csv($content)]);

        $import("Name,Category,Price,SKU,Branches\nYam,Grocery,20.00,YAM,\"Osu, tema\"\nSalt,Grocery,2.00,SALT,\n")->assertSessionHasNoErrors();
        $this->assertSame(['Osu', 'Tema'], $this->availableAt(MenuItem::where('sku', 'YAM')->first()));
        $this->assertSame(['Madina', 'Osu', 'Tema'], $this->availableAt(MenuItem::where('sku', 'SALT')->first()));

        // Blank on an existing product: unchanged; filled: exactly those.
        $import("Name,Category,Price,SKU,Branches\nYam,Grocery,21.00,YAM,\n")->assertSessionHasNoErrors();
        $this->assertSame(['Osu', 'Tema'], $this->availableAt(MenuItem::where('sku', 'YAM')->first()));
        $import("Name,Category,Price,SKU,Branches\nYam,Grocery,21.00,YAM,Madina\n")->assertSessionHasNoErrors();
        $this->assertSame(['Madina'], $this->availableAt(MenuItem::where('sku', 'YAM')->first()));

        // A branch that doesn't exist: nothing imported.
        $import("Name,Category,Price,SKU,Branches\nPepper,Grocery,3.00,PEP,Kumasi\n")
            ->assertSessionHas('import_errors', fn ($e) => str_contains($e[0], 'Kumasi'));
        $this->assertDatabaseMissing('menu_items', ['sku' => 'PEP']);
    }

    public function test_one_delivery_is_split_across_branches_one_receipt_each(): void
    {
        $water = $this->product('Water', ['has_expiry' => true]);
        $rice = $this->product('Rice');
        $expiry = now('Africa/Accra')->addYear()->toDateString();

        $this->as($this->owner)->post(route('dashboard.inventory.purchase-orders.store'), [
            'receive_now' => '1', 'split' => '1', 'note' => 'Lorry 2',
            'lines' => [
                ['menu_item_id' => $water->id, 'unit_cost' => '2.00', 'split' => [$this->madina->id => '100', $this->osu->id => '150', $this->tema->id => '50'], 'expiry_date' => $expiry],
                ['menu_item_id' => $rice->id, 'unit_cost' => '80.00', 'split' => [$this->madina->id => '10', $this->osu->id => '0', $this->tema->id => '']],
            ],
        ])->assertSessionHasNoErrors()->assertSessionHas('status', fn ($s) => str_contains($s, '3 branches'));

        $this->assertSame(3, PurchaseOrder::withoutGlobalScopes()->count());
        $stock = fn (MenuItem $p, Branch $b) => (float) StockItem::withoutGlobalScopes()->where('branch_id', $b->id)->where('menu_item_id', $p->id)->value('quantity');
        $this->assertSame([100.0, 150.0, 50.0], [$stock($water, $this->madina), $stock($water, $this->osu), $stock($water, $this->tema)]);
        $this->assertSame(10.0, $stock($rice, $this->madina));
        $this->assertSame(0.0, $stock($rice, $this->osu));
        $this->assertSame(3, StockBatch::whereDate('expiry_date', $expiry)->count());
        $this->assertTrue(PurchaseOrder::withoutGlobalScopes()->get()->every(fn ($o) => str_contains($o->note, 'Split delivery SPLIT-') && str_contains($o->note, 'Lorry 2')));

        // A line with nothing for any branch: refused, nothing saved.
        $this->as($this->owner)->post(route('dashboard.inventory.purchase-orders.store'), [
            'receive_now' => '1', 'split' => '1',
            'lines' => [['menu_item_id' => $rice->id, 'unit_cost' => '80.00', 'split' => [$this->madina->id => '0']]],
        ])->assertSessionHasErrors('lines.0.split');
        $this->assertSame(3, PurchaseOrder::withoutGlobalScopes()->count());
    }

    public function test_only_owners_and_gms_see_the_split_switch(): void
    {
        $this->as($this->owner)->get(route('dashboard.inventory.purchase-orders.create', ['receive' => 1]))->assertOk()->assertSee('Split across branches');

        $manager = User::factory()->create();
        $manager->assignRole('manager');
        $manager->givePermissionTo('stock.manage');
        $this->as($manager)->get(route('dashboard.inventory.purchase-orders.create', ['receive' => 1]))->assertDontSee('Split across branches');
    }
}
