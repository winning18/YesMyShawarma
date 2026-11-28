<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\DeliveryArea;
use App\Models\Order;
use App\Services\Branches\BranchContext;
use App\Services\Modules\ModuleService;
use App\Services\Orders\RefundService;
use App\Services\Tables\TableTabService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The sidebar's Orders > Web/POS dropdown links here — a paginated record
 * of every order (any status), as distinct from OrderDashboardController's
 * live acknowledgement/in-progress board. Same ?channel= filter and the
 * same orders.view permission, different purpose: history, not action.
 */
class OrderHistoryController extends Controller
{
    /**
     * @var list<string>
     */
    private const RANGE_PRESETS = ['today', 'yesterday', '7', '30', 'week', 'month', 'last_month', 'custom'];

    public function index(Request $request, BranchContext $context): View
    {
        Gate::authorize('viewAny', Order::class);

        $user = $request->user();
        $branchId = $context->id();
        $isOwner = $context->hasRoleAtAnyBranch($user, 'owner');
        $isStaff = $branchId && $context->primaryRoleFor($user, $branchId) === 'staff';

        $channel = $this->channelFilter($request);
        $filters = $this->filters($request);
        [$from, $to] = $this->dateRange($filters);

        // Only the owner's all-branches view lists more than one branch —
        // everyone else is already held to their current branch
        // (BranchScope), so a branch filter would mean nothing to them
        // (owner, 2026-11-20: owner only for now).
        $byBranch = $isOwner && $branchId === null;
        if (! $byBranch) {
            $filters['branch'] = null;
        }

        $orders = $this->orders($channel, $filters, $from, $to);

        return view('orders.history', [
            'orders' => $orders,
            // Tables (2026-11-20): "Bill YMGS-T-4KQ7 · round 2 of 3" for each round.
            'rounds' => collect($orders->items())->filter(fn ($order) => $order->table_tab_id)
                ->mapWithKeys(fn ($order) => [$order->id => app(TableTabService::class)->roundOf($order)])
                ->all(),
            'branchOptions' => $byBranch ? Branch::orderBy('name')->get(['id', 'name']) : null,
            'channel' => $channel,
            'filters' => $filters,
            // The *resolved* window, not the raw from/to query params —
            // a named preset (range=7) never populates $filters['from']/
            // ['to'] at all, but the date-range picker's hidden fields
            // still need real dates so re-submitting the form for an
            // unrelated filter (e.g. just changing Status) carries the
            // active date window forward instead of silently dropping it.
            'dateFrom' => $from?->toDateString(),
            'dateTo' => $to?->toDateString(),
            'statuses' => Order::STATUSES,
            'locations' => DeliveryArea::orderBy('name')->pluck('name'),
            'isStaff' => $isStaff,
            // Never forced here, unlike the Dashboard/POS — this is a
            // read-only page, not order processing, so a staff member with
            // no active shift (most commonly: their shift just ended, or a
            // multi-branch account that's simply never started one today)
            // must still be able to use it. No branch-pick redirect either,
            // for the same reason — unlike Dashboard/POS, reaching this
            // page was never meant to require a shift at a specific branch,
            // only a branch (ResolveCurrentBranch already guarantees that
            // much for every branch-gated page). The shift widget itself
            // still shows and still lets them start one from here if they
            // want to — "forced" only ever meant "blocking", never "hidden".
            'forceShiftStart' => false,
            'ordersUrl' => $isStaff ? route('dashboard') : route('dashboard.orders.live'),
            'branchId' => $branchId,
            // Owner can still review history, but the live board/POS it
            // toggles to and the shift widget are not owner features at
            // all — see dashboard/_channel-header.blade.php.
            'hideOperationalControls' => $isOwner,
        ]);
    }

    public function show(Order $order, RefundService $refunds): View
    {
        Gate::authorize('view', $order);

        return view('orders.show', [
            // Tables (2026-11-20): the bill this round is on.
            'round' => app(TableTabService::class)->roundOf($order->loadMissing('tableTab.table')),
            'order' => $order->load([
                'items.options', 'customer', 'branch', 'rider', 'promotion',
                'payments',
                'events' => fn ($query) => $query->orderBy('created_at'),
                'refunds' => fn ($query) => $query->latest(),
                'refunds.requestedBy', 'refunds.completedBy',
                'complimentary.recipientUser', 'complimentary.recordedBy', 'complimentary.reviewedBy',
            ]),
            // orders.refund (owner/manager/general_manager, payments.md's
            // Refunds section — all three have identical rights) skips
            // the approval step entirely, unlike a plain staff request.
            'canRefundDirectly' => Gate::allows('orders.refund'),
            'remainingRefundBalance' => $order->payment_status === 'paid' ? $refunds->remainingBalance($order) : 0,
        ]);
    }

