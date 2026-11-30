{{-- A claim (R6): its lines, payments and rejection. --}}
@php $money = fn (int $p) => 'GH₵'.number_format($p / 100, 2); $open = ! in_array($claim->status, ['paid', 'rejected'], true); @endphp
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $claim->payer->name }} · {{ __(\App\Models\Claim::STATUSES[$claim->status]) }}</h2>
        <p class="text-sm text-gray-500"><a href="{{ route('dashboard.orders.show', $claim->order) }}" class="underline">{{ $claim->order->reference }}</a> · {{ $claim->created_at->timezone('Africa/Accra')->format('j M Y, H:i') }} · {{ __('by :name', ['name' => $claim->creator?->name]) }}</p>
    </x-slot>
    <div class="max-w-screen-2xl mx-auto py-8 px-4 lg:px-8 space-y-4">
        @include('dashboard.inventory.partials.flash')
        <div class="bg-white shadow rounded-lg p-6 space-y-3 text-sm">
            <p>{{ __('Member') }}: <span class="font-semibold">{{ $claim->member_name }}</span> · {{ $claim->member_number }}@if ($claim->ccc_code) · CCC {{ $claim->ccc_code }}@endif</p>
            <table class="w-full">
                <thead class="text-left text-gray-500 border-b border-gray-100"><tr><th class="py-2 font-medium">{{ __('Item') }}</th><th class="py-2 font-medium">{{ __('Code') }}</th><th class="py-2 font-medium text-right">{{ __('Qty') }}</th><th class="py-2 font-medium text-right">{{ __('Price') }}</th><th class="py-2 font-medium text-right">{{ __('Claimed') }}</th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($claim->items as $item)
                        <tr><td class="py-2">{{ $item->orderItem?->name_snapshot }}</td><td class="py-2 font-mono text-xs">{{ $item->code }}</td><td class="py-2 text-right">{{ $item->quantity }}</td><td class="py-2 text-right">{{ $money($item->unit_price) }}</td><td class="py-2 text-right">{{ $money($item->amount) }}</td></tr>
                    @endforeach
                </tbody>
                <tfoot class="font-semibold border-t border-gray-200"><tr><td class="py-2" colspan="4">{{ __('Claimed') }} · {{ __('paid') }} {{ $money($claim->paid_amount) }}</td><td class="py-2 text-right">{{ $money($claim->amount) }}</td></tr></tfoot>
            </table>
            @if ($claim->rejection_reason)<p class="text-red-700">{{ __('Rejected') }}: {{ $claim->rejection_reason }}</p>@endif
        </div>
        @if ($open)
            <div class="grid sm:grid-cols-2 gap-4">
                <form method="POST" action="{{ route('dashboard.insurance.claims.pay', $claim) }}" class="bg-white shadow rounded-lg p-4 space-y-2">
                    @csrf
                    <x-input-label for="amount" :value="__('Payment received (GH₵)')" />
                    <x-text-input id="amount" name="amount" type="number" step="0.01" min="0.01" class="block w-full" :value="number_format($claim->owed() / 100, 2, '.', '')" />
                    <x-primary-button>{{ __('Record payment') }}</x-primary-button>
                </form>
                <form method="POST" action="{{ route('dashboard.insurance.claims.reject', $claim) }}" class="bg-white shadow rounded-lg p-4 space-y-2">
                    @csrf
                    <x-input-label for="reason" :value="__('Rejected because')" />
                    <x-text-input id="reason" name="reason" class="block w-full" placeholder="{{ __('e.g. Member card expired') }}" />
                    <button class="px-4 py-2 border border-red-300 text-red-700 text-sm font-semibold rounded-md hover:bg-red-50">{{ __('Mark rejected') }}</button>
                </form>
            </div>
        @endif
        <a href="{{ route('dashboard.insurance.claims.index') }}" class="text-sm text-gray-600 hover:underline">{{ __('Back to claims') }}</a>
    </div>
</x-app-layout>
