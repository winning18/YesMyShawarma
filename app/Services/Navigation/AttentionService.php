<?php

namespace App\Services\Navigation;

use App\Models\Branch;
use App\Models\Claim;
use App\Models\ComplimentaryOrder;
use App\Models\CreditAccount;
use App\Models\DamageReport;
use App\Models\MarketList;
use App\Models\Order;
use App\Models\PrintJob;
use App\Models\Refund;
use App\Models\Shift;
use App\Models\User;
use App\Services\Branches\BranchContext;
use App\Services\Credit\CreditService;
use App\Services\Modules\ModuleService;
use App\Services\Settings\BusinessType;
use App\Services\Users\PageAccessService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * "Needs attention" (owner, 2026-11-30): everything waiting on someone, for
 * the Dashboard panel and the alert bell (the `alert_bell` module). Each
 * person sees only what they can act on, at their branches (an owner every
 * branch). Stock and expiry have their own panel (StockAttentionService).
 *
 * - Waiting for approval: refunds, market lists, freebies, damage reports.
 * - Orders: web orders not accepted yet; receipts or tickets that failed to print.
 * - Money: insurance claims to submit, customer credit over 30 days, tills
 *   left open from an earlier day.
 */
class AttentionService
{
    public function __construct(
        private readonly BranchContext $branches,
        private readonly ModuleService $modules,
        private readonly BusinessType $type,
        private readonly PageAccessService $pages,
    ) {}

    /**
     * @return list<array{key: string, group: string, label: string, count: int, url: string}>
     */
    public function items(?User $user): array
    {
        if ($user === null) {
            return [];
        }
        $can = fn (string $ability, mixed $args = []) => Gate::forUser($user)->allows($ability, $args);
        $on = fn (string $module) => $this->modules->enabled($module);
        $branchIds = $this->branches->hasRoleAtAnyBranch($user, 'owner')
            ? Branch::pluck('id')->all()
            : $this->branches->branchIdsFor($user)->all();
        if ($branchIds === []) {
            return [];
        }
        $today = Carbon::now('Africa/Accra')->startOfDay()->utc();
        $items = [];
        $add = function (string $key, string $group, int $count, string $label, string $url) use (&$items) {
            if ($count > 0) {
                $items[] = ['key' => $key, 'group' => $group, 'label' => $label, 'count' => $count, 'url' => $url];
            }
        };
        $approval = __('Waiting for approval');
        $orders = __('Orders');
        $money = __('Money and credit');

        if ($on(ModuleService::REFUNDS) && $can('orders.refund')) {
            $n = Refund::withoutGlobalScopes()->whereIn('branch_id', $branchIds)->where('status', Refund::STATUS_PENDING)->count();
            $add('refunds', $approval, $n, trans_choice('{1} 1 refund to approve|[2,*] :count refunds to approve', $n), route('dashboard.refunds.index'));
        }
        if ($on(ModuleService::MARKET_LIST) && $can('market_lists.approve')) {
            $n = MarketList::withoutGlobalScopes()->whereIn('branch_id', $branchIds)->where('status', MarketList::STATUS_PENDING)->count();
            $add('market_lists', $approval, $n, trans_choice('{1} 1 market list to approve|[2,*] :count market lists to approve', $n), route('dashboard.market-lists.index'));
        }
        if ($on(ModuleService::FREEBIES) && $can('freebies.approve')) {
            $n = ComplimentaryOrder::where('status', ComplimentaryOrder::STATUS_PENDING)
                ->whereHas('order', fn ($q) => $q->withoutGlobalScopes()->whereIn('branch_id', $branchIds))->count();
            $add('freebies', $approval, $n, trans_choice('{1} 1 freebie to approve|[2,*] :count freebies to approve', $n), route('dashboard.freebies.index'));
        }
        if ($can('damage_reports.review')) {
            $n = DamageReport::withoutGlobalScopes()->whereIn('branch_id', $branchIds)->where('status', DamageReport::STATUS_PENDING)->count();
            $add('damage', $approval, $n, trans_choice('{1} 1 damage report to review|[2,*] :count damage reports to review', $n), route('dashboard.damage-reports.index'));
        }

        if ($can('viewAny', Order::class)) {
            $n = Order::withoutGlobalScopes()->whereIn('branch_id', $branchIds)->where('channel', 'web')->where('status', 'paid')->count();
            $add('web_orders', $orders, $n, trans_choice('{1} 1 website order not accepted yet|[2,*] :count website orders not accepted yet', $n), route('dashboard'));
            $n = PrintJob::whereIn('branch_id', $branchIds)->where('status', PrintJob::FAILED)
                ->whereNotIn('kind', [PrintJob::DRAWER, PrintJob::TEST, PrintJob::BILL])
                ->where('updated_at', '>', now()->subHours(3))
                ->whereNotExists(fn ($q) => $q->from('print_jobs as later')->whereColumn('later.order_id', 'print_jobs.order_id')
                    ->whereColumn('later.kind', 'print_jobs.kind')->whereColumn('later.id', '>', 'print_jobs.id')->where('later.status', PrintJob::PRINTED))
                ->count();
            $add('prints', $orders, $n, trans_choice('{1} 1 receipt or ticket didn\'t print|[2,*] :count receipts or tickets didn\'t print', $n), route('dashboard'));
        }

        if ($this->type->current() === BusinessType::PHARMACY && $this->pages->canSee($user, 'claims')) {
            $n = Claim::withoutGlobalScopes()->whereIn('branch_id', $branchIds)->where('status', Claim::TO_SUBMIT)->count();
            $add('claims', $money, $n, trans_choice('{1} 1 insurance claim to submit|[2,*] :count insurance claims to submit', $n), route('dashboard.insurance.claims.index'));
        }
        if ($on(ModuleService::CUSTOMER_CREDIT) && $this->pages->canSee($user, 'customer_credit')) {
            $credit = app(CreditService::class);
            $n = CreditAccount::where('balance', '>', 0)->get()->filter(fn (CreditAccount $a) => collect($credit->ageing($a))->only(['31_60', '61_90', 'over_90'])->sum() > 0)->count();
            $add('credit', $money, $n, trans_choice('{1} 1 credit account owes for over 30 days|[2,*] :count credit accounts owe for over 30 days', $n), route('dashboard.credit.index'));
        }
        if ($can('reports.view_operational')) {
            $n = Shift::withoutGlobalScopes()->whereIn('branch_id', $branchIds)->whereNull('ended_at')->where('started_at', '<', $today)->count();
            $add('tills', $money, $n, trans_choice('{1} 1 till still open from an earlier day|[2,*] :count tills still open from an earlier day', $n), route('dashboard.reports.today.index'));
        }

        return $items;
    }

    public function total(?User $user): int
    {
        return array_sum(array_column($this->items($user), 'count'));
    }
}
