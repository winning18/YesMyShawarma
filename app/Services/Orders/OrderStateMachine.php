<?php

namespace App\Services\Orders;

use App\Events\OrderStatusChanged;
use App\Exceptions\InvalidOrderTransitionException;
use App\Models\Order;
use App\Models\Scopes\BranchScope;
use App\Services\Delivery\DeliveryFeeCalculator;
use App\Services\Notifications\CustomerOrderNotifier;
use App\Services\Notifications\NewOrderPushNotifier;
use App\Services\Stock\ProductStockService;
use App\Services\Stock\RecipeStockService;
use App\Services\Tax\TaxService;
use App\Support\SafeBroadcast;
use Illuminate\Support\Facades\DB;

class OrderStateMachine
{
    public function __construct(
        private readonly DeliveryFeeCalculator $feeCalculator,
        private readonly RiderAssignmentService $riderAssignment,
        private readonly CustomerOrderNotifier $notifier,
        private readonly NewOrderPushNotifier $pushNotifier,
        private readonly RecipeStockService $recipeStock,
    ) {}

    /**
     * Valid transitions, per .claude/rules/orders.md. "Cancelled" is only ever
     * reachable through accepted/preparing/ready, all of which sit downstream
     * of "paid" — so any cancellation through this graph is structurally a
     * cancellation "after paid", and the reason requirement below applies
     * unconditionally rather than needing to check payment history.
     *
     * rejected/cancelled -> refunded are not in the orders.md diagram itself
     * (drawn only from "failed"), but both states are only reachable after
     * "paid" — money was captured — so the same "triggers a refund decision"
     * language applies. Flagging this inference explicitly since it extends
     * what's drawn rather than just implementing it.
     *
     * @var array<string, list<string>>
     */
    private const TRANSITIONS = [
        'pending_payment' => ['paid', 'abandoned'],
        'paid' => ['accepted', 'rejected'],
        'accepted' => ['preparing', 'cancelled'],
        'preparing' => ['ready', 'cancelled'],
        'ready' => ['dispatched', 'cancelled'],
        'dispatched' => ['delivered', 'failed'],
        'rejected' => ['refunded'],
        'cancelled' => ['refunded'],
        'failed' => ['refunded'],
    ];

    /**
     * The denormalised timestamp column stamped on `orders` for a given
     * status, where one exists. Statuses not listed here have no dedicated
     * column — order_events remains the source of truth for their timing.
     *
     * @var array<string, string>
     */
    private const TIMESTAMP_COLUMNS = [
        'accepted' => 'accepted_at',
        'ready' => 'ready_at',
        'dispatched' => 'dispatched_at',
        'delivered' => 'delivered_at',
        'cancelled' => 'cancelled_at',
    ];

