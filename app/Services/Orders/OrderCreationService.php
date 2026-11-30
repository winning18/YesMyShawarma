<?php

namespace App\Services\Orders;

use App\Events\OrderPlaced;
use App\Exceptions\OrderPlacementException;
use App\Models\Branch;
use App\Models\CreditAccount;
use App\Models\DeliveryArea;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Payer;
use App\Models\Payment;
use App\Models\User;
use App\Services\Credit\CreditService;
use App\Services\Customers\CustomerService;
use App\Services\Delivery\DeliveryFeeCalculator;
use App\Services\Freebies\FreebieService;
use App\Services\Insurance\ClaimService;
use App\Services\Insurance\PayerPricingService;
use App\Services\Menu\MenuPricingService;
use App\Services\Modules\ModuleService;
use App\Services\Notifications\CustomerOrderNotifier;
use App\Services\Notifications\NewOrderPushNotifier;
use App\Services\Orders\Data\PlaceOrderData;
use App\Services\Promotions\PromotionService;
use App\Services\Settings\SettingsService;
use App\Services\Shifts\CounterService;
use App\Services\Shifts\ShiftService;
use App\Services\Stock\SerialService;
use App\Services\Tax\TaxService;
use App\Support\SafeBroadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderCreationService
{
    /**
     * Ambiguous characters (0/O, 1/I/L) excluded — same reasoning as
     * UserManagementService's temporary-password alphabet: this gets read
     * off a screen or a printed receipt and typed back in by hand (order
     * lookup, tracking).
     */
    private const REFERENCE_CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly CustomerService $customers,
        private readonly MenuPricingService $pricing,
        private readonly DeliveryFeeCalculator $feeCalculator,
        private readonly PromotionService $promotions,
        private readonly SettingsService $settings,
        private readonly CustomerOrderNotifier $notifier,
        private readonly NewOrderPushNotifier $pushNotifier,
        private readonly FreebieService $freebies,
        private readonly ModuleService $modules,
        private readonly TaxService $tax,
    ) {}

    /**
     * The single order-creation entry point — guest web checkout and
     * staff-entered POS orders both call this, same as Web/Api controllers
     * alike (see CLAUDE.md's API-first rule). $data->channel and
     * $data->actorType/actorId are how a POS caller distinguishes itself;
     * everything else behaves identically regardless of caller.
     *
     * Deliberately NOT handled here, each for its own reason:
     * - recomputing the delivery_fee later: resolveDelivery() below prices
     *   it immediately only when location was captured at checkout; when
     *   it wasn't, delivery_fee stays 0 until OrderArrivalService
     *   calculates it from the rider's own position the moment they mark
     *   "Arrived" (see orders.md's "Delivery fee at arrival" section) —
     *   not guessed at placement and corrected later. Paystack is allowed
     *   for delivery in both cases: when location was captured,
     *   $order->total already includes the real fee by the time
     *   PaystackPaymentService charges it; when it wasn't, Paystack only
     *   ever charges the subtotal known at that point, and whatever fee
     *   arrival calculates is collected separately in cash by the rider —
     *   there's no route to charge a Paystack transaction again after the
     *   fact.
     * - cross-branch routing by geocoordinate (schema.md's delivery_zones
     *   section): $data->branchId is assumed already resolved by the
     *   caller. delivery_areas is just a named-area label for the rider now,
     *   not a routing or pricing mechanism.
     * - branch_working_hours: outside opening hours does NOT block
     *   placement — see WorkingHoursService::isOpenAt(). A closed branch
     *   still takes the order (it lands in 'paid', same as any other order,
     *   the existing "awaiting staff" state), it just isn't escalated
     *   (EscalateUnacknowledgedOrders) while closed, and the caller is
     *   expected to have already told the customer it'll be handled at the
     *   next opening — see CheckoutController::show()/confirmation(). Only
     *   is_active / is_accepting_orders (the manual kill switch) actually
     *   blocks placement here.
     * - unavailable_until auto-restore: checked live off is_available as
     *   currently stored, not recomputed from unavailable_until here — the
     *   restore job itself is a separate scheduled-job deliverable.
     * - saving the address to the customer's address book: this only
     *   snapshots it onto the order; persisting to customer_addresses is a
     *   distinct, opt-in action the caller would trigger separately.
     * - a Paystack `payments` row: created during Paystack transaction
     *   initialisation (app/Services/Payments/**), not here — only
     *   `payment_method === 'paystack'` (web checkout) ever goes through
     *   that flow. Manually-settled methods (Order::MANUALLY_SETTLED_
     *   PAYMENT_METHODS — cash, and momo's in-house POS payments) get
     *   their `payments` row here instead, since there's no separate
     *   init step for either.
     */
    public function create(PlaceOrderData $data): Order
    {
        if (empty($data->items)) {
            throw OrderPlacementException::emptyCart();
        }

        // A pharmacy's prescription-only medicine is never sold online (R5).
        if ($data->channel !== 'pos') {
            foreach (MenuItem::whereIn('id', array_map(fn ($i) => $i->menuItemId, $data->items))->get() as $product) {
                if ($product->needsPrescription()) {
                    throw OrderPlacementException::prescriptionNeeded($product->name);
                }
            }
        }

        // Options belonging to a switched-off module (ModuleService).
        if ($data->paymentMethod === Order::BOLT_FOOD && ! $this->modules->enabled(ModuleService::BOLT_FOOD)) {
            throw OrderPlacementException::moduleOff(__('Bolt Food'));
        }
        if ($data->paymentMethod === Order::COMPLIMENTARY && ! $this->modules->enabled(ModuleService::FREEBIES)) {
            throw OrderPlacementException::moduleOff(__('Freebies'));
        }
        if ($data->source === Order::SOURCE_WHATSAPP && ! $this->modules->enabled(ModuleService::WHATSAPP_REWARD)) {
            throw OrderPlacementException::moduleOff(__('The WhatsApp group reward'));
        }
        if ($data->fulfilmentType === 'delivery' && ! $this->modules->enabled(ModuleService::DELIVERY)) {
            throw OrderPlacementException::moduleOff(__('Delivery'));
        }

        // Freebies and WhatsApp group orders are POS-only (owner,
        // 2026-11-14), and may be delivered (owner, 2026-11-20); a freebie
        // must say who it's for and why.
        if ($data->paymentMethod === Order::COMPLIMENTARY || $data->source === Order::SOURCE_WHATSAPP) {
            if ($data->channel !== 'pos') {
                throw OrderPlacementException::pickupOnly();
            }
        }
        if ($data->paymentMethod === Order::COMPLIMENTARY && ($data->complimentary === null || $data->actorId === null)) {
            throw OrderPlacementException::freebieDetailsRequired();
        }

        $branch = Branch::findOrFail($data->branchId);

        if (! $branch->is_active || ! $branch->is_accepting_orders) {
            throw OrderPlacementException::branchNotAccepting();
        }

        // A branch with counters takes POS sales only on a counter, and
        // each sale goes in that counter's till (Express POS step 7a).
        if ($data->channel === 'pos' && ! app(CounterService::class)->canTakeSalesHere($branch->id)) {
            throw OrderPlacementException::notACounter();
        }

        // provider_reference is unique across payments — catch a reused or
        // mistyped MoMo ID here (same as PaymentConfirmationService does
        // for IDs entered later) instead of a constraint violation 500.
        if ($data->paymentMethod === 'momo' && filled($data->paymentReference)
            && Payment::where('provider_reference', $data->paymentReference)->exists()) {
            throw OrderPlacementException::duplicateMomoReference($data->paymentReference);
        }

        $order = DB::transaction(function () use ($data, $branch) {
            $customer = $this->customers->findOrCreateByPhone($data->customerPhone, $data->customerName);

            // A suspended customer can't order online by phone either, or
            // guest checkout would get round the suspension (owner,
            // 2026-11-10). The branch can still take their order at the POS.
            if ($data->channel === 'web' && $customer->suspended_at !== null) {
                throw OrderPlacementException::customerSuspended();
            }

            [$itemRows, $subtotal] = $this->pricing->priceItems($branch, $data->items, $data->channel === 'web');

            // A pharmacy sale billed to NHIS or an insurer (R6): the scheme's
            // prices, and its share owed as a claim. No promotion with it.
            $payer = null;
            $schemeOwes = 0;
            if ($data->payer) {
                $payer = Payer::where('is_active', true)->find($data->payer->payerId) ?? throw OrderPlacementException::payerUnavailable();
                [$itemRows, $subtotal, $schemeOwes] = app(PayerPricingService::class)->apply($itemRows, $payer);
            }

            // An automatic promotion (e.g. "every Wednesday") always wins
            // the order's single promotion_id slot over a customer-entered
            // code — the checkout/POS UI already hides the code field on a
            // day one applies, so $data->promoCode is never expected to be
            // set at the same time, but re-checking automatic first here
            // means a stale/forced code can never bypass it either.
            //
            // Re-validated here even though checkout's "Apply" button
            // already checked it live — that check only ever priced the
            // cart's subtotal at that moment, never trust it as the final
            // word. See PromotionService::validate().
            $promotion = $payer ? null : $this->promotions->findActiveAutomatic($branch, $data->paymentMethod);
            $discountTotal = 0;
            $redemptionValue = 0;

            if ($promotion && $promotion->type === 'buy_x_get_y_free') {
                // Never reduces subtotal — it grants a separate, zero-priced
                // order_items row instead (appendFreeLines() below), so
                // there's nothing left to discount here. $subtotal/$total
                // already exclude the free unit's value entirely, since
                // priceItems() above only ever priced what the customer
                // actually submitted — the free row is pure addition.
                $priceByMenuItem = collect($itemRows)->groupBy('menu_item_id')
                    ->map(fn ($rows) => $rows->first()['unit_price_snapshot']);

                $itemRows = $this->promotions->appendFreeLines($promotion, $itemRows);

                // Still worth tracking in full for reporting — see
                // PromotionRedemption's own docblock: "how much did we give
                // away" never depends on how the order's own subtotal/
                // discount_total columns happen to be structured.
                //
                // The free item needn't be in the cart: "buy any 2 shawarma,
                // get a Chicken Shawarma free" bought as beef had no price to
                // look up and crashed checkout and the POS (Sentry
                // PHP-LARAVEL-12, 2026-11-25). Then it's valued at the free
                // item's own base price; when it is in the cart, at that
                // line's price as before, so existing figures don't change.
                $freeRows = collect($itemRows)->where('is_free', true);
                $basePrices = MenuItem::whereIn('id', $freeRows->pluck('menu_item_id')->diff($priceByMenuItem->keys()))
                    ->pluck('base_price', 'id');
                $redemptionValue = $freeRows->sum(fn ($row) => $row['quantity']
                    * (int) ($priceByMenuItem[$row['menu_item_id']] ?? $basePrices[$row['menu_item_id']] ?? 0));
            } elseif ($promotion) {
                $discountTotal = $this->promotions->calculateDiscount($promotion, $subtotal);
                $redemptionValue = $discountTotal;
            } elseif ($data->promoCode !== null && ! $payer) {
                $promotion = $this->promotions->validate($data->promoCode, $branch, $customer, $subtotal);
                $discountTotal = $this->promotions->calculateDiscount($promotion, $subtotal);
                $redemptionValue = $discountTotal;
            }

            // WhatsApp group orders (owner, 2026-11-14): GH₵10 off the food
            // — never drinks, never more than the food total, pickup only.
            // On a promotion day the order gets the promotion instead when
            // it actually earns something from it; otherwise it still gets
            // the reward. Kept in discount_total, so every report's
            // "sales = subtotal − discount" already reflects it.
            if ($data->source === Order::SOURCE_WHATSAPP) {
                $earnedPromotion = $discountTotal > 0 || collect($itemRows)->contains(fn ($row) => $row['is_free'] ?? false);

                if (! $earnedPromotion) {
                    $promotion = null;
                    $redemptionValue = 0;
                    $discountTotal = min(
                        (int) $this->settings->get(SettingsService::WHATSAPP_REWARD_AMOUNT, '1000'),
                        $this->promotions->foodSubtotal($itemRows),
                    );
                }
            }

            // A freebie: the customer pays nothing. subtotal keeps the menu
            // value (what was given away); discount_total takes all of it.
            if ($data->paymentMethod === Order::COMPLIMENTARY) {
                $discountTotal = $subtotal;
            }

            [$deliveryFee, $addressSnapshot] = $data->fulfilmentType === 'delivery'
                ? $this->resolveDelivery($branch, $data, $subtotal)
                : [0, null];

            // Tax (step 9): on the food after discounts, never the
            // delivery fee. Only tax added on top changes the total; tax
            // inside the prices is already in it.
            $tax = $this->tax->quote($subtotal - $discountTotal, $data->paymentMethod);
            $total = $subtotal - $discountTotal + $deliveryFee + $tax['added'];
            $claimTotal = min($total, $schemeOwes);

            // On account (R10): the customer's open account, within its limit unless a manager approved.
            $creditAccount = null;
            if ($data->paymentMethod === Order::ON_ACCOUNT) {
                if (! app(CreditService::class)->enabled()) {
                    throw OrderPlacementException::moduleOff(__('Customer credit'));
                }
                $creditAccount = CreditAccount::find($data->creditAccountId) ?? throw new OrderPlacementException(__('Choose the customer\'s account.'));
                app(CreditService::class)->assertCanCharge($creditAccount, $total - $claimTotal, $data->creditApprovedBy);
            }

            $manuallySettled = in_array($data->paymentMethod, Order::MANUALLY_SETTLED_PAYMENT_METHODS, true);
            $initialStatus = $manuallySettled ? 'paid' : 'pending_payment';

            // payment_status timing differs by method (payments.md):
            // - cash collected in person (pickup) is reconciled the moment
            //   staff takes it — the same instant the order is placed.
            // - cash collected at the door (delivery) can't be reconciled
            //   until the rider actually gets there — stays 'pending' until
            //   OrderStateMachine's delivered transition confirms it.
            // - momo is reconciled by transaction ID, not by when/how it's
            //   collected — 'paid' immediately if staff entered one now,
            //   'pending' if they skipped it (busy-hour flow; entered later
            //   via PaymentConfirmationService::confirmMomo()).
            // - bolt_food is already settled, by Bolt, before this order
            //   ever reaches us — always 'paid' immediately, same as cash
            //   on pickup, regardless of fulfilment_type (always pickup
            //   anyway — see PosController's own validation).
            $initialPaymentStatus = match (true) {
                // A table round is paid when the table's bill is settled (TableTabService).
                $data->tableTabId !== null => 'pending',
                $data->paymentMethod === 'cash' && in_array($data->fulfilmentType, ['pickup', 'dine_in', 'counter'], true) => 'paid',
                // MoMo: paid with its transaction ID, or at once when the owner doesn't check IDs (2026-11-20).
                $data->paymentMethod === 'momo' && ($data->paymentReference !== null || ! $this->settings->checksMomoTransactionId()) => 'paid',
                $data->paymentMethod === 'bolt_food' => 'paid',
                // On account (R10): settled by the account, paid later.
                $data->paymentMethod === Order::ON_ACCOUNT => 'paid',
                // A delivered freebie whose fee the rider collects is settled at the door, like cash.
                $data->paymentMethod === Order::COMPLIMENTARY && $data->fulfilmentType === 'delivery' && ($data->deliveryFeePaidBy ?? 'rider_cash') === 'rider_cash' => 'pending',
                $data->paymentMethod === Order::COMPLIMENTARY => 'paid',
                default => 'pending',
            };

            $order = new Order([
                'reference' => $this->generateReference($data->channel, $data->paymentMethod, $data->source),
                'track_token' => Str::random(32),
                'customer_id' => $customer->id,
                'branch_id' => $branch->id,
                'fulfilment_type' => $data->fulfilmentType,
                'subtotal' => $subtotal,
                'discount_total' => $discountTotal,
                'delivery_fee' => $deliveryFee,
                'tax_total' => $tax['tax_total'],
                'claim_total' => $claimTotal,
                'promotion_id' => $promotion?->id,
                'total' => $total,
                'payment_method' => $data->paymentMethod,
                'delivery_fee_paid_by' => match (true) {
                    $data->fulfilmentType !== 'delivery' => null,
                    $data->paymentMethod === 'momo' => $data->deliveryFeePaidBy ?? 'momo',
                    // A freebie's food is free, its delivery fee isn't (owner, 2026-11-20).
                    $data->paymentMethod === Order::COMPLIMENTARY => $data->deliveryFeePaidBy ?? 'rider_cash',
                    default => null,
                },
                'payment_status' => $initialPaymentStatus,
                'channel' => $data->channel,
                'source' => $data->source,
                'delivery_address_snapshot' => $addressSnapshot,
                'instructions' => $data->instructions,
                'scheduled_for' => $data->scheduledFor,
            ]);
            $order->status = $initialStatus;
            $order->placed_at = now();
            // The till that took the money: the POS's own (the counter's,
            // or the branch's shared shift). A web order gets the till
            // that accepts it (OrderStateMachine).
            $order->shift_id = $data->channel === 'pos' ? app(ShiftService::class)->activeForBranch($branch->id)?->id : null;
            $order->table_tab_id = $data->tableTabId;
            $order->save();

            $this->tax->record($order, $tax);

            if ($promotion) {
                $this->promotions->redeem($promotion, $order, $customer, $redemptionValue);
            }

            $created = [];
            foreach ($itemRows as $row) {
                $orderItem = $order->items()->create([
                    'menu_item_id' => $row['menu_item_id'],
                    'name_snapshot' => $row['name_snapshot'],
                    'unit_price_snapshot' => $row['unit_price_snapshot'],
                    'quantity' => $row['quantity'],
                    'line_total' => $row['line_total'],
                    'is_free' => $row['is_free'] ?? false,
                    'notes' => $row['notes'],
                    // A pharmacy's or shop's pack and price change (R3); defaults on a restaurant's line.
                    'product_pack_id' => $row['product_pack_id'] ?? null,
                    'units' => $row['units'] ?? 1,
                    'list_price_snapshot' => $row['list_price_snapshot'] ?? null,
                    'price_changed_by' => $row['price_changed_by'] ?? null,
                    'cost_snapshot' => $row['cost_snapshot'] ?? null,
                    'weight_grams' => $row['weight_grams'] ?? null,
                ]);
                $created[] = [$orderItem, $row];
                // Phones and electronics (R9): each unit sold, with its warranty.
                if (! empty($row['serials'])) {
                    app(SerialService::class)->sell($orderItem, $branch->id, $row['serials']);
                }

                foreach ($row['options'] as $option) {
                    $orderItem->options()->create([
                        'option_id' => $option['option_id'],
                        'name_snapshot' => $option['name_snapshot'],
                        'price_delta_snapshot' => $option['price_delta_snapshot'],
                        'quantity' => $option['quantity'],
                    ]);
                }
            }

            if ($payer) {
                app(ClaimService::class)->createFor($order, $payer, $data->payer, $created, $data->actorId);
            }
            if ($creditAccount) {
                app(CreditService::class)->charge($order, $creditAccount, $total - $claimTotal, (int) $data->actorId, $data->creditApprovedBy);
            }

            if ($manuallySettled) {
                $order->payments()->create([
                    'provider' => $data->paymentMethod,
                    'provider_reference' => $data->paymentMethod === 'momo' ? $data->paymentReference : null,
                    // The customer's part; a scheme's share is a claim (R6).
                    'amount' => $total - $claimTotal,
                    'currency' => 'GHS',
                    'status' => $initialPaymentStatus,
                    'verified_at' => $initialPaymentStatus === 'paid' ? now() : null,
                ]);
            }

            $order->events()->create([
                'from_status' => null,
                'to_status' => $initialStatus,
                'actor_type' => $data->actorType ?? 'customer',
                'actor_id' => $data->actorId ?? $customer->id,
                'meta' => array_filter(['action' => 'placed', 'table_tab_id' => $data->tableTabId]),
            ]);

            if ($data->paymentMethod === Order::COMPLIMENTARY) {
                $this->freebies->record($order, $data->complimentary, User::findOrFail($data->actorId), $data->actorType ?? 'staff');
            }

            // SafeBroadcast::afterCommit, not a bare DB::afterCommit — see
            // its own docblock for why a broadcast failure must never
            // surface as a failure of order placement itself.
            $orderId = $order->id;
            $branchId = $order->branch_id;
            SafeBroadcast::afterCommit(fn () => OrderPlaced::dispatch($orderId, $branchId));

            // Web Push equivalent of the in-page audible alarm
            // (realtime.md) — only when actually 'paid', same condition
            // orderAlertWidget() itself filters on. A still-pending-payment
            // Paystack order has nothing for staff to accept yet; it earns
            // its own push once the webhook confirms it, from
            // OrderStateMachine::transition() instead. Reuses
            // SafeBroadcast::afterCommit — a push is exactly as cosmetic
            // and best-effort as a broadcast, same "never break order
            // placement over this" reasoning.
            if ($initialStatus === 'paid') {
                SafeBroadcast::afterCommit(fn () => $this->pushNotifier->notify($order));
            }

            // Deferred to commit for the same reason as the broadcast above
            // — never notify the customer about an order that a later step
            // in this same transaction might still roll back. Only the
            // manually-settled path (cash/momo confirmed now): a Paystack
            // order is still 'pending_payment' at this point and gets its
            // "placed" SMS from OrderStateMachine instead, once the webhook
            // actually confirms it.
            if ($manuallySettled) {
                DB::afterCommit(fn () => $this->notifier->placed($order));
            }

            return $order;
        });

        // A branch without a kitchen screen: a POS order is accepted as it's placed (2026-11-20).
        app(KitchenFlowService::class)->afterPlaced($order, app(OrderStateMachine::class), $data->actorType ?? 'staff', $data->actorId);

        return $order->fresh(['items.options', 'events', 'payments']);
    }

    /**
     * @return array{0: int, 1: ?array<string, mixed>}
     */
    private function resolveDelivery(Branch $branch, PlaceOrderData $data, int $subtotal): array
    {
        $address = $data->deliveryAddress;

        if (! $address) {
            throw OrderPlacementException::deliveryAddressRequired();
        }

        if ($subtotal < $this->feeCalculator->minimumOrderTotal()) {
            throw OrderPlacementException::belowMinimumOrderTotal($this->feeCalculator->minimumOrderTotal());
        }

        // A label for the rider only — validated here too (not just in the
        // web form) since this service is meant to be callable from
        // anywhere per CLAUDE.md's API-first rule, and shouldn't trust a
        // caller to have already checked it. areaOther (the customer's own
        // area wasn't in the dropdown) becomes a real row via firstOrCreate
        // — a deliberately light-touch way to grow the shared list rather
        // than rejecting an order over it.
        $area = match (true) {
            $address->areaId !== null => DeliveryArea::where('is_active', true)->find($address->areaId),
            $address->areaOther !== null => DeliveryArea::firstOrCreate(['name' => trim($address->areaOther)]),
            default => null,
        };

        if ($address->areaId !== null && ! $area) {
            throw OrderPlacementException::invalidDeliveryArea();
        }

        // Precise distance-based pricing when location was captured at
        // checkout. When it genuinely couldn't be (denied/unsupported, or
        // the customer explicitly opted out), the fee deliberately stays
        // at 0 here — it's calculated once the rider actually arrives,
        // from their own position rather than guessed at placement time.
        // See OrderArrivalService and orders.md's "Delivery fee at
        // arrival" section.
        $deliveryFee = ($address->lat !== null && $address->lng !== null)
            ? $this->feeCalculator->calculate($branch, $address->lat, $address->lng)
            : 0;

        return [
            $deliveryFee,
            [
                'area_id' => $area?->id,
                'area_name' => $area?->name,
                'ghanapost_code' => $address->ghanapostCode,
                'landmark' => $address->landmark,
                'lat' => $address->lat,
                'lng' => $address->lng,
            ],
        ];
    }

    /**
     * $channel ('web'|'pos') picks which admin-editable prefix applies —
     * see SettingsController. Defaults (YMGS-WEB / YMGS-POS) apply until
     * an owner sets their own, so a fresh install works with no seeding
     * required. The random suffix means a collision is astronomically
     * unlikely at this business's order volume, but orders.reference is
     * still a unique column — regenerating on the rare clash is cheap
     * insurance against a placement failing outright over it.
     */
    private function generateReference(string $channel, string $paymentMethod, ?string $source = null): string
    {
        // Bolt Food orders are always channel 'pos' (payments.md) — this
        // check must come before the plain POS case below, or a Bolt Food
        // order would be indistinguishable from a real in-house sale. Same
        // for freebies and WhatsApp group orders.
        $prefix = match (true) {
            $paymentMethod === 'bolt_food' => $this->settings->prefix(SettingsService::ORDER_REFERENCE_PREFIX_BOLT_FOOD),
            $paymentMethod === Order::COMPLIMENTARY => $this->settings->prefix(SettingsService::ORDER_REFERENCE_PREFIX_FREEBIE),
            $source === Order::SOURCE_WHATSAPP => $this->settings->prefix(SettingsService::ORDER_REFERENCE_PREFIX_WHATSAPP),
            $channel === 'pos' => $this->settings->prefix(SettingsService::ORDER_REFERENCE_PREFIX_POS),
            default => $this->settings->prefix(SettingsService::ORDER_REFERENCE_PREFIX_WEB),
        };

        do {
            $code = collect(range(1, 6))
                ->map(fn () => self::REFERENCE_CODE_ALPHABET[random_int(0, strlen(self::REFERENCE_CODE_ALPHABET) - 1)])
                ->implode('');

            $reference = "{$prefix}-{$code}";
        } while (Order::where('reference', $reference)->exists());

        return $reference;
    }
}