    /**
     * @return array{search: ?string, status: ?string, fulfilment_type: ?string, payment_method: ?string, location: ?string, branch: ?int, range: ?string, from: ?string, to: ?string}
     */
    private function filters(Request $request): array
    {
        return $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', Rule::in(Order::STATUSES)],
            'fulfilment_type' => ['nullable', 'in:pickup,dine_in,counter,delivery'],
            'payment_method' => ['nullable', 'in:cash,momo,paystack'.(app(ModuleService::class)->enabled(ModuleService::BOLT_FOOD) ? ',bolt_food' : '')],
            'location' => ['nullable', 'string', 'max:255'],
            'branch' => ['nullable', 'integer'],
            'range' => ['nullable', Rule::in(self::RANGE_PRESETS)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
    }

    /**
     * Days/weeks/months quick presets, all in Africa/Accra local time since
     * that's the timezone staff actually think in — placed_at is compared
     * against the UTC-converted boundary at query time. An explicit
     * from/to (the date-range picker's calendar, or a hand-typed query
     * string) always wins outright over any 'range' preset, rather than
     * needing 'range=custom' set alongside it — the picker never submits
     * that field at all, only from/to. Neither present (and no named
     * preset either) means no date filtering at all.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private function dateRange(array $filters): array
    {
        if (filled($filters['from'] ?? null) || filled($filters['to'] ?? null)) {
            $from = filled($filters['from'] ?? null) ? Carbon::parse($filters['from'], 'Africa/Accra')->startOfDay() : null;
            $to = filled($filters['to'] ?? null) ? Carbon::parse($filters['to'], 'Africa/Accra')->endOfDay() : null;

            if ($from && $to && $from->gt($to)) {
                [$from, $to] = [$to->clone()->startOfDay(), $from->clone()->endOfDay()];
            }

            return [$from, $to];
        }

        $now = Carbon::now('Africa/Accra');

        return match ($filters['range'] ?? null) {
            'today' => [$now->clone()->startOfDay(), $now->clone()->endOfDay()],
            'yesterday' => [$now->clone()->subDay()->startOfDay(), $now->clone()->subDay()->endOfDay()],
            '7' => [$now->clone()->subDays(6)->startOfDay(), $now->clone()->endOfDay()],
            '30' => [$now->clone()->subDays(29)->startOfDay(), $now->clone()->endOfDay()],
            'week' => [$now->clone()->startOfWeek(), $now->clone()->endOfWeek()],
            'month' => [$now->clone()->startOfMonth(), $now->clone()->endOfMonth()],
            'last_month' => [$now->clone()->subMonthNoOverflow()->startOfMonth(), $now->clone()->subMonthNoOverflow()->endOfMonth()],
            default => [null, null],
        };
    }

    private function orders(?string $channel, array $filters, ?Carbon $from, ?Carbon $to): LengthAwarePaginator
    {
        return Order::with(['customer', 'branch:id,name', 'tableTab'])
            ->when($channel, fn ($query, $value) => $query->where('channel', $value))
            ->when($filters['branch'] ?? null, fn ($query, $value) => $query->where('branch_id', $value))
            ->when($filters['search'] ?? null, fn ($query, $value) => $query->where(
                fn ($query) => $query->where('reference', 'like', "%{$value}%")
                    // A table bill's number finds every round on it.
                    ->orWhereHas('tableTab', fn ($query) => $query->where('reference', 'like', "%{$value}%"))
                    ->orWhereHas('customer', fn ($query) => $query->where('name', 'like', "%{$value}%")->orWhere('phone', 'like', "%{$value}%"))
            ))
            ->when($filters['status'] ?? null, fn ($query, $value) => $query->where('status', $value))
            ->when($filters['fulfilment_type'] ?? null, fn ($query, $value) => $query->where('fulfilment_type', $value))
            ->when($filters['payment_method'] ?? null, fn ($query, $value) => $query->where('payment_method', $value))
            ->when($filters['location'] ?? null, fn ($query, $value) => $query->where('delivery_address_snapshot->area_name', $value))
            ->when($from, fn ($query) => $query->where('placed_at', '>=', $from->clone()->utc()))
            ->when($to, fn ($query) => $query->where('placed_at', '<=', $to->clone()->utc()))
            ->orderByDesc('placed_at')
            ->paginate(20)
            ->withQueryString();
    }

    private function channelFilter(Request $request): ?string
    {
        $channel = $request->query('channel');

        return in_array($channel, ['web', 'pos'], true) ? $channel : null;
    }
}