    public function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function transition(
        Order $order,
        string $to,
        string $actorType,
        ?int $actorId = null,
        array $meta = [],
        ?string $cancellationReason = null,
        ?int $shiftId = null,
    ): Order {
        if ($actorType !== 'system' && $actorId === null) {
            throw InvalidOrderTransitionException::missingActor();
        }

        return DB::transaction(function () use ($order, $to, $actorType, $actorId, $meta, $cancellationReason, $shiftId) {
            // Lock the row for the duration of the transaction and sync onto
            // the authoritative current status before deciding anything — a
            // concurrent transition (e.g. a duplicate webhook delivery
            // processed by another worker, or a double-clicked action) may
            // have already changed it since $order was loaded.
            //
            // withoutGlobalScope(BranchScope::class) here for the same
            // reason as RefundService::complete()'s own lock re-fetch: this
            // is the specific row the caller already resolved and was
            // already authorized against (OrderPolicy checks the order's
            // own branch_id, never the ambient session one) — re-scoping to
            // whatever branch happens to be current in session would 404 a
            // legitimate actor whose session branch differs from this
            // order's, which is routine now that riders (and potentially
            // managers) can hold a role at more than one branch.
            $locked = Order::withoutGlobalScope(BranchScope::class)
                ->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $order->setRawAttributes($locked->getAttributes(), true);

            $from = $order->status;

            // Already where the caller wants it — a double-tapped button,
            // or two staff pressing the same action at once. The second
            // request has nothing to do: return the order unchanged (no
            // write, so no order_events row) instead of a 500.
            if ($from === $to) {
                return $order;
            }

            if (! $this->canTransition($from, $to)) {
                throw InvalidOrderTransitionException::forTransition($from, $to);
            }

            if ($to === 'cancelled' && ! $cancellationReason) {
                throw InvalidOrderTransitionException::missingCancellationReason();
            }

            $order->status = $to;

            if ($column = self::TIMESTAMP_COLUMNS[$to] ?? null) {
                $order->{$column} = now();
            }

            if ($to === 'cancelled') {
                $order->cancellation_reason = $cancellationReason;
            }

            // OrderCreationService already priced delivery_fee at placement
            // when location was captured at checkout. This recomputes the
            // same figure from the same snapshot lat/lng, which is harmless
            // (deterministic distance × rate) — a no-op in practice, just a
            // belt-and-braces recheck at the moment delivery completes. An
            // order whose customer never shared a location has no lat/lng
            // here at all, so this block never applies to it — that fee was
            // instead calculated once at arrival, from the rider's own
            // position (see OrderArrivalService and orders.md's "Delivery
            // fee at arrival" section), or set manually via
            // DeliveryFeeAdjustmentService; neither is rewritten here.
            if ($to === 'delivered' && $order->fulfilment_type === 'delivery') {
                $lat = $order->delivery_address_snapshot['lat'] ?? null;
                $lng = $order->delivery_address_snapshot['lng'] ?? null;

                if ($lat !== null && $lng !== null) {
                    $order->delivery_fee = $this->feeCalculator->calculate($order->branch, (float) $lat, (float) $lng);
                    // The total again, with any tax on the new fee (step 9).
                    app(TaxService::class)->retotal($order);

                    // Keeps the cash/momo payment row's amount in sync with
                    // whatever total this recompute lands on — a no-op in
                    // practice today since the figure never actually
                    // changes (see comment above), but this is the one
                    // place that sync would matter if it ever did.
                    $order->payments()->whereIn('provider', Order::MANUALLY_SETTLED_PAYMENT_METHODS)->update(['amount' => $order->total]);
                }
            }

            // payments.md: cash collected at the door is reconciled the
            // moment the rider confirms they've got it, at the same instant
            // the order transitions to 'delivered' — a pickup+cash order is
            // already 'paid' from OrderCreationService, so this only ever
            // does something for delivery+cash. Deliberately momo-exclusive:
            // momo is reconciled by transaction ID (PaymentConfirmationService
            // ::confirmMomo()), not by delivery — flipping it here too would
            // mark a momo order "paid" with no transaction ID ever entered.
            // ... and a freebie's delivery fee the rider collected (2026-11-20).
            if ($to === 'delivered' && ($order->payment_method === 'cash'
                || ($order->payment_method === Order::COMPLIMENTARY && $order->delivery_fee_paid_by === 'rider_cash'))) {
                $order->payment_status = 'paid';
                // The cash row too, or the order page keeps showing "pending".
                $order->payments()->where('provider', $order->payment_method)
                    ->where('status', 'pending')
                    ->update(['status' => 'paid', 'verified_at' => now()]);
            }

            $order->save();

            // Recipe-driven stock deduction happens here, not at 'paid' —
            // staff accepting is the point the kitchen actually commits to
            // making it (payments.md's "Bolt Food orders" section and
            // orders.md cover the broader picture). $actorId is always a
            // real user in practice for this transition (OrderActionController
            // ::accept(), the only caller that ever reaches 'accepted') —
            // the null check is just satisfying the type system's own
            // nullability, not a case expected to actually happen; if it
            // somehow did, skipping deduction is the safe failure mode,
            // not crashing the accept action over a stock concern.
            if ($to === 'accepted' && $actorId !== null) {
                $this->recipeStock->deductForOrder($order, $actorId, $shiftId);
                // A pharmacy's or shop's products (R4); nothing for a restaurant.
                app(ProductStockService::class)->deductForOrder($order, $actorId, $shiftId);
            }

            // A web order's money goes in the till that accepts it (owner,
            // 2026-11-15) — a POS order already has its own.
            if ($to === 'accepted' && $shiftId !== null && $order->shift_id === null) {
                $order->forceFill(['shift_id' => $shiftId])->save();
            }

            // Only reversed when cancelled while still 'accepted' — once
            // 'preparing' has started the food was likely actually made,
            // so a later cancellation leaves stock deducted on purpose
            // rather than incorrectly restoring ingredients that were
            // really used and wasted. 'rejected' never needs this at all:
            // it's only reachable directly from 'paid' (TRANSITIONS
            // above), so a rejected order was never accepted and never
            // had stock deducted in the first place.
            if ($to === 'cancelled' && $from === 'accepted' && $actorId !== null) {
                $this->recipeStock->restoreForOrder($order, $actorId);
            }

            // A pharmacy's or shop's goods aren't used up by packing them (R4):
            // cancelled any time before they're handed over, they go back.
            if ($to === 'cancelled' && in_array($from, ['accepted', 'preparing', 'ready'], true) && $actorId !== null) {
                app(ProductStockService::class)->restoreForOrder($order, $actorId);
            }

            $order->events()->create([
                'from_status' => $from,
                'to_status' => $to,
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'shift_id' => $shiftId,
                'meta' => $meta,
            ]);

            // SafeBroadcast::afterCommit, not a bare DB::afterCommit — see
            // its own docblock. Deferred to the outermost transaction's
            // commit either way: callers such as ProcessPaystackWebhook
            // wrap this in their own transaction, and this must never risk
            // running before that outer transaction has actually committed.
            $orderId = $order->id;
            $branchId = $order->branch_id;
            $trackToken = $order->track_token;
            SafeBroadcast::afterCommit(fn () => OrderStatusChanged::dispatch($orderId, $branchId, $to, $trackToken));

            // A Paystack order's own push — it was still 'pending_payment'
            // (and so deliberately skipped) at OrderCreationService's own
            // push call, and only actually needs staff's attention once the
            // webhook lands here and confirms it.
            if ($to === 'paid') {
                SafeBroadcast::afterCommit(fn () => $this->pushNotifier->notify($order));
            }

            // Pickup orders reach "ready" too, but never need a rider
            // (orders.md: "Pickup orders skip the rider entirely"). Nobody
            // eligible is a normal outcome here, not an error — the order
            // just stays "ready" with rider_id null, for manual assignment.
            if ($to === 'ready' && $order->fulfilment_type === 'delivery') {
                $this->riderAssignment->autoAssign($order);
            }

            // Deferred to commit, same reasoning as the broadcast above.
            // $from === 'pending_payment' on the paid case specifically:
            // that's the Paystack path (webhook-confirmed) — the
            // manually-settled path (cash/momo) never transitions INTO
            // 'paid' at all, it's created there directly (see
            // OrderCreationService), so the two "placed" notification paths
            // never overlap. 'ready' only notifies for pickup (delivery's
            // 'ready' isn't customer-meaningful yet — the rider doesn't
            // have it), 'dispatched' only for delivery (for pickup it means
            // "already collected" per orders.md, not "on its way").
            // No SMS on 'accepted' (owner, 2026-10-24: delivery gets 3 SMS,
            // pickup 2 — the tracking link in "placed" covers the wait), and
            // a Bolt Food order gets "placed" only: Bolt keeps its own
            // customer updated through pickup.
            DB::afterCommit(function () use ($order, $to, $from) {
                match (true) {
                    $to === 'paid' && $from === 'pending_payment' => $this->notifier->placed($order),
                    // A pharmacy's or shop's counter sale is handed over as it's paid: no "ready" text.
                    $to === 'ready' && $order->fulfilment_type === 'pickup' && $order->payment_method !== 'bolt_food' && ! app(KitchenFlowService::class)->isCounterSale($order) => $this->notifier->readyForPickup($order),
                    $to === 'dispatched' && $order->fulfilment_type === 'delivery' => $this->notifier->dispatched($order),
                    $to === 'delivered' => $this->notifier->delivered($order),
                    default => null,
                };
            });

            // A branch without a kitchen screen skips steps nobody works (2026-11-20).
            app(KitchenFlowService::class)->afterTransition($order, $to, $this);

            return $order->refresh();
        });
    }
}
