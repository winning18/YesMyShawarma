<?php

namespace App\Services\Settings;

use App\Models\Setting;
use App\Services\Modules\ModuleService;

/**
 * A general-purpose key-value store for admin-editable business
 * configuration — the first use is the order reference prefixes
 * (OrderCreationService), reached via the "Settings" sidebar item
 * (SettingsController), but it's deliberately not named or shaped around
 * that one feature.
 */
class SettingsService
{
    public const ORDER_REFERENCE_PREFIX_POS = 'order_reference_prefix_pos';

    public const ORDER_REFERENCE_PREFIX_WEB = 'order_reference_prefix_web';

    /**
     * Bolt Food orders are POS orders (payment_method === 'bolt_food',
     * channel always 'pos' — payments.md) that otherwise got the plain POS
     * prefix, indistinguishable from a real in-house counter/phone order
     * at a glance. A separate prefix lets staff tell them apart on sight.
     */
    public const ORDER_REFERENCE_PREFIX_BOLT_FOOD = 'order_reference_prefix_bolt_food';

    /** WhatsApp group orders (orders.source 'whatsapp') — default YMGS-WA. */
    public const ORDER_REFERENCE_PREFIX_WHATSAPP = 'order_reference_prefix_whatsapp';

    /** Freebies (payment_method 'complimentary') — default YMGS-FREE. */
    public const ORDER_REFERENCE_PREFIX_FREEBIE = 'order_reference_prefix_freebie';

    /**
     * Pesewas off the food of a WhatsApp group order (owner, 2026-11-14;
     * GH₵10 to start). See OrderCreationService's WhatsApp reward.
     */
    public const WHATSAPP_REWARD_AMOUNT = 'whatsapp_reward_amount';

    /**
     * The home page's category strips as JSON, [{title, slugs[]}, …]
     * (HomeController::menuSliders()). Unset = one strip per category.
     */
    public const HOME_MENU_SLIDERS = 'home_menu_sliders';

    /**
     * Delivery fees, in pesewas (DeliveryFeeCalculator): per km from the
     * branch, the smallest fee charged, and the smallest order that can be
     * delivered. Unset = the calculator's starting values.
     */
    public const DELIVERY_RATE_PER_KM = 'delivery_rate_per_km';

    public const DELIVERY_MINIMUM_FEE = 'delivery_minimum_fee';

    public const DELIVERY_MINIMUM_ORDER = 'delivery_minimum_order';

    /**
     * Date (Y-m-d, Africa/Accra) from which riders hand their cash delivery
     * fees in (owner, 2026-11-11). Deliveries before it were the rider's to
     * keep and are never shown as owed. See RiderCashupService.
     */
    public const DELIVERY_FEE_HAND_IN_STARTS_ON = 'delivery_fee_hand_in_starts_on';

    /**
     * Delivery fees are handed in by riders and count as the business's
     * income ('handed_in', the default), or riders keep them as their pay
     * and they're kept out of every financial figure ('kept_by_rider').
     * Owner, 2026-11-20; see RiderCashupService.
     */
    public const DELIVERY_FEE_HANDLING = 'delivery_fee_handling';

    /**
     * How the POS works (owner, 2026-11-20; with the Tables module):
     * 'tables' (every order belongs to a table), 'quick' (the menu, no
     * tables) or 'both' (the default: opens on Tables, with Quick sale a
     * tap away). Without the Tables module it's always 'quick'.
     */
    public const POS_MODE = 'pos_mode';

    /**
     * A pharmacy's or shop's return window in days (R3, owner 2026-11-27):
     * 0 = no returns at the till. Default CounterReturnService::DEFAULT_DAYS.
     */
    public const RETURNS_DAYS = 'returns_days';

    /** Warn when a pack is more than this % cheaper than its units sold singly (owner, 2026-11-30; PackPriceCheck, default 30). */
    public const PACK_DISCOUNT_WARNING_PERCENT = 'pack_discount_warning_percent';

    /**
     * MoMo checked by transaction ID (owner, 2026-11-20): on, a MoMo sale
     * stays "payment pending" until staff enter the ID (as Yes My Shawarma
     * always has); off (the default), MoMo is paid at once and the ID is
     * optional, for the records.
     */
    public const MOMO_CHECK_TRANSACTION_ID = 'momo_check_transaction_id';

    /**
     * Cash confirmed at the till (owner, 2026-11-28): on (the default, as
     * every install always has), the cashier confirms the cash is in hand
     * before a cash sale or bill is saved; off, no question.
     */
    public const CONFIRM_CASH = 'confirm_cash_received';

