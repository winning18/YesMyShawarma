<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Claim;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Payer;
use App\Models\PayerPrice;
use App\Models\Shift;
use App\Models\User;
use App\Services\Insurance\ClaimService;
use App\Services\Reports\OrderReportService;
use App\Services\Settings\BusinessType;
use App\Services\Users\PinService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * NHIS and private insurance at a pharmacy (owner-approved 2026-11-28;
 * plan step R6): the scheme's prices at the till, its share as a claim, the
 * till expecting only the patient's part, and the claims workflow.
 */
class InsuranceTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private MenuItem $para;

    private MenuItem $vitc;

    private Payer $nhis;

    private Payer $acacia;

    private User $cashier;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BusinessType::class)->set(BusinessType::PHARMACY);
        $this->branch = Branch::create(['name' => 'Madina', 'slug' => 'madina', 'phone' => '+233200000001', 'address' => 'A', 'lat' => 5.6, 'lng' => -0.1, 'opens_at' => '00:00', 'closes_at' => '23:59']);
        $category = Category::create(['name' => 'Medicines', 'slug' => 'medicines']);
        $make = fn (string $name, int $price, string $sku) => tap(MenuItem::create(['category_id' => $category->id, 'name' => $name, 'slug' => str($name)->slug(), 'base_price' => $price, 'sku' => $sku]),
            fn ($m) => $this->branch->menuItems()->attach($m->id, ['is_available' => true]));
        $this->para = $make('Paracetamol 500mg', 100, 'PARA');
        $this->vitc = $make('Vitamin C', 500, 'VITC');

        $this->nhis = Payer::create(['name' => 'NHIS', 'kind' => Payer::NHIS]);
        $this->acacia = Payer::create(['name' => 'Acacia Health', 'kind' => Payer::PRIVATE, 'copay_percent' => 20]);
        PayerPrice::create(['payer_id' => $this->nhis->id, 'menu_item_id' => $this->para->id, 'code' => 'PARACETTA1', 'price' => 60]);
        PayerPrice::create(['payer_id' => $this->acacia->id, 'menu_item_id' => $this->para->id, 'price' => 100]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $this->cashier = User::factory()->create();
        $this->cashier->assignRole('staff');
        $this->manager = User::factory()->create();
        $this->manager->assignRole('manager');
        app(PinService::class)->set($this->manager, '4321');
        $this->manager->refresh();
    }

    private function till(): static
    {
        return $this->actingAs($this->cashier)->withSession(['current_branch_id' => $this->branch->id]);
    }

    private function asManager(): static
    {
        return $this->actingAs($this->manager)->withSession(['current_branch_id' => $this->branch->id]);
    }

    private function sell(Payer $payer, array $items): Order
    {
        foreach ($items as [$product, $qty]) {
            $this->till()->postJson(route('dashboard.pos.add-product'), ['menu_item_id' => $product->id, 'quantity' => $qty])->assertOk();
        }
        $this->till()->postJson(route('dashboard.pos.payer'), ['payer_id' => $payer->id, 'member_name' => 'Ama Mensah', 'member_number' => 'NH-1234567', 'ccc_code' => '88231'])->assertOk();
        $this->till()->postJson(route('dashboard.pos.orders.store'), ['fulfilment_type' => 'pickup', 'payment_method' => 'cash'])->assertOk();

        return Order::latest('id')->first();
    }

    public function test_an_nhis_sale_charges_the_nhis_price_and_claims_it_with_the_patient_paying_the_rest(): void
    {
        $this->till()->postJson(route('dashboard.pos.add-product'), ['menu_item_id' => $this->para->id, 'quantity' => 10]);
        $this->till()->postJson(route('dashboard.pos.payer'), ['payer_id' => $this->nhis->id, 'member_name' => 'Ama', 'member_number' => 'NH-1'])
            ->assertOk()->assertJsonPath('payer.owes', 600)->assertJsonPath('subtotal', 600)->assertJsonPath('lines.0.unit_price_snapshot', 60);
        $this->till()->deleteJson(route('dashboard.pos.payer'))->assertJsonPath('payer', null)->assertJsonPath('subtotal', 1000);
        $this->till()->deleteJson(route('dashboard.pos.cart.remove', session('pos_cart')['items'][0]['id']));

        $order = $this->sell($this->nhis, [[$this->para, 10], [$this->vitc, 1]]);

        $this->assertSame([600 + 500, 600], [$order->total, $order->claim_total], 'Vitamin C isn\'t covered: the patient pays it');
        $this->assertSame(500, (int) $order->payments()->value('amount'), 'the patient\'s part');
        $claim = Claim::sole();
        $this->assertSame([Claim::TO_SUBMIT, 600, 'Ama Mensah', 'NH-1234567', '88231'], [$claim->status, $claim->amount, $claim->member_name, $claim->member_number, $claim->ccc_code]);
        $this->assertSame([['PARACETTA1', 10, 60, 600]], $claim->items->map(fn ($i) => [$i->code, $i->quantity, $i->unit_price, $i->amount])->all());
    }

    public function test_a_private_insurer_claims_less_its_co_pay(): void
    {
        $order = $this->sell($this->acacia, [[$this->para, 5]]);

        $this->assertSame([500, 400], [$order->total, $order->claim_total], '20% co-pay: the patient pays 100');
        $this->assertSame(100, (int) $order->payments()->value('amount'));
    }

    public function test_the_till_expects_only_the_patients_part_and_sales_keep_the_full_value(): void
    {
        $shift = Shift::create(['user_id' => $this->cashier->id, 'branch_id' => $this->branch->id, 'started_at' => now()->subMinute(), 'starting_cash' => 0]);
        $this->sell($this->nhis, [[$this->para, 10], [$this->vitc, 1]]);

        $this->assertSame(500, app(OrderReportService::class)->sharedTillSales($shift));
        $this->assertSame(1100, app(OrderReportService::class)->financialSummary(now()->subHour(), now()->addHour())['revenue_total']);
    }

    public function test_claims_are_submitted_paid_in_parts_or_rejected(): void
    {
        $first = $this->sell($this->nhis, [[$this->para, 10]])->claim;
        $second = $this->sell($this->nhis, [[$this->para, 5]])->claim;

        $this->asManager()->get(route('dashboard.insurance.claims.index'))->assertOk()->assertSee('NHIS')->assertSee('GH₵9.00');
        $this->asManager()->post(route('dashboard.insurance.claims.submit'), ['claims' => [$first->id, $second->id]])->assertSessionHas('status', '2 claims marked submitted.');

        $this->asManager()->post(route('dashboard.insurance.claims.pay', $first), ['amount' => '7.00'])->assertSessionHasErrors('amount');
        $this->asManager()->post(route('dashboard.insurance.claims.pay', $first), ['amount' => '4.00']);
        $this->assertSame([Claim::PART_PAID, 200], [$first->fresh()->status, $first->fresh()->owed()]);
        $this->asManager()->post(route('dashboard.insurance.claims.pay', $first), ['amount' => '2.00']);
        $this->assertSame(Claim::PAID, $first->fresh()->status);

        $this->asManager()->post(route('dashboard.insurance.claims.reject', $second), ['reason' => 'Card expired']);
        $this->assertSame([Claim::REJECTED, 0], [$second->fresh()->status, $second->fresh()->owed()]);
        $this->assertTrue($first->order->events()->where('meta->action', 'claim_paid')->exists(), 'each step is on the sale\'s record');
        $this->assertCount(0, app(ClaimService::class)->owedByPayer($this->branch->id));
    }

    public function test_a_months_claims_export_line_by_line(): void
    {
        $this->sell($this->nhis, [[$this->para, 10]]);

        $response = $this->asManager()->get(route('dashboard.insurance.claims.export', ['payer' => $this->nhis->id, 'month' => now('Africa/Accra')->format('Y-m')]))->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('"Member name","Member number",CCC,Code', $csv);
        $this->assertStringContainsString('"Ama Mensah",NH-1234567,88231,PARACETTA1,"Paracetamol 500mg",10,0.60,6.00', $csv);
    }

    public function test_a_price_list_is_imported_and_a_bad_row_saves_nothing(): void
    {
        $file = fn (string $content) => new UploadedFile(tap(tempnam(sys_get_temp_dir(), 'nhis').'.csv', fn ($p) => file_put_contents($p, $content)), 'nhis.csv', 'text/csv', null, true);
        $url = route('dashboard.insurance.payers.prices.import', $this->nhis);

        $this->asManager()->post($url, ['file' => $file("SKU,Code,Price\nVITC,VITCTAB1,3.50\nNOPE,X,1\n")])->assertSessionHasErrors('file');
        $this->assertNull(PayerPrice::where('menu_item_id', $this->vitc->id)->first());

        $this->asManager()->post($url, ['file' => $file("SKU,Code,Price\nVITC,VITCTAB1,3.50\nPARA,PARACETTA2,0.70\n")])->assertSessionHas('status', '2 prices saved.');
        $this->assertSame([350, 70, 'PARACETTA2'], [PayerPrice::where('menu_item_id', $this->vitc->id)->value('price'), PayerPrice::where('payer_id', $this->nhis->id)->where('menu_item_id', $this->para->id)->value('price'), PayerPrice::where('payer_id', $this->nhis->id)->where('menu_item_id', $this->para->id)->value('code')]);
        $this->asManager()->get(route('dashboard.insurance.payers.edit', $this->nhis))->assertOk()->assertSee('VITCTAB1');
    }

    public function test_a_scheme_sale_cant_be_returned_at_the_till(): void
    {
        $order = $this->sell($this->nhis, [[$this->para, 10]]);
        $this->till()->getJson(route('dashboard.pos.returns.find', ['reference' => $order->reference]))->assertStatus(422)
            ->assertJsonPath('errors.reference.0', 'Sale '.$order->reference.' was billed to NHIS or an insurer, so it can\'t be returned at the till. Ask a manager.');
    }

    public function test_only_managers_handle_claims_and_only_at_a_pharmacy(): void
    {
        $this->till()->get(route('dashboard.insurance.claims.index'))->assertForbidden();
        $this->nhis->update(['is_active' => false]);
        $this->till()->postJson(route('dashboard.pos.payer'), ['payer_id' => $this->nhis->id, 'member_name' => 'A', 'member_number' => '1'])->assertStatus(422);

        app(BusinessType::class)->set(BusinessType::SHOP);
        $this->asManager()->get(route('dashboard.insurance.claims.index'))->assertNotFound();
    }
}
