<?php

namespace Tests\Feature;

use App\Contracts\PushNotifier;
use App\Jobs\SendSms;
use App\Models\Branch;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\PushSubscription;
use App\Models\StockBatch;
use App\Models\StockCount;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Menu\VariantService;
use App\Services\Modules\ModuleService;
use App\Services\Settings\BusinessType;
use App\Services\Stock\BatchService;
use App\Services\Stock\ProductStockService;
use App\Services\Stock\PurchaseOrderService;
use App\Services\Stock\StockCountService;
use App\Services\Stock\StockService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Stock alerts and expiry beyond medicines (owner, 2026-11-30): who hears
 * about low stock and expiry, the dashboard panel, a new product's
 * low-stock level, "Has expiry date" for shops and non-medicines, and
 * extra units found in a count.
 */
class StockAlertsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Branch $other;

    private Category $category;

    private User $owner;

    /** @var list<array{users: list<int>, title: string, data: array}> */
    private array $pushed = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BusinessType::class)->set(BusinessType::SHOP);
        $make = fn (string $name) => Branch::create(['name' => $name, 'slug' => strtolower($name), 'phone' => '+233200000001', 'address' => 'A', 'lat' => 5.6, 'lng' => -0.1, 'opens_at' => '00:00', 'closes_at' => '23:59']);
        $this->branch = $make('Madina');
        $this->other = $make('Osu');
        $this->category = Category::create(['name' => 'Groceries', 'slug' => 'groceries']);
        $this->owner = $this->user('owner', $this->branch, '+233241000001');

        $pushed = &$this->pushed;
        $this->app->instance(PushNotifier::class, new class($pushed) implements PushNotifier
        {
            public function __construct(private array &$pushed) {}

            public function notify(Collection $subscriptions, string $title, string $body, array $data = []): void
            {
                $this->pushed[] = ['users' => $subscriptions->pluck('user_id')->sort()->values()->all(), 'title' => $title, 'data' => $data];
            }
        });
    }

    private function user(string $role, Branch $branch, ?string $phone = null, bool $subscribed = true): User
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($branch->id);
        $user = User::factory()->create(['phone' => $phone]);
        $user->assignRole($role);
        if ($subscribed) {
            PushSubscription::create(['user_id' => $user->id, 'endpoint' => 'https://push.example/'.uniqid(), 'public_key' => 'p', 'auth_token' => 'a']);
        }

        return $user;
    }

    private function product(array $fields = []): MenuItem
    {
        $item = MenuItem::create(['category_id' => $this->category->id, 'name' => 'Milo 400g', 'slug' => 'milo-'.uniqid(), 'base_price' => 4500, 'unit_name' => 'tin', ...$fields]);
        $item->branches()->attach([$this->branch->id, $this->other->id], ['is_available' => true]);

        return $item;
    }

    private function stocked(MenuItem $product, float $quantity, float $level, ?Branch $branch = null): StockItem
    {
        $item = app(ProductStockService::class)->itemFor($product, ($branch ?? $this->branch)->id, $this->owner);
        app(StockService::class)->updateItem($item, $item->name, $item->unit, $level);
        app(StockService::class)->record($item, $this->owner, StockMovement::TYPE_RECEIVED, $quantity);

        return $item->fresh();
    }

    public function test_low_stock_texts_owners_and_pushes_to_owners_and_the_branchs_managers(): void
    {
        Queue::fake();
        $gm = $this->user('general_manager', $this->branch, '+233241000002');
        $manager = $this->user('manager', $this->branch, '+233241000003');
        $otherManager = $this->user('manager', $this->other, '+233241000004');
        $staff = $this->user('staff', $this->branch);

        $item = $this->stocked($this->product(), 12, 10);
        app(StockService::class)->record($item, $this->owner, StockMovement::TYPE_SALE, -3);

        // SMS: the owner only, as before.
        Queue::assertPushed(SendSms::class, 1);
        // Push: owner, GM and the branch's manager; not another branch's manager, not staff.
        $this->assertCount(1, $this->pushed);
        $this->assertSame(collect([$this->owner->id, $gm->id, $manager->id])->sort()->values()->all(), $this->pushed[0]['users']);
        $this->assertNotContains($otherManager->id, $this->pushed[0]['users']);
        $this->assertNotContains($staff->id, $this->pushed[0]['users']);
        $this->assertSame(route('dashboard.performance'), $this->pushed[0]['data']['url']);

        // Already low: no second alert until it's back above the level.
        app(StockService::class)->record($item, $this->owner, StockMovement::TYPE_SALE, -1);
        $this->assertCount(1, $this->pushed);
    }

    public function test_the_branchs_stock_managers_get_a_push_that_opens_the_stock_page(): void
    {
        Queue::fake();
        $manager = $this->user('manager', $this->branch);
        $stockManager = $this->user('staff', $this->branch);
        $stockManager->assignRole('stock_manager');
        $both = $this->user('manager', $this->branch);
        $both->assignRole('stock_manager');
        $elsewhere = $this->user('stock_manager', $this->other);

        $item = $this->stocked($this->product(), 12, 10);
        app(StockService::class)->record($item, $this->owner, StockMovement::TYPE_SALE, -3);

        $this->assertCount(2, $this->pushed);
        [$main, $stock] = $this->pushed;
        $this->assertSame(route('dashboard.performance'), $main['data']['url']);
        $this->assertContains($both->id, $main['users']);
        $this->assertSame([$stockManager->id], $stock['users']);
        $this->assertSame(route('dashboard.inventory.index'), $stock['data']['url']);
        $this->assertNotContains($elsewhere->id, array_merge($main['users'], $stock['users']));
        $this->assertContains($manager->id, $main['users']);
        Queue::assertPushed(SendSms::class, 1);
    }

    public function test_a_new_shop_product_needs_its_low_stock_level_which_every_branch_gets(): void
    {
        $base = ['category_id' => $this->category->id, 'name' => 'Peak Milk', 'base_price' => '12.00', 'is_active' => '1'];

        $this->actingAs($this->owner)->post(route('dashboard.menu-items.store'), $base)->assertSessionHasErrors('low_stock_threshold');
        $this->assertDatabaseMissing('menu_items', ['name' => 'Peak Milk']);

        $this->actingAs($this->owner)->post(route('dashboard.menu-items.store'), [...$base, 'low_stock_threshold' => '24'])->assertRedirect();
        $product = MenuItem::where('name', 'Peak Milk')->firstOrFail();
        foreach ([$this->branch, $this->other] as $branch) {
            $this->assertEquals(24, StockItem::withoutGlobalScopes()->where('branch_id', $branch->id)->where('menu_item_id', $product->id)->value('low_stock_threshold'));
        }

        // A branch opened later, and a variant, start at the product's (or parent's) level.
        $later = Branch::create(['name' => 'Tema', 'slug' => 'tema', 'phone' => '+233200000001', 'address' => 'A', 'lat' => 5.6, 'lng' => -0.1, 'opens_at' => '00:00', 'closes_at' => '23:59']);
        $this->assertEquals(24, app(ProductStockService::class)->itemFor($product, $later->id, $this->owner)->low_stock_threshold);
        $variant = MenuItem::create(['category_id' => $this->category->id, 'parent_id' => $product->id, 'name' => 'Peak Milk — Large', 'slug' => 'peak-large', 'base_price' => 1500]);
        $this->assertEquals(24, app(ProductStockService::class)->itemFor($variant, $this->branch->id, $this->owner)->low_stock_threshold);
    }

    public function test_a_restaurant_item_needs_no_low_stock_level(): void
    {
        app(BusinessType::class)->set(BusinessType::RESTAURANT);

        $this->actingAs($this->owner)->post(route('dashboard.menu-items.store'), ['category_id' => $this->category->id, 'name' => 'Wrap', 'base_price' => '30.00', 'is_active' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, StockItem::withoutGlobalScopes()->count());
    }

    public function test_a_shop_product_with_an_expiry_date_is_kept_in_batches_and_never_sold_expired(): void
    {
        $plain = $this->product(['name' => 'Bucket']);
        $dated = $this->product(['name' => 'Fresh milk', 'has_expiry' => true]);
        $batches = app(BatchService::class);

        $this->assertFalse($batches->tracks($plain));
        $this->assertTrue($batches->tracks($dated));

        // Received without its expiry: refused.
        try {
            app(PurchaseOrderService::class)->receiveWithoutOrder($this->branch->id, null, [['menu_item_id' => $dated->id, 'quantity' => 6, 'unit_cost' => '5.00']], $this->owner);
            $this->fail('Received with no expiry.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('has an expiry date', collect($e->errors())->flatten()->first());
        }

        app(PurchaseOrderService::class)->receiveWithoutOrder($this->branch->id, null, [['menu_item_id' => $dated->id, 'quantity' => 6, 'unit_cost' => '5.00', 'expiry_date' => now('Africa/Accra')->addDays(3)->toDateString()]], $this->owner);
        $this->assertSame(1, StockBatch::count());

        // All expired: the till refuses it.
        StockBatch::query()->update(['expiry_date' => now('Africa/Accra')->subDay()->toDateString()]);
        $this->expectException(ValidationException::class);
        $batches->assertSellable($dated, $this->branch->id);
    }

    public function test_a_pharmacy_non_medicine_can_have_an_expiry_date_and_medicines_always_do(): void
    {
        app(BusinessType::class)->set(BusinessType::PHARMACY);

        $this->actingAs($this->owner)->post(route('dashboard.menu-items.store'), ['category_id' => $this->category->id, 'name' => 'Baby formula', 'base_price' => '80.00', 'is_active' => '1', 'low_stock_threshold' => '5', 'has_expiry' => '1'])->assertRedirect();
        $this->actingAs($this->owner)->post(route('dashboard.menu-items.store'), ['category_id' => $this->category->id, 'name' => 'Amoxicillin', 'base_price' => '20.00', 'is_active' => '1', 'low_stock_threshold' => '5', 'medicine_class' => 'pom', 'has_expiry' => '0'])->assertRedirect();
        $this->actingAs($this->owner)->post(route('dashboard.menu-items.store'), ['category_id' => $this->category->id, 'name' => 'Plasters', 'base_price' => '5.00', 'is_active' => '1', 'low_stock_threshold' => '5', 'has_expiry' => '0'])->assertRedirect();

        $this->assertTrue(MenuItem::where('name', 'Baby formula')->first()->has_expiry);
        $this->assertTrue(MenuItem::where('name', 'Amoxicillin')->first()->has_expiry);
        $this->assertFalse(MenuItem::where('name', 'Plasters')->first()->has_expiry);
        $this->assertTrue(app(BatchService::class)->tracks(MenuItem::where('name', 'Baby formula')->first()));
    }

    public function test_variants_copy_their_parents_expiry_setting(): void
    {
        $plain = $this->product(['name' => 'T-shirt']);
        $dated = $this->product(['name' => 'Body lotion', 'has_expiry' => true]);

        app(VariantService::class)->setOptions($plain, ['Size' => ['S', 'M']]);
        app(VariantService::class)->setOptions($dated, ['Size' => ['200ml']]);

        $this->assertSame([false, false], $plain->variants()->pluck('has_expiry')->all());
        $this->assertSame([true], $dated->variants()->pluck('has_expiry')->all());
    }

    public function test_the_import_sets_low_stock_levels_and_expiry_and_blank_keeps_them(): void
    {
        $import = fn (string $csv) => $this->actingAs($this->owner)->post(route('dashboard.products.import.store'), ['file' => $this->csv($csv)]);

        $import("Name,Category,Price,SKU,Low-stock level,Has expiry date\nMilk 1L,Dairy,12.00,MILK1,24,Yes\nBucket,Home,30.00,BUCK1,,\n")->assertSessionHasNoErrors();
        $milk = MenuItem::where('sku', 'MILK1')->firstOrFail();
        $bucket = MenuItem::where('sku', 'BUCK1')->firstOrFail();
        $this->assertTrue($milk->has_expiry);
        $this->assertFalse($bucket->has_expiry);
        foreach ([$this->branch, $this->other] as $branch) {
            $this->assertEquals(24, StockItem::withoutGlobalScopes()->where('branch_id', $branch->id)->where('menu_item_id', $milk->id)->value('low_stock_threshold'));
        }
        $this->assertSame(0, StockItem::withoutGlobalScopes()->where('menu_item_id', $bucket->id)->count());

        // Again with the columns blank (or missing): nothing changes.
        $import("Name,Category,Price,SKU,Low-stock level,Has expiry date\nMilk 1L,Dairy,13.00,MILK1,,\n")->assertSessionHasNoErrors();
        $import("Name,Category,Price,SKU\nMilk 1L,Dairy,13.00,MILK1\n")->assertSessionHasNoErrors();
        $this->assertTrue($milk->fresh()->has_expiry);
        $this->assertEquals(24, StockItem::withoutGlobalScopes()->where('menu_item_id', $milk->id)->max('low_stock_threshold'));

        // Changed: every branch follows.
        $import("Name,Category,Price,SKU,Low-stock level,Has expiry date\nMilk 1L,Dairy,13.00,MILK1,6,No\n")->assertSessionHasNoErrors();
        $this->assertFalse($milk->fresh()->has_expiry);
        $this->assertEquals([6.0, 6.0], StockItem::withoutGlobalScopes()->where('menu_item_id', $milk->id)->pluck('low_stock_threshold')->map(fn ($l) => (float) $l)->all());

        // Wrong values: nothing imported, each row named.
        $import("Name,Category,Price,SKU,Low-stock level,Has expiry date\nSoap,Home,5.00,SOAP1,lots,Maybe\n")
            ->assertSessionHas('import_errors', fn ($errors) => count($errors) === 2 && str_contains($errors[0], 'Row 2') && str_contains($errors[1], 'Yes or No'));
        $this->assertDatabaseMissing('menu_items', ['sku' => 'SOAP1']);

        // The template has both columns.
        $template = $this->actingAs($this->owner)->get(route('dashboard.products.import.template'))->streamedContent();
        $this->assertStringContainsString('"Low-stock level","Has expiry date"', $template);
    }

    public function test_an_imported_medicine_always_has_an_expiry_date(): void
    {
        app(BusinessType::class)->set(BusinessType::PHARMACY);

        $this->actingAs($this->owner)->post(route('dashboard.products.import.store'), ['file' => $this->csv("Name,Category,Price,SKU,Class,Has expiry date\nAmoxicillin,Antibiotics,20.00,AMOX,POM,No\n")])
            ->assertSessionHasNoErrors();

        $this->assertTrue(MenuItem::where('sku', 'AMOX')->first()->has_expiry);
    }

    public function test_products_with_an_expiry_date_are_tagged_wherever_they_are_listed(): void
    {
        $dated = $this->product(['name' => 'Fresh milk', 'sku' => 'FM1', 'has_expiry' => true]);
        $plain = $this->product(['name' => 'Bucket', 'sku' => 'BK1']);
        $this->stocked($dated, 0, 5);
        $this->stocked($plain, 0, 5);
        $as = fn () => $this->actingAs($this->owner)->withSession(['current_branch_id' => $this->branch->id]);
        $tag = '>Expiry</span>';

        // Products list and Stock levels: one tag, on the milk's row.
        foreach ([route('dashboard.menu-items.index'), route('dashboard.inventory.index')] as $url) {
            $html = $as()->get($url)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/Fresh milk.{0,600}'.preg_quote($tag, '/').'/s', $html, $url);
            $this->assertDoesNotMatchRegularExpression('/Bucket.{0,300}'.preg_quote($tag, '/').'/s', $html, $url);
        }

        // The till's search.
        $found = collect($as()->getJson(route('dashboard.pos.products', ['q' => 'F']))->json('products'))->keyBy('sku');
        $this->assertTrue($found['FM1']['expiry']);

        // A stock count.
        $count = app(StockCountService::class)->start($this->branch->id, $this->owner);
        $as()->get(route('dashboard.inventory.counts.show', $count))->assertOk()
            ->assertSeeInOrder(['Fresh milk', $tag], false);
    }

    private function csv(string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'products').'.csv';
        file_put_contents($path, $content);

        return new UploadedFile($path, 'products.csv', 'text/csv', null, true);
    }

    public function test_extra_units_found_in_a_count_need_their_expiry_date(): void
    {
        $dated = $this->product(['name' => 'Yoghurt', 'has_expiry' => true]);
        app(PurchaseOrderService::class)->receiveWithoutOrder($this->branch->id, null, [['menu_item_id' => $dated->id, 'quantity' => 4, 'unit_cost' => '5.00', 'expiry_date' => now('Africa/Accra')->addDays(20)->toDateString()]], $this->owner);
        $counts = app(StockCountService::class);
        $count = $counts->start($this->branch->id, $this->owner);
        $line = $count->items()->whereHas('stockItem', fn ($q) => $q->where('menu_item_id', $dated->id))->firstOrFail();

        // Found 7 where the system had 4, with no date: Finish is refused.
        $this->actingAs($this->owner)->put(route('dashboard.inventory.counts.update', $count), ['counted' => [$line->id => '7'], 'finish' => '1'])
            ->assertSessionHasErrors("expiry.{$line->id}");
        $this->assertSame(StockCount::OPEN, $count->fresh()->status);

        $expiry = now('Africa/Accra')->addMonths(6)->toDateString();
        $this->actingAs($this->owner)->put(route('dashboard.inventory.counts.update', $count), ['counted' => [$line->id => '7'], 'expiry' => [$line->id => $expiry], 'finish' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame(StockCount::FINISHED, $count->fresh()->status);
        $extra = StockBatch::where('stock_item_id', $line->stock_item_id)->whereDate('expiry_date', $expiry)->firstOrFail();
        $this->assertEquals(3, $extra->quantity);
        $this->assertSame(0, StockBatch::whereNull('expiry_date')->count());
    }

    public function test_the_expiry_alert_runs_for_a_shop_and_reaches_managers(): void
    {
        Queue::fake();
        $manager = $this->user('manager', $this->branch, '+233241000003');
        $dated = $this->product(['name' => 'Bread', 'has_expiry' => true]);
        app(PurchaseOrderService::class)->receiveWithoutOrder($this->branch->id, null, [['menu_item_id' => $dated->id, 'quantity' => 4, 'unit_cost' => '5.00', 'expiry_date' => now('Africa/Accra')->addDays(5)->toDateString()]], $this->owner);

        $this->artisan('expresspos:expiry-alerts')->expectsOutputToContain('Expiry at Madina: 1 batches expire within')->assertSuccessful();

        Queue::assertPushed(SendSms::class, 1);
        $this->assertContains($manager->id, collect($this->pushed)->firstWhere('title', 'Expiry at Madina')['users']);
    }

    public function test_the_dashboard_shows_stock_alerts_for_the_branches_each_person_sees(): void
    {
        $manager = $this->user('manager', $this->branch);
        $low = $this->stocked($this->product(['name' => 'Sugar 1kg']), 2, 10);
        $this->stocked($this->product(['name' => 'Rice 5kg']), 1, 10, $this->other);
        $dated = $this->product(['name' => 'Eggs crate', 'has_expiry' => true]);
        app(PurchaseOrderService::class)->receiveWithoutOrder($this->branch->id, null, [['menu_item_id' => $dated->id, 'quantity' => 4, 'unit_cost' => '5.00', 'expiry_date' => now('Africa/Accra')->addDays(10)->toDateString()]], $this->owner);

        // The owner: every branch.
        $this->actingAs($this->owner)->get(route('dashboard.performance'))->assertOk()
            ->assertSee('Stock alerts')->assertSee('Sugar 1kg')->assertSee('Rice 5kg')->assertSee('1 batch expires within 90 days.');

        // A manager: their own branch only.
        $manager->forceFill(['current_branch_id' => $this->branch->id])->save();
        $this->actingAs($manager)->get(route('dashboard.performance'))->assertOk()
            ->assertSee('Sugar 1kg')->assertDontSee('Rice 5kg');
    }

    public function test_a_restaurant_without_the_stock_module_has_no_stock_alerts_panel(): void
    {
        app(BusinessType::class)->set(BusinessType::RESTAURANT);
        app(ModuleService::class)->set(ModuleService::STOCK, false);

        $this->actingAs($this->owner)->get(route('dashboard.performance'))->assertOk()->assertDontSee('Stock alerts');
    }
}