    /**
     * Till orders off the Orders tab (owner, 2026-11-28): a restaurant's
     * choice, off by default; on, its till sales other than delivery don't
     * appear on the Orders tab (the kitchen screens still get them). A
     * pharmacy or shop always works this way.
     */
    public const TILL_ORDERS_OFF_BOARD = 'till_orders_off_board';

    /**
     * Per branch (owner, 2026-11-20): does it have a kitchen screen that
     * works the Orders board step by step? Yes unless switched off
     * (KitchenFlowService).
     */
    public function branchHasKitchenScreen(int $branchId): bool
    {
        return $this->getBool('branch_kitchen_screen_'.$branchId, true);
    }

    public function setBranchKitchenScreen(int $branchId, bool $has): void
    {
        $this->setBool('branch_kitchen_screen_'.$branchId, $has);
    }

    /**
     * The customer website's own domain (owner, 2026-11-24), e.g.
     * deboyeskitchen.com, set by Express POS Admin. The POS always stays on
     * its <client>.pos.solusysdigital.com address (APP_URL). Null: the
     * website, if any, is on the POS address. See WebsiteDomain.
     */
    public const WEBSITE_DOMAIN = 'website_domain';

    /**
     * The customer website's look (owner, 2026-11-24): 'classic' (the
     * default), 'photo' or 'onepage'. See WebsiteThemeService.
     */
    public const WEBSITE_THEME = 'website_theme';

    /**
     * The staff app's look for this business (owner, 2026-11-29): 'light'
     * (the default; no setting means light) or 'dark'. Chosen at onboarding,
     * changed by the owner in Business profile; each person may override it
     * for themselves (users.appearance). See AppearanceService.
     */
    public const APPEARANCE = 'appearance';

    public function websiteDomain(): ?string
    {
        $domain = $this->get(self::WEBSITE_DOMAIN);

        return $domain ? strtolower($domain) : null;
    }

    public function checksMomoTransactionId(): bool
    {
        return $this->getBool(self::MOMO_CHECK_TRANSACTION_ID, false);
    }

    public function confirmsCash(): bool
    {
        return $this->getBool(self::CONFIRM_CASH, true);
    }

    public function keepsTillOrdersOffBoard(): bool
    {
        return ! app(BusinessType::class)->isRestaurant() || $this->getBool(self::TILL_ORDERS_OFF_BOARD, false);
    }

    public const POS_MODES = ['tables', 'quick', 'both'];

    public function posMode(): string
    {
        if (! app(ModuleService::class)->enabled(ModuleService::TABLES)) {
            return 'quick';
        }

        $mode = $this->get(self::POS_MODE, 'both');

        return in_array($mode, self::POS_MODES, true) ? $mode : 'both';
    }

    /**
     * From when riders hand the food money they collect at doors in
     * through rider cash-ups (before, it went into the till that took the
     * order). Unset on a new install: always.
     */
    public const RIDER_CASHUP_FOOD_STARTS_ON = 'rider_cashup_food_starts_on';

    /**
     * What each order reference prefix is before a business sets its own
     * (Express POS: neutral — Yes My Shawarma's YMGS-* values are stored
     * settings, copied in by the business profile migration).
     */
    public const DEFAULT_PREFIXES = [
        self::ORDER_REFERENCE_PREFIX_POS => 'POS',
        self::ORDER_REFERENCE_PREFIX_WEB => 'WEB',
        self::ORDER_REFERENCE_PREFIX_BOLT_FOOD => 'BOLT',
        self::ORDER_REFERENCE_PREFIX_WHATSAPP => 'WA',
        self::ORDER_REFERENCE_PREFIX_FREEBIE => 'FREE',
    ];

    public function prefix(string $key): string
    {
        return $this->get($key) ?: self::DEFAULT_PREFIXES[$key];
    }

    public function get(string $key, ?string $default = null): ?string
    {
        return Setting::where('key', $key)->value('value') ?? $default;
    }

    /**
     * Every setting in one query — for BusinessProfile, which reads a
     * dozen keys on every page.
     *
     * @return array<string, ?string>
     */
    public function all(): array
    {
        return Setting::pluck('value', 'key')->all();
    }

    public function set(string $key, ?string $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public function getBool(string $key, bool $default = false): bool
    {
        $value = $this->get($key);

        return $value === null ? $default : $value === '1';
    }

    public function setBool(string $key, bool $value): void
    {
        $this->set($key, $value ? '1' : '0');
    }
}
