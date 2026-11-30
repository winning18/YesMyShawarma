{{-- Customer credit (R10): every account, what it owes and how old. --}}
@php $money = fn (int $p) => 'GH₵'.number_format($p / 100, 2); @endphp
<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center gap-3">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Customer credit') }}</h2>
                <p class="text-sm text-gray-500">{{ __('Owed in total: :amount', ['amount' => $money($totalOwed)]) }}</p>
            </div>
            <a href="{{ route('dashboard.credit.create') }}" class="px-3 py-1.5 bg-gray-800 text-white text-sm font-semibold rounded-md hover:bg-gray-900">{{ __('Open an account') }}</a>
        </div>
    </x-slot>
    <div class="max-w-screen-2xl mx-auto py-8 px-4 lg:px-8 space-y-4">
        @include('dashboard.inventory.partials.flash')
        <form method="GET" class="flex gap-2"><input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Search by name, company or phone') }}" class="flex-1 rounded-md border-gray-300 text-sm"><button class="px-3 py-1.5 border border-gray-300 text-sm rounded-md">{{ __('Search') }}</button></form>
        <div class="bg-white shadow rounded-lg overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-left text-gray-500 border-b border-gray-100"><tr>
                    <th class="px-4 py-3 font-medium">{{ __('Account') }}</th><th class="px-4 py-3 font-medium text-right">{{ __('Owes') }}</th><th class="px-4 py-3 font-medium text-right">{{ __('Limit') }}</th>
                    <th class="px-4 py-3 font-medium text-right">{{ __('0–30 days') }}</th><th class="px-4 py-3 font-medium text-right">{{ __('31–60') }}</th><th class="px-4 py-3 font-medium text-right">{{ __('61–90') }}</th><th class="px-4 py-3 font-medium text-right">{{ __('Over 90') }}</th><th class="px-4 py-3 font-medium">{{ __('Last paid') }}</th>
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($accounts as ['account' => $a, 'ageing' => $age])
                        <tr class="{{ $a->is_active ? '' : 'opacity-50' }}">
                            <td class="px-4 py-2"><a href="{{ route('dashboard.credit.show', $a) }}" class="font-semibold text-indigo-700 hover:underline">{{ $a->displayName() }}</a><span class="block text-xs text-gray-500">{{ $a->customer?->phone }}</span></td>
                            <td class="px-4 py-2 text-right tabular-nums font-semibold {{ $a->balance > $a->credit_limit ? 'text-red-700' : '' }}">{{ $money($a->balance) }}</td>
                            <td class="px-4 py-2 text-right tabular-nums text-gray-500">{{ $money($a->credit_limit) }}</td>
                            @foreach (['0_30', '31_60', '61_90', 'over_90'] as $k)
                                <td class="px-4 py-2 text-right tabular-nums {{ $k === 'over_90' && $age[$k] > 0 ? 'text-red-700 font-semibold' : '' }}">{{ $age[$k] ? $money($age[$k]) : '' }}</td>
                            @endforeach
                            <td class="px-4 py-2">{{ $age['last_payment']?->timezone('Africa/Accra')->format('j M Y') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-10 text-center text-gray-500">{{ __('No accounts yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
