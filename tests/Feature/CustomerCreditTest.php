<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\CreditAccount;
use App\Models\CreditEntry;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Shift;
use App\Models\User;
use App\Services\Credit\CreditService;
use App\Services\Modules\ModuleService;
use App\Services\Reports\OrderReportService;
use App\Services\Settings\BusinessType;
use App\Services\Users\PinService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Customer credit (owner-approved 2026-11-28; plan step R10; the
 * customer_credit module, any business): accounts with a limit, sales on
 * account, payments, returns, statements and ageing, and the till.
 */
class CustomerCreditTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private MenuItem $cement;

    private User $cashier;

    private User $manager;

    private CreditAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BusinessType::class)->set(BusinessType::SHOP);
        $this->branch = Branch::create(['name' => 'Kasoa', 'slug' => 'kasoa', 'phone' => '+233200000001', 'address' => 'A', 'lat' => 5.5, 'lng' => -0.4, 'opens_at' => '00:00', 'closes_at' => '23:59', 'is_active' => true]);
        $category = Category::create(['name' => 'Building', 'slug' => 'building']);
        $this->cement = MenuItem::create(['category_id' => $category->id, 'name' => 'Cement 50kg', 'slug' => 'cement', 'base_price' => 9500, 'is_active' => true]);
        $this->branch->menuItems()->attach($this->cement->id, ['is_available' => true]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $this->cashier = User::factory()->create();
        $this->cashier->assignRole('staff');
        $this->manager = User::factory()->create();
        $this->manager->assignRole('manager');
        app(PinService::class)->set($this->manager, '4321');
        $this->manager->refresh();

        $this->account = app(CreditService::class)->open('0241112222', 'Kofi Mensah', 'Mensah Builders', '500.00', $this->manager);
    }

    private function till(): static
    {
        return $this->actingAs($this->cashier)->withSession(['current_branch_id' => $this->branch->id]);
    }

    private function asManager(): static
    {
        return $this->actingAs($this->manager)->withSession(['current_branch_id' => $this->branch->id]);
    }

    private function sellOnAccount(int $bags, array $extra = [])
    {
        $this->till()->postJson(route('dashboard.pos.add-product'), ['menu_item_id' => $this->cement->id, 'quantity' => $bags])->assertOk();

        return $this->till()->postJson(route('dashboard.pos.orders.store'), ['fulfilment_type' => 'pickup', 'payment_method' => 'account', 'credit_account_id' => $this->account->id, ...$extra]);
    }

    public function test_an_account_is_opened_once_per_customer(): void
    {
        $this->assertSame(['Mensah Builders', 50000, 0], [$this->account->displayName(), $this->account->credit_limit, $this->account->balance]);
        $this->asManager()->post(route('dashboard.credit.store'), ['phone' => '024 111 2222', 'name' => 'Kofi', 'credit_limit' => '10'])->assertSessionHasErrors('phone');
        $this->asManager()->get(route('dashboard.credit.index'))->assertOk()->assertSee('Mensah Builders');
        $this->till()->get(route('dashboard.credit.index'))->assertForbidden();
    }

    public function test_a_sale_on_account_adds_to_the_balance_and_not_to_the_till(): void
    {
        $shift = Shift::create(['user_id' => $this->cashier->id, 'branch_id' => $this->branch->id, 'started_at' => now()->subMinute(), 'starting_cash' => 0]);
        $this->till()->getJson(route('dashboard.pos.credit-accounts', ['q' => 'mensah']))->assertJsonPath('accounts.0.available', 50000);

        $this->sellOnAccount(4)->assertOk();

        $order = Order::sole();
        $this->assertSame([Order::ON_ACCOUNT, 'paid', 38000], [$order->payment_method, $order->payment_status, $order->total]);
        $this->assertSame('Kofi Mensah', $order->customer->name);
        $this->assertSame(38000, $this->account->fresh()->balance);
        $this->assertSame(0, app(OrderReportService::class)->sharedTillSales($shift), 'nothing in the till');
        $this->assertSame(38000, app(OrderReportService::class)->financialSummary(now()->subHour(), now()->addHour())['revenue_total'], 'still a sale');
    }

    public function test_over_the_limit_needs_a_managers_pin(): void
    {
        $this->sellOnAccount(6)->assertStatus(422)->assertJsonPath('message', 'This takes Mensah Builders over their credit limit: GH₵500.00 left of GH₵500.00. A manager can approve it, or take part payment.');
        $this->till()->postJson(route('dashboard.pos.orders.store'), ['fulfilment_type' => 'pickup', 'payment_method' => 'account', 'credit_account_id' => $this->account->id, 'credit_staff_code' => $this->manager->staff_code, 'credit_pin' => '4321'])->assertOk();

        $this->assertSame(57000, $this->account->fresh()->balance);
        $this->assertStringContainsString('approved by '.$this->manager->name, CreditEntry::sole()->note);
    }

    public function test_a_closed_account_cant_buy(): void
    {
        $this->account->update(['is_active' => false]);
        $this->sellOnAccount(1)->assertStatus(422);
    }

    public function test_payments_at_the_till_go_into_its_takings_and_bank_payments_dont(): void
    {
        $this->sellOnAccount(4)->assertOk();
        $this->till()->postJson(route('dashboard.pos.credit-payments'), ['credit_account_id' => $this->account->id, 'amount' => '100', 'method' => 'cash'])->assertStatus(422)->assertJsonPath('message', 'Open the till first: a payment goes into a till\'s takings.');

        $shift = Shift::create(['user_id' => $this->cashier->id, 'branch_id' => $this->branch->id, 'started_at' => now()->subMinute(), 'starting_cash' => 0]);
        $this->till()->postJson(route('dashboard.pos.credit-payments'), ['credit_account_id' => $this->account->id, 'amount' => '100', 'method' => 'cash'])->assertOk();
        $this->asManager()->post(route('dashboard.credit.payment', $this->account), ['amount' => '80', 'method' => 'bank', 'reference' => 'GCB-77'])->assertRedirect();

        $this->assertSame(38000 - 10000 - 8000, $this->account->fresh()->balance);
        $this->assertSame(10000, app(OrderReportService::class)->sharedTillSales($shift), 'only the cash at the till');
    }

    public function test_a_return_of_an_account_sale_comes_off_the_balance(): void
    {
        $shift = Shift::create(['user_id' => $this->cashier->id, 'branch_id' => $this->branch->id, 'started_at' => now()->subMinute(), 'starting_cash' => 0]);
        $this->sellOnAccount(4)->assertOk();
        $order = Order::sole();

        $this->till()->postJson(route('dashboard.pos.returns.store', $order), ['quantities' => [$order->items->sole()->id => 1], 'reason' => 'Extra bag', 'staff_code' => $this->manager->staff_code, 'pin' => '4321'])
            ->assertOk()->assertJsonPath('message', 'Return done: GH₵95.00 taken off the customer\'s account.');

        $this->assertSame(28500, $this->account->fresh()->balance);
        $this->assertSame(0, app(OrderReportService::class)->sharedTillSales($shift), 'no cash left the till');
    }

    public function test_the_statement_and_ageing(): void
    {
        $this->travel(-70)->days();
        app(CreditService::class)->adjust($this->account, '200', 'Opening balance', $this->branch->id, $this->manager);
        $this->travelBack();
        $this->sellOnAccount(1)->assertOk();
        app(CreditService::class)->recordPayment($this->account->fresh(), '50', 'bank', $this->branch->id, $this->manager);

        $age = app(CreditService::class)->ageing($this->account->fresh());
        $this->assertSame([9500, 0, 15000, 0], [$age['0_30'], $age['31_60'], $age['61_90'], $age['over_90']], 'the payment clears the oldest first');

        $this->asManager()->get(route('dashboard.credit.show', $this->account))->assertOk()->assertSee('Opening balance')->assertSee('Sale on account')->assertSee('GH₵245.00');
        $this->asManager()->get(route('dashboard.credit.show', [$this->account, 'print' => 1]))->assertOk()->assertSee('Account statement');
    }

    public function test_a_restaurant_can_sell_on_account_too_and_it_vanishes_when_off(): void
    {
        app(BusinessType::class)->set(BusinessType::RESTAURANT);
        $this->till()->postJson(route('dashboard.pos.cart.add'), ['menu_item_id' => $this->cement->id, 'quantity' => 1, 'option_ids' => []])->assertOk();
        $this->till()->postJson(route('dashboard.pos.orders.store'), ['fulfilment_type' => 'pickup', 'payment_method' => 'account', 'credit_account_id' => $this->account->id])->assertOk();
        $this->assertSame(9500, $this->account->fresh()->balance);

        app(ModuleService::class)->set(ModuleService::CUSTOMER_CREDIT, false);
        $this->till()->postJson(route('dashboard.pos.cart.add'), ['menu_item_id' => $this->cement->id, 'quantity' => 1, 'option_ids' => []]);
        $this->till()->postJson(route('dashboard.pos.orders.store'), ['fulfilment_type' => 'pickup', 'payment_method' => 'account', 'credit_account_id' => $this->account->id])->assertStatus(422);
        $this->asManager()->get(route('dashboard.credit.index'))->assertNotFound();
    }
}
