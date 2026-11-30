<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSettingsRequest;
use App\Models\Branch;
use App\Services\Branches\BranchContext;
use App\Services\Delivery\DeliveryFeeCalculator;
use App\Services\Menu\BranchPriceService;
use App\Services\Menu\PackPriceCheck;
use App\Services\Modules\ModuleService;
use App\Services\Orders\CounterReturnService;
use App\Services\Pos\ScaleLabelService;
use App\Services\Settings\BusinessType;
use App\Services\Settings\SettingsService;
use App\Services\Stock\BatchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * settings.manage (owner/manager/general_manager) — business-wide
 * configuration, starting with the order reference prefixes
 * OrderCreationService reads. Deliberately a single page for now rather
 * than per-feature settings sub-pages; split it out if/when this grows
 * enough to need its own navigation.
 */
class SettingsController extends Controller
{
    public function index(SettingsService $settings, DeliveryFeeCalculator $fees): View
    {
        Gate::authorize('settings.manage');

        return view('dashboard.settings.index', [
            'posPrefix' => $settings->prefix(SettingsService::ORDER_REFERENCE_PREFIX_POS),
            'webPrefix' => $settings->prefix(SettingsService::ORDER_REFERENCE_PREFIX_WEB),
            'boltFoodPrefix' => $settings->prefix(SettingsService::ORDER_REFERENCE_PREFIX_BOLT_FOOD),
            'whatsappPrefix' => $settings->prefix(SettingsService::ORDER_REFERENCE_PREFIX_WHATSAPP),
            'freebiePrefix' => $settings->prefix(SettingsService::ORDER_REFERENCE_PREFIX_FREEBIE),
            'whatsappReward' => number_format(((int) $settings->get(SettingsService::WHATSAPP_REWARD_AMOUNT, '1000')) / 100, 2, '.', ''),
            'deliveryFees' => [
                'delivery_rate_per_km' => number_format($fees->ratePerKm() / 100, 2, '.', ''),
                'delivery_minimum_fee' => number_format($fees->minimumFee() / 100, 2, '.', ''),
                'delivery_minimum_order' => number_format($fees->minimumOrderTotal() / 100, 2, '.', ''),
            ],
            'deliveryFeeHandling' => $settings->get(SettingsService::DELIVERY_FEE_HANDLING, 'handed_in'),
            'posMode' => $settings->get(SettingsService::POS_MODE, 'both'),
            'checksMomo' => $settings->checksMomoTransactionId(),
            'confirmsCash' => $settings->confirmsCash(),
            'tillOrdersOffBoard' => $settings->getBool(SettingsService::TILL_ORDERS_OFF_BOARD, false),
            'returnsDays' => app(CounterReturnService::class)->returnDays(),
            'expiryWarningDays' => app(BatchService::class)->warningDays(),
            'packDiscountWarningPercent' => app(PackPriceCheck::class)->percent(),
            // Branch prices (2026-11-30): owners and general managers switch them.
            'pricesByBranch' => app(BranchPriceService::class)->enabled(),
            'canSetBranchPrices' => $this->setsBranchPrices(request()),
            'priceBranches' => Branch::orderBy('name')->get(['id', 'name']),
            'scaleLabelMode' => app(ScaleLabelService::class)->mode(),
        ]);
    }

    private function setsBranchPrices(Request $request): bool
    {
        $context = app(BranchContext::class);

        return $context->hasRoleAtAnyBranch($request->user(), 'owner') || $context->hasRoleAtAnyBranch($request->user(), 'general_manager');
    }

