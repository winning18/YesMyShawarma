{{-- Warranty look-up (R9): a serial or IMEI's sale and warranty, any branch. --}}
<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Warranty look-up') }}</h2></x-slot>
    <div class="max-w-screen-2xl mx-auto py-8 px-4 lg:px-8 space-y-4">
        <form method="GET" class="flex gap-2">
            <input type="search" name="q" value="{{ $q }}" autofocus placeholder="{{ __('Scan or type the serial or IMEI (at least 4 characters)') }}" class="flex-1 rounded-md border-gray-300 text-sm font-mono">
            <button class="px-3 py-1.5 bg-gray-800 text-white text-sm font-semibold rounded-md">{{ __('Look up') }}</button>
        </form>
        @if ($q !== '')
            <div class="bg-white shadow rounded-lg divide-y divide-gray-100 text-sm">
                @forelse ($results as $s)
                    @php $order = $s->orderItem?->order; $valid = $s->warranty_until && $s->warranty_until->gte(now('Africa/Accra')->startOfDay()); @endphp
                    <div class="px-4 py-3 space-y-1">
                        <p><span class="font-mono font-semibold">{{ $s->serial }}</span> · {{ $s->menuItem?->name }} · {{ $s->branch?->name }}</p>
                        @if ($s->status === 'sold' && $order)
                            <p>{{ __('Sold :date', ['date' => $s->sold_at?->timezone('Africa/Accra')->format('j M Y')]) }} · <a href="{{ route('dashboard.orders.show', $order) }}" class="text-indigo-600 hover:underline font-mono">{{ $order->reference }}</a>@if ($order->customer?->name) · {{ $order->customer->name }}@endif</p>
                            <p class="{{ $valid ? 'text-green-700' : 'text-red-700' }} font-semibold">
                                {{ $s->warranty_until ? ($valid ? __('Under warranty until :date', ['date' => $s->warranty_until->format('j M Y')]) : __('Warranty ended :date', ['date' => $s->warranty_until->format('j M Y')])) : __('No warranty') }}
                            </p>
                        @else
                            <p class="text-gray-600">{{ ['in_stock' => __('In stock, not sold'), 'in_transit' => __('On its way to another branch'), 'written_off' => __('Written off')][$s->status] ?? $s->status }}</p>
                        @endif
                    </div>
                @empty
                    <p class="px-4 py-8 text-center text-gray-500">{{ __('No serial matches. Check the number on the unit.') }}</p>
                @endforelse
            </div>
        @endif
    </div>
</x-app-layout>
