<?php

namespace App\Http\Controllers;

use App\Exceptions\OrderPlacementException;
use App\Models\Customer;
use App\Models\DeliveryArea;
use App\Models\Order;
use App\Services\Branches\WorkingHoursService;
use App\Services\Cart\CartService;
use App\Services\Customers\CustomerAddressService;
use App\Services\Customers\CustomerBranchSelection;
use App\Services\Customers\CustomerService;
use App\Services\Delivery\DeliveryFeeCalculator;
use App\Services\Modules\ModuleService;
use App\Services\Orders\Data\DeliveryAddressData;
use App\Services\Orders\Data\PlaceOrderData;
use App\Services\Orders\OrderCreationService;
use App\Services\Payments\PaystackClient;
use App\Services\Payments\PaystackPaymentService;
use App\Services\Promotions\PromotionService;
use App\Services\Settings\SettingsService;
use App\Services\Tax\TaxService;
use App\Services\Visitors\VisitorSessionService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    public function show(CartService $cart, WorkingHoursService $workingHours, SettingsService $settings, PromotionService $promotions): View|RedirectResponse
    {
        $summary = $cart->summary();

        if (! $summary['branch'] || empty($summary['lines'])) {
            return redirect()->route('cart.show')->with('status', 'Your cart is empty.');
        }

        // No delivery at all while Delivery and riders is switched off (ModuleService).
        $deliveryAreas = app(ModuleService::class)->enabled(ModuleService::DELIVERY) ? DeliveryArea::where('is_active', true)->orderBy('name')->get() : collect();
        $branchOpen = $workingHours->isOpenNow($summary['branch']);

        // Web checkout never submits payment_method bolt_food (that's
        // POS-only — see store()'s $rules), so no payment method needs
        // passing here for the exclusion to apply correctly.
        $automaticPromotion = $promotions->findActiveAutomatic($summary['branch']);

        app(\App\Services\Marketing\FacebookPixel::class)->track(request(), 'InitiateCheckout', [
            'value' => round($summary['subtotal'] / 100, 2), 'currency' => 'GHS',
            'num_items' => (int) collect($summary['lines'])->sum('quantity'),
        ]);

        return view('checkout.show', [
            ...$summary,
            'automaticPromotion' => $automaticPromotion,
            // buy_x_get_y_free never has a number to show here — the free
            // unit is already its own line in $summary['lines']
            // (CartService::summary()), not a value subtracted off the
            // total. A fixed preview for percentage/fixed, same spirit as
            // the existing live "Apply" check — OrderCreationService::
            // create() is still the authoritative recalculation at actual
            // placement.
            'automaticDiscount' => ($automaticPromotion && $automaticPromotion->type !== 'buy_x_get_y_free')
                ? $promotions->calculateDiscount($automaticPromotion, $summary['subtotal'])
                : 0,
            'deliveryAvailable' => $deliveryAreas->isNotEmpty(),
            'deliveryAreas' => $deliveryAreas,
            'taxConfig' => app(TaxService::class)->clientConfig(),
            'customer' => Auth::guard('customer')->user(),
            // My account's saved addresses (CustomerAddressService) —
            // picking one fills the delivery fields, location included.
            'savedAddresses' => Auth::guard('customer')->user()?->addresses()->with('deliveryArea:id,name')->orderByDesc('is_default')->latest('id')->get()
                ->map(fn ($address) => [
                    'id' => $address->id,
                    'name' => $address->label ?: ($address->areaName() ? $address->areaName().' · '.$address->landmark : $address->landmark),
                    'area' => $address->delivery_area_id ? (string) $address->delivery_area_id : ($address->area_other ? 'other' : ''),
                    'area_other' => $address->area_other ?? '',
                    'ghanapost_code' => $address->ghanapost_code ?? '',
                    'landmark' => $address->landmark,
                    'lat' => $address->lat !== null ? (float) $address->lat : null,
                    'lng' => $address->lng !== null ? (float) $address->lng : null,
                    'is_default' => $address->is_default,
                ])->values() ?? collect(),
            // See payments.md's "Paystack on/off" section — while Paystack
            // isn't live (e.g. the merchant account is still under
            // review), checkout falls back to cash-only rather than
            // offering a payment method that can't actually be charged.
            // Its keys missing (not yet added in Express POS Admin) counts
            // as off too: cash only, never a payment that can't go through.
            'paystackEnabled' => app(ModuleService::class)->enabled(ModuleService::PAYSTACK) && app(PaystackClient::class)->isConfigured(),
            // For the client-side fee estimate shown the instant location
            // is captured — the authoritative fee is still always priced
            // server-side (OrderCreationService, or OrderStateMachine at
            // delivered if location wasn't captured at checkout).
            'ratePerKmPesewas' => app(DeliveryFeeCalculator::class)->ratePerKm(),
            'minimumDeliveryFeePesewas' => app(DeliveryFeeCalculator::class)->minimumFee(),
            // Placing an order while closed is still allowed (see
            // OrderCreationService) — this just lets the page warn the
            // customer up front instead of them finding out only after.
            'branchOpen' => $branchOpen,
            'nextOpeningLabel' => $branchOpen ? null : $workingHours->nextOpening($summary['branch'])?->format('l g:ia'),
        ]);
    }

    public function store(
        Request $request,
        CartService $cart,
        CustomerService $customers,
        OrderCreationService $orders,
        PaystackPaymentService $paystack,
        VisitorSessionService $visitors,
        SettingsService $settings,
        CustomerBranchSelection $selection,
        CustomerAddressService $addresses,
    ): RedirectResponse {
        $summary = $cart->summary();

        if (! $summary['branch'] || empty($summary['lines'])) {
            return redirect()->route('cart.show')->with('status', 'Your cart is empty.');
        }

        $branch = $summary['branch'];
        $deliveryAvailable = app(ModuleService::class)->enabled(ModuleService::DELIVERY) && DeliveryArea::where('is_active', true)->exists();

        $rules = [
            'phone' => [
                'required', 'string',
                function (string $attribute, mixed $value, Closure $fail) use ($customers): void {
                    if (! $customers->isValidGhanaPhone($value)) {
                        $fail('Please enter a valid Ghana phone number.');
                    }
                },
            ],
            'name' => ['required', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:1000'],
        ];

        if ($deliveryAvailable) {
            $rules['fulfilment_type'] = ['required', 'in:pickup,delivery'];
            // "other" is the dropdown's own sentinel for "my area isn't
            // listed" — area_other carries the free-text name in that case,
            // and OrderCreationService turns it into a real DeliveryArea
            // row (so it's in the dropdown for the next customer too).
            $rules['area_id'] = [
                'required_if:fulfilment_type,delivery', 'nullable',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === 'other') {
                        return;
                    }
                    if (! DeliveryArea::where('id', $value)->where('is_active', true)->exists()) {
                        $fail('Please select a valid delivery area.');
                    }
                },
            ];
            $rules['area_other'] = ['required_if:area_id,other', 'nullable', 'string', 'max:100'];
            $rules['ghanapost_code'] = ['nullable', 'string'];
            $rules['landmark'] = ['required_if:fulfilment_type,delivery', 'nullable', 'string'];
            // Not required — the customer is strongly encouraged to share
            // it (see the checkout view), but geolocation can genuinely
            // fail (unsupported device, denied permission). When it's
            // present, OrderCreationService prices the fee immediately;
            // when it's not, the order still goes through with the fee
            // deferred to the "delivered" transition — see
            // OrderStateMachine and CheckoutController::show()'s note to
            // the customer about that.
            $rules['lat'] = ['nullable', 'numeric'];
            $rules['lng'] = ['nullable', 'numeric'];
        }

        // Enforced here, not just hidden in the view — a client-tampered
        // request can't place a paystack order while it's switched off,
        // same "never trust the client" reasoning as everything else this
        // validates. See payments.md's "Paystack on/off" section.
        $paystackEnabled = app(ModuleService::class)->enabled(ModuleService::PAYSTACK) && app(PaystackClient::class)->isConfigured();
        $rules['payment_method'] = ['required', $paystackEnabled ? 'in:cash,paystack' : 'in:cash'];
        $rules['promo_code'] = ['nullable', 'string'];

        $validated = $request->validate($rules);

        $fulfilmentType = $deliveryAvailable ? $validated['fulfilment_type'] : 'pickup';

        $deliveryAddress = $fulfilmentType === 'delivery'
            ? new DeliveryAddressData(
                areaId: isset($validated['area_id']) && $validated['area_id'] !== 'other' ? (int) $validated['area_id'] : null,
                areaOther: $validated['area_id'] === 'other' ? $validated['area_other'] : null,
                ghanapostCode: $validated['ghanapost_code'] ?? null,
                landmark: $validated['landmark'],
                lat: isset($validated['lat']) ? (float) $validated['lat'] : null,
                lng: isset($validated['lng']) ? (float) $validated['lng'] : null,
            )
            : null;

        try {
            $order = $orders->create(new PlaceOrderData(
                customerPhone: $customers->normalizeGhanaPhone($validated['phone']),
                customerName: $validated['name'],
                branchId: $branch->id,
                fulfilmentType: $fulfilmentType,
                paymentMethod: $validated['payment_method'],
                items: $cart->toPlaceOrderItems(),
                deliveryAddress: $deliveryAddress,
                instructions: $validated['instructions'] ?? null,
                promoCode: $validated['promo_code'] ?? null,
            ));
        } catch (OrderPlacementException $e) {
            return back()->withErrors(['cart' => $e->getMessage()]);
        }

        $visitors->markConverted($request, $order);

        if ($deliveryAddress && $request->boolean('save_address') && ($account = Auth::guard('customer')->user())) {
            $addresses->saveFromCheckout($account, $deliveryAddress);
        }

        // Placing an order is a real choice of branch — remembered on this
        // device for next time, even if the menu had defaulted it.
        $selection->set($branch->id);

        $cart->clear();

        if ($validated['payment_method'] === 'paystack') {
            // paystackReturn() decides nothing from the redirect itself —
            // it triggers a fresh server-to-server verify call and only
            // acts on Paystack's own answer. See payments.md's "narrow,
            // deliberate exception" and CheckoutController::paystackReturn().
            $result = $paystack->initializeForOrder($order, route('checkout.paystack-return', $order));

            return redirect()->away($result['authorization_url']);
        }

        return redirect()->route('checkout.confirmation', $order);
    }

    /**
     * Live check for the "Apply" button — never the final word. The
     * authoritative check happens again in OrderCreationService at actual
     * placement, since a client-reported result can't be trusted (the cart
     * could change, the code could expire, between here and submit).
     */
    public function applyPromoCode(Request $request, CartService $cart, CustomerService $customers, PromotionService $promotions): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
            'phone' => ['nullable', 'string'],
        ]);

        $summary = $cart->summary();

        if (! $summary['branch']) {
            return response()->json(['message' => __('Your cart is empty.')], 422);
        }

        // The checkout page already hides this field entirely on a day an
        // automatic promotion is active (show()) — this is the same
        // defence-in-depth as validate()'s own is_automatic guard, for a
        // request that reaches this endpoint directly rather than through
        // that hidden input. Automatic always wins the order's single
        // promotion_id slot, so no code can apply alongside it.
        if ($promotions->findActiveAutomatic($summary['branch'])) {
            return response()->json(['message' => __('A promotion is already applied automatically today.')], 422);
        }

        // Not yet a real Customer row until the order is actually placed
        // (see CustomerService::findOrCreateByPhone) — an unsaved instance
        // has no id, which correctly matches zero redemptions in
        // PromotionService's max_per_customer check.
        $customer = null;
        if (! empty($validated['phone'])) {
            $phone = $customers->normalizeGhanaPhone($validated['phone']);
            $customer = Customer::where('phone', $phone)->first();
        }
        $customer ??= new Customer;

        try {
            $promotion = $promotions->validate($validated['code'], $summary['branch'], $customer, $summary['subtotal']);
        } catch (OrderPlacementException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'discount' => $promotions->calculateDiscount($promotion, $summary['subtotal']),
        ]);
    }

    /**
     * Statuses that mean a Paystack order was genuinely, successfully paid
     * — 'paid' itself, plus everything downstream of it in the state
     * machine (orders.md's TRANSITIONS graph). Deliberately NOT just
     * "!== pending_payment": 'abandoned' isn't paid either, and
     * 'rejected'/'cancelled'/'failed'/'refunded' are all only reachable
     * FROM 'paid' (money was captured, something happened afterward) —
     * lumping either group in with "confirmed" would be a real false
     * positive, exactly what this whole flow exists to prevent.
     *
     * @var list<string>
     */
    private const PAYSTACK_CONFIRMED_STATUSES = ['paid', 'accepted', 'preparing', 'ready', 'dispatched', 'delivered'];

    /**
     * Guards against a Paystack order reaching this page before payment is
     * actually confirmed — a direct URL, a bookmark, or the browser back
     * button could all land here independent of paystackReturn() below.
     * Cash orders are never anything but a confirmed status by the time
     * this page exists for them, so this never affects that path.
     */
    public function confirmation(Order $order, WorkingHoursService $workingHours): View|RedirectResponse
    {
        if ($order->payment_method === 'paystack' && ! in_array($order->status, self::PAYSTACK_CONFIRMED_STATUSES, true)) {
            return redirect()->route('checkout.paystack-return', $order);
        }

        $order->load(['items.options', 'items.menuItem', 'branch', 'customer']);
        $branchWasClosed = ! $workingHours->isOpenAt($order->branch, $order->placed_at);
        app(\App\Services\Marketing\FacebookPixel::class)->trackPurchase(request(), $order);

        return view('checkout.confirmation', [
            'order' => $order,
            'branchWasClosed' => $branchWasClosed,
            'nextOpeningLabel' => $branchWasClosed ? $workingHours->nextOpening($order->branch, $order->placed_at)?->format('l g:ia') : null,
        ]);
    }

    /**
     * Where Paystack's callback_url points for every order this app
     * initialises (see store() above). Decides nothing from the redirect
     * itself — see payments.md's "narrow, deliberate exception" — only
     * from Paystack's own answer to a fresh server-to-server verify call.
     */
    public function paystackReturn(Order $order, PaystackClient $client, PaystackPaymentService $paystack): RedirectResponse
    {
        if (in_array($order->status, self::PAYSTACK_CONFIRMED_STATUSES, true)) {
            // Already resolved paid — most likely the webhook won the race,
            // the common case.
            return redirect()->route('checkout.confirmation', $order);
        }

        if ($order->status === 'pending_payment') {
            $payment = $order->payments()->where('provider', 'paystack')->latest()->first();

            if (! $payment) {
                return redirect()->route('checkout.declined', $order);
            }

            $verification = $client->verifyTransaction($payment->provider_reference);
            $status = $verification['data']['status'] ?? null;

            if ($status === 'success') {
                $paystack->confirmPayment(
                    $payment->provider_reference,
                    (int) ($verification['data']['amount'] ?? 0),
                    $verification,
                );

                return redirect()->route('checkout.confirmation', $order);
            }

            if (in_array($status, ['failed', 'abandoned'], true)) {
                return redirect()->route('checkout.declined', $order);
            }

            // Still processing (rare) — the tracking page already handles
            // an unresolved order honestly, with no claim either way.
            return redirect()->route('tracking.show', $order);
        }

        if ($order->status === 'abandoned') {
            // The 30-minute scheduled job (orders.md) beat the customer
            // back here — payment genuinely never happened in time.
            return redirect()->route('checkout.declined', $order);
        }

        // rejected / cancelled / failed / refunded — every one of these is
        // only reachable FROM 'paid' (orders.md's TRANSITIONS graph), so
        // payment did succeed; this was never a declined-payment situation,
        // something happened to the order afterward. The tracking page
        // already tells that story correctly — the declined page (whose
        // whole message is "you were not charged") would be actively wrong
        // here, and confirmation's cheerful "thank you" would be too.
        return redirect()->route('tracking.show', $order);
    }

    public function declined(Order $order): View
    {
        return view('checkout.declined', ['order' => $order]);
    }
}