    public function update(UpdateSettingsRequest $request, SettingsService $settings): RedirectResponse
    {
        Gate::authorize('settings.manage');

        $validated = $request->validated();

        $settings->set(SettingsService::ORDER_REFERENCE_PREFIX_POS, strtoupper($validated['order_reference_prefix_pos']));
        // A switched-off module's fields aren't on the form; theirs stay as they were.
        foreach ([
            'order_reference_prefix_web' => SettingsService::ORDER_REFERENCE_PREFIX_WEB,
            'order_reference_prefix_bolt_food' => SettingsService::ORDER_REFERENCE_PREFIX_BOLT_FOOD,
            'order_reference_prefix_whatsapp' => SettingsService::ORDER_REFERENCE_PREFIX_WHATSAPP,
            'order_reference_prefix_freebie' => SettingsService::ORDER_REFERENCE_PREFIX_FREEBIE,
        ] as $field => $key) {
            if (isset($validated[$field])) {
                $settings->set($key, strtoupper($validated[$field]));
            }
        }
        foreach ([
            'delivery_rate_per_km' => SettingsService::DELIVERY_RATE_PER_KM,
            'delivery_minimum_fee' => SettingsService::DELIVERY_MINIMUM_FEE,
            'delivery_minimum_order' => SettingsService::DELIVERY_MINIMUM_ORDER,
        ] as $field => $key) {
            if (isset($validated[$field])) {
                $settings->set($key, (string) (int) round(((float) $validated[$field]) * 100));
            }
        }
        // Who gets the delivery fee (owner, 2026-11-20): the owner's call only.
        if (isset($validated['delivery_fee_handling']) && $request->user()->can('business.manage')) {
            $settings->set(SettingsService::DELIVERY_FEE_HANDLING, $validated['delivery_fee_handling']);
        }
        // MoMo checked by transaction ID (owner, 2026-11-20): the owner's call only.
        if ($request->has('momo_check_transaction_id') && $request->user()->can('business.manage')) {
            $settings->setBool(SettingsService::MOMO_CHECK_TRANSACTION_ID, $request->boolean('momo_check_transaction_id'));
        }
        // Cash confirmed at the till (owner, 2026-11-28): the owner's call only.
        if ($request->has('confirm_cash_received') && $request->user()->can('business.manage')) {
            $settings->setBool(SettingsService::CONFIRM_CASH, $request->boolean('confirm_cash_received'));
        }
        // Till orders off the Orders tab (owner, 2026-11-28): a restaurant's choice, the owner's call.
        if ($request->has('till_orders_off_board') && $request->user()->can('business.manage') && app(BusinessType::class)->isRestaurant()) {
            $settings->setBool(SettingsService::TILL_ORDERS_OFF_BOARD, $request->boolean('till_orders_off_board'));
        }
        // Branch prices (owner, 2026-11-30): owners and general managers. Switched
        // off, the chosen branch's prices become every branch's.
        if ($request->has('prices_by_branch') && $this->setsBranchPrices($request)) {
            $prices = app(BranchPriceService::class);
            $on = $request->boolean('prices_by_branch');
            if ($on !== $prices->enabled()) {
                $prices->setEnabled($on, $on ? null : ($request->integer('prices_from_branch_id') ?: null));
            }
        }
        // How the POS works (owner, 2026-11-20): the owner's call only.
        if (isset($validated['pos_mode']) && $request->user()->can('business.manage')) {
            $settings->set(SettingsService::POS_MODE, $validated['pos_mode']);
        }
        // A pharmacy's or shop's return window (R3): the owner's call only.
        if (isset($validated['returns_days']) && $request->user()->can('business.manage') && ! app(BusinessType::class)->isRestaurant()) {
            $settings->set(SettingsService::RETURNS_DAYS, (string) (int) $validated['returns_days']);
        }
        // Expiry (pharmacies; shops too since 2026-11-30) and the pack price warning (2026-11-30).
        if (isset($validated['expiry_warning_days']) && $request->user()->can('business.manage') && ! app(BusinessType::class)->isRestaurant()) {
            $settings->set('expiry_warning_days', (string) (int) $validated['expiry_warning_days']);
        }
        if (isset($validated['pack_discount_warning_percent']) && $request->user()->can('business.manage') && ! app(BusinessType::class)->isRestaurant()) {
            $settings->set(SettingsService::PACK_DISCOUNT_WARNING_PERCENT, (string) (int) $validated['pack_discount_warning_percent']);
        }
        if (isset($validated['scale_label_mode']) && $request->user()->can('business.manage') && app(ModuleService::class)->enabled(ModuleService::WEIGHED_ITEMS)) {
            $settings->set(ScaleLabelService::SETTING, $validated['scale_label_mode']);
        }
        if (isset($validated['whatsapp_reward'])) {
            $settings->set(SettingsService::WHATSAPP_REWARD_AMOUNT, (string) (int) round(((float) $validated['whatsapp_reward']) * 100));
        }

        return back()->with('status', __('Settings updated.'));
    }
}
