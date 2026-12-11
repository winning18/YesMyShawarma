<?php

namespace App\Services\Marketing;

use App\Jobs\SendFacebookConversionEvent;
use App\Models\Order;
use App\Services\Modules\ModuleService;
use App\Services\Settings\BusinessType;
use App\Services\Settings\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Facebook Pixel and Conversions API (the facebook_pixel module, owner
 * 2026-12-11). Each event is sent twice with one event ID — from the
 * customer's browser (the pixel) and from the server (the Conversions API,
 * which ad blockers can't stop) — and Facebook counts it once.
 *
 * Owner's rules:
 * - Only for a customer who accepted cookies. Before they choose, or if they
 *   decline, nothing is loaded or sent.
 * - Customer website only (the customer layout); never staff pages.
 * - A pharmacy sends page visits and completed orders only: never what was
 *   looked at or bought (Facebook's health-data rules, Ghana's Data
 *   Protection Act).
 *
 * The Pixel ID is the business's own (Business profile). The Conversions API
 * access token is added by Solusys Digital (FACEBOOK_CAPI_TOKEN, via
 * expresspos-set-keys); without it only the browser pixel runs.
 */
class FacebookPixel
{
    public const SETTING = 'facebook_pixel_id';

    /** Events a pharmacy may send. */
    private const PHARMACY_EVENTS = ['PageView', 'Purchase'];

    private const SESSION_KEY = 'facebook_pixel_events';

    /** @var list<array{name: string, id: string, data: array<string, mixed>}> */
    private array $events = [];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly ModuleService $modules,
        private readonly BusinessType $type,
    ) {}

    public function pixelId(): ?string
    {
        $id = trim((string) $this->settings->get(self::SETTING));

        return $id !== '' ? $id : null;
    }

    public function setPixelId(?string $id): void
    {
        $id = trim((string) $id);
        $this->settings->set(self::SETTING, $id === '' ? null : $id);
    }

    /** Module on, a Pixel ID, and this customer accepted cookies. */
    public function activeFor(Request $request): bool
    {
        return $this->modules->enabled(ModuleService::FACEBOOK_PIXEL)
            && $this->pixelId() !== null
            && $request->cookie('cookie_consent') === 'accept';
    }

    public function allows(string $event): bool
    {
        return $this->type->current() !== BusinessType::PHARMACY || in_array($event, self::PHARMACY_EVENTS, true);
    }

    /**
     * Record an event: drawn by the pixel on this page (or, with $next, the
     * page after a redirect) and sent to the Conversions API.
     *
     * @param  array<string, mixed>  $data  custom_data (value, currency, content_ids…)
     */
    public function track(Request $request, string $event, array $data = [], bool $next = false, ?Order $order = null): void
    {
        if (! $this->activeFor($request) || ! $this->allows($event)) {
            return;
        }

        if ($this->type->current() === BusinessType::PHARMACY) {
            // Never what was bought: only what it came to.
            $data = array_intersect_key($data, array_flip(['value', 'currency']));
        }

        $id = $event === 'Purchase' && $order ? 'order-'.$order->id : (string) Str::uuid();
        $entry = ['name' => $event, 'id' => $id, 'data' => $data];

        if ($next) {
            $request->session()->push(self::SESSION_KEY, $entry);
        } else {
            $this->events[] = $entry;
        }

        if (config('services.facebook.capi_token')) {
            SendFacebookConversionEvent::dispatch($this->pixelId(), [
                'event_name' => $event,
                'event_time' => now()->timestamp,
                'event_id' => $id,
                'action_source' => 'website',
                'event_source_url' => $request->fullUrl(),
                'user_data' => $this->userData($request, $order),
                'custom_data' => $data,
            ]);
        }
    }

    /** A completed order: once per order, however often its page is opened. */
    public function trackPurchase(Request $request, Order $order): void
    {
        if (! $this->activeFor($request) || ! Cache::add('facebook-pixel:purchase:'.$order->id, true, now()->addDays(7))) {
            return;
        }

        $this->track($request, 'Purchase', [
            'value' => round($order->total / 100, 2),
            'currency' => 'GHS',
            'content_ids' => $order->items->pluck('menu_item_id')->filter()->unique()->map(fn ($id) => (string) $id)->values()->all(),
            'content_type' => 'product',
            'num_items' => (int) $order->items->sum('quantity'),
        ], order: $order);
    }

    /**
     * The events to draw on this page: this request's and any saved for it
     * by the one before (a redirect after Add to cart).
     *
     * @return list<array{name: string, id: string, data: array<string, mixed>}>
     */
    public function pendingEvents(Request $request): array
    {
        $saved = $request->hasSession() ? $request->session()->pull(self::SESSION_KEY, []) : [];

        $events = [...$saved, ...$this->events];
        $this->events = []; // drawn once

        return $events;
    }

    /**
     * Who the visitor is, for Facebook's matching: hashed as Facebook asks,
     * never sent in plain text. Phone and email only when an order gives them.
     *
     * @return array<string, mixed>
     */
    private function userData(Request $request, ?Order $order): array
    {
        $data = array_filter([
            'client_ip_address' => $request->ip(),
            'client_user_agent' => $request->userAgent(),
            'fbp' => $request->cookie('_fbp'),
            'fbc' => $request->cookie('_fbc'),
        ]);

        $customer = $order?->customer;
        if ($customer?->phone) {
            $data['ph'] = [hash('sha256', preg_replace('/\D/', '', $customer->phone))];
        }
        if ($customer?->email) {
            $data['em'] = [hash('sha256', strtolower(trim($customer->email)))];
        }

        return $data;
    }
}
