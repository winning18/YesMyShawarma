<?php

namespace App\Http\Controllers;

use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\PrintJob;
use App\Models\User;
use App\Services\Branches\BranchContext;
use App\Services\Modules\ModuleService;
use App\Services\Orders\OrderTransferService;
use App\Services\Printing\PrintJobService;
use App\Services\Settings\SettingsService;
use App\Services\Shifts\CounterService;
use App\Services\Shifts\ShiftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class OrderDashboardController extends Controller
{
    private const VISIBLE_STATUSES = ['paid', 'accepted', 'preparing', 'ready', 'dispatched'];

    /**
     * "Dashboard" means something different per role: staff's is (and has
     * always been) this live acknowledgement board — POS/Orders and shifts
     * are the actual job. Owner/manager/general_manager land on the
     * business overview instead (PerformanceController) — POS, Orders and
     * starting a shift are not what an owner does, and a manager or
     * general_manager reaches the exact same board they always had via
     * the dedicated Orders nav item (live() below), not this route.
     */
    public function index(Request $request, BranchContext $context, ShiftService $shifts, OrderTransferService $transfers): View|RedirectResponse
    {
        Gate::authorize('viewAny', Order::class);

        $user = $request->user();
        $branchId = $context->id();

        // hasRoleAtAnyBranch, not primaryRoleFor($user, $branchId) — owner
        // commonly has no resolved branch at all (their default is the
        // cross-branch aggregate view, ResolveCurrentBranch never forces
        // one), so a branch-dependent check would silently miss them and
        // fall through to rendering the live board instead of redirecting.
        $isOwner = $context->hasRoleAtAnyBranch($user, 'owner');
        $role = $branchId ? $context->primaryRoleFor($user, $branchId) : null;

        if ($isOwner || in_array($role, ['manager', 'general_manager'], true)) {
            return redirect()->route('dashboard.performance');
        }

        // A multi-branch staff member whose current branch has no shift
        // open yet is sent to pick a branch first (BranchSelectionController)
        // rather than landing here and hitting board()'s own forced,
        // branch-less start-shift modal — that modal has no way to ask
        // which branch, so it would otherwise just silently reuse whichever
        // branch happened to be left over from a previous day (users.
        // current_branch_id persists across logins/sessions; it's never
        // cleared just because the shift it was set for has ended).
        // Deliberately re-fires every time there's no active shift, not
        // just once — a fresh branch choice before every new shift. Picking
        // a branch no longer starts one by itself, so without
        // `branch_just_confirmed` this would bounce straight back here in
        // an infinite loop the instant they're redirected back to
        // /dashboard; that one-request session flash (set only by
        // BranchSelectionController::store(), right after setting the
        // branch) lets that one return trip through, while any later,
        // ordinary visit to /dashboard — the flash already expired — still
        // re-triggers the choice exactly as before. If a shift is already
        // open at the current branch (another staff member got there first
        // today), there's nothing to pick — straight through to the board
        // below, already on shift.
        if ($role === 'staff' && ! $shifts->activeForBranch($branchId) && app(CounterService::class)->canTakeSalesHere($branchId) && $context->branchIdsFor($user)->count() > 1 && ! $request->session()->get('branch_just_confirmed')) {
            return redirect()->route('branches.select');
        }

        return $this->board($user, $branchId, $context, $shifts, $transfers, route('dashboard'));
    }

    /**
     * dashboard.orders.live — manager's route to the same board staff
     * lands on directly, now that index() redirects manager away from
     * route('dashboard'). Never reached by staff (their Dashboard link
     * already goes straight to index()) or owner (no nav path to this
     * route at all — see navigation-links.blade.php).
     */
    public function live(Request $request, BranchContext $context, ShiftService $shifts, OrderTransferService $transfers): View
    {
        Gate::authorize('viewAny', Order::class);

        return $this->board($request->user(), $context->id(), $context, $shifts, $transfers, route('dashboard.orders.live'));
    }

    private function board(User $user, ?int $branchId, BranchContext $context, ShiftService $shifts, OrderTransferService $transfers, string $ordersUrl): View
    {
        $isStaff = $branchId && $context->primaryRoleFor($user, $branchId) === 'staff';

        return view('orders.dashboard', [
            'branchId' => $branchId,
            'isStaff' => $isStaff,
            // Not on a device that can't open a till (a branch with counters,
            // on a device that isn't one) — staff would be stuck behind it.
            'forceShiftStart' => $isStaff && ! $shifts->activeForBranch($branchId) && app(CounterService::class)->canTakeSalesHere($branchId),
            'ordersUrl' => $ordersUrl,
            // Staff holds this permission too (see permissions.md) — the
            // resulting refund, if any, is what stays gated to a pending
            // request for them, not the transfer itself.
            'canTransfer' => $branchId && $user->can('orders.transfer_branch'),
            'transferBranches' => $branchId ? $transfers->otherAcceptingBranches($branchId) : collect(),
            // Manager-and-above only (see permissions.md) — setting or
            // correcting a delivery fee changes what the rider actually
            // collects, same tier as void/refund/discount.
            'canAdjustFee' => $branchId && $user->can('orders.adjust_delivery_fee') && app(ModuleService::class)->enabled(ModuleService::DELIVERY),
        ]);
    }

    /**
     * JSON refetch endpoint. Broadcasts (OrderPlaced/OrderStatusChanged) are
     * cosmetic per realtime.md — this is what the dashboard actually
     * reconciles against, on every broadcast and on reconnect.
     */
    public function data(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Order::class);

        // A rider being assigned doesn't pull an order off the staff board
        // by itself — staff still needs to see it sitting "ready" in case
        // the assigned rider never shows up to collect it. It only
        // disappears once the rider actually marks it picked up
        // ('ready' -> 'dispatched'), at which point it's theirs to carry
        // through to delivered/failed. Pickup orders never get a rider_id
        // at all (orders.md: "pickup skips the rider entirely"), so
        // whereNull('rider_id') alone keeps every pickup order visible
        // without needing a fulfilment_type check.
        $orders = Order::with(['items.options', 'customer', 'rider', 'events', 'payments', 'tableTab.table'])
            ->whereIn('status', self::VISIBLE_STATUSES)
            ->where(fn ($query) => $query->whereNull('rider_id')->orWhere('status', 'ready'))
            // Handed over is done (owner, 2026-11-28): a pickup, dine-in or
            // counter order at 'dispatched' has been collected or served.
            ->where(fn ($query) => $query->where('status', '!=', 'dispatched')->orWhere('fulfilment_type', 'delivery'))
            // Till orders other than delivery stay off this tab for a
            // pharmacy or shop, and for a restaurant that chose it.
            ->when(app(SettingsService::class)->keepsTillOrdersOffBoard(), fn ($query) => $query->where(fn ($q) => $q->where('channel', '!=', 'pos')->orWhere('fulfilment_type', 'delivery')))
            ->orderBy('placed_at')
            ->get();

        // Step 8b: receipts and tickets the print agent couldn't print, so
        // staff can reprint them.
        $branchId = app(BranchContext::class)->id();
        $failures = $branchId ? app(PrintJobService::class)->recentFailures($branchId)->map(fn (PrintJob $job) => [
            'id' => $job->id,
            'order_id' => $job->order_id,
            'reference' => $job->order?->reference,
            'kind' => $job->kind,
            'printer' => $job->printer?->name,
            'error' => $job->error,
        ])->values() : [];

        return OrderResource::collection($orders)->additional(['print_failures' => $failures]);
    }
}
