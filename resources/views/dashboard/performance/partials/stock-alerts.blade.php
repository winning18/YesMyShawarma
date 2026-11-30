{{--
    Stock alerts (owner, 2026-11-30; StockAttentionService): for the branches
    this person sees on this page, what's below its low-stock level and, at a
    pharmacy or shop, expired and soon-to-expire batches. Always "right now".
    The button turns on this device's notifications for the same alerts
    (StockAlertNotifier). Stock pages are linked only for those who can open them.
--}}
@php
    $num = fn ($q) => rtrim(rtrim(number_format((float) $q, 2, '.', ''), '0'), '.');
    $retail = ! app(\App\Services\Settings\BusinessType::class)->isRestaurant();
    $stockUrl = $retail ? route('dashboard.inventory.index') : route('dashboard.stock.index');
@endphp
<section class="bg-white shadow rounded-lg p-4 space-y-3" aria-labelledby="stock-alerts-heading">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 id="stock-alerts-heading" class="font-semibold text-gray-800">{{ __('Stock alerts') }}</h3>
        @if (config('services.vapid.public_key'))
            @once
                @include('partials.push-register-script')
            @endonce
            <div x-data="{ state: 'unsupported', async init() { this.state = await window.staffPush.state(); if (this.state === 'on') window.staffPush.register(); }, async turnOn() { await window.staffPush.register(); this.state = await window.staffPush.state(); } }" class="text-sm">
                <button type="button" x-show="state === 'off'" x-cloak @click="turnOn()" class="px-3 py-1.5 border border-gray-300 rounded-md font-semibold text-gray-700 hover:bg-gray-50">{{ __('Get alerts on this device') }}</button>
                <span x-show="state === 'on'" x-cloak class="text-green-700">{{ __('Alerts are on for this device') }}</span>
                <span x-show="state === 'blocked'" x-cloak class="text-gray-500">{{ __('Notifications are blocked for this site. Allow them in your browser\'s settings to get alerts here.') }}</span>
            </div>
        @endif
    </div>

    @if ($stockAlerts->isEmpty())
        <p class="text-sm text-gray-500">{{ $retail ? __('Nothing needs attention: nothing is below its low-stock level and nothing is expiring soon.') : __('Nothing needs attention: nothing is below its low-stock level.') }}</p>
    @else
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3">
            @foreach ($stockAlerts as $row)
                <div class="border border-gray-200 rounded-lg p-3 space-y-2">
                    <p class="font-semibold text-gray-800 truncate">{{ $row['branch']->name }}</p>
                    @if ($row['expired'] > 0)
                        <p class="text-sm bg-red-50 text-red-700 rounded px-2 py-1">{{ trans_choice('{1} 1 batch has expired: write it off.|[2,*] :count batches have expired: write them off.', $row['expired']) }}</p>
                    @endif
                    @if ($row['expiring'] > 0)
                        <p class="text-sm bg-amber-50 text-amber-800 rounded px-2 py-1">{{ trans_choice('{1} 1 batch expires within :days days.|[2,*] :count batches expire within :days days.', $row['expiring'], ['days' => $expiryDays]) }}</p>
                    @endif
                    @if ($row['lowCount'] > 0)
                        <div>
                            <p class="text-sm font-medium text-gray-700">{{ trans_choice('{1} 1 item is low on stock|[2,*] :count items are low on stock', $row['lowCount']) }}</p>
                            <ul class="mt-1 text-sm text-gray-600 space-y-0.5">
                                @foreach ($row['low'] as $item)
                                    <li class="flex justify-between gap-2"><span class="truncate">{{ $item->name }}</span><span class="shrink-0 tabular-nums {{ $item->quantity <= 0 ? 'text-red-700 font-semibold' : '' }}">{{ $num($item->quantity) }} {{ $item->unit }} <span class="text-gray-400">/ {{ $num($item->low_stock_threshold) }}</span></span></li>
                                @endforeach
                            </ul>
                            @if ($row['lowCount'] > count($row['low']))
                                <p class="text-xs text-gray-500 mt-1">{{ __('and :n more', ['n' => $row['lowCount'] - count($row['low'])]) }}</p>
                            @endif
                        </div>
                    @endif
                    @can('stock.manage')
                        <p class="text-xs space-x-3">
                            @if ($row['lowCount'] > 0)<a href="{{ $stockUrl }}" class="text-indigo-600 hover:underline">{{ __('Stock levels') }}</a>@endif
                            @if ($retail && $row['expired'] + $row['expiring'] > 0)<a href="{{ route('dashboard.inventory.expiry') }}" class="text-indigo-600 hover:underline">{{ __('Expiry') }}</a>@endif
                        </p>
                    @endcan
                </div>
            @endforeach
        </div>
        <p class="text-xs text-gray-500">{{ __('Each item shows what\'s left / the level it warns at.') }}</p>
    @endif
</section>
