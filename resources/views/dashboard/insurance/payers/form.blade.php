{{-- A scheme, and its price list (R6). --}}
<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $payer?->name ?? __('Add scheme') }}</h2></x-slot>
    <div class="max-w-screen-2xl mx-auto py-8 px-4 lg:px-8 space-y-6">
        @include('dashboard.inventory.partials.flash')
        @if (session('import_errors'))
            <ul class="rounded-md bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-2 space-y-1 max-h-72 overflow-y-auto">@foreach (session('import_errors') as $e)<li>{{ $e }}</li>@endforeach</ul>
        @endif
        <form method="POST" action="{{ $payer ? route('dashboard.insurance.payers.update', $payer) : route('dashboard.insurance.payers.store') }}" class="bg-white shadow rounded-lg p-6 space-y-4 form-cols" x-data="{ kind: @js(old('kind', $payer?->kind ?? 'nhis')) }">
            @csrf @if ($payer) @method('PUT') @endif
            <div>
                <x-input-label for="name" :value="__('Name')" required />
                <x-text-input id="name" name="name" class="mt-1 block w-full" :value="old('name', $payer?->name ?? 'NHIS')" required />
            </div>
            <div class="flex gap-6 text-sm">
                <label class="flex items-center gap-2"><input type="radio" name="kind" value="nhis" x-model="kind"> NHIS</label>
                <label class="flex items-center gap-2"><input type="radio" name="kind" value="private" x-model="kind"> {{ __('Private insurer') }}</label>
            </div>
            <div x-show="kind === 'private'">
                <x-input-label for="copay_percent" :value="__('Co-pay: the patient\'s share of a covered item (%)')" />
                <x-text-input id="copay_percent" name="copay_percent" type="number" min="0" max="100" class="mt-1 w-28" :value="old('copay_percent', $payer?->copay_percent ?? 0)" />
            </div>
            <p x-show="kind === 'nhis'" class="text-xs text-gray-500">{{ __('NHIS: covered medicines cost the patient nothing; the claim is the NHIS price.') }}</p>
            <div>
                <x-input-label for="notes" :value="__('Notes (optional)')" />
                <textarea id="notes" name="notes" rows="2" class="mt-1 block w-full rounded-md border-gray-300 text-sm" placeholder="{{ __('e.g. claims email, deadline') }}">{{ old('notes', $payer?->notes) }}</textarea>
            </div>
            <input type="hidden" name="is_active" value="0">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" data-switch name="is_active" value="1" @checked(old('is_active', $payer?->is_active ?? true)) class="rounded border-gray-300"> {{ __('We take this scheme') }}</label>
            <x-primary-button>{{ __('Save') }}</x-primary-button>
        </form>

        @if ($payer)
            <div class="bg-white shadow rounded-lg p-6 space-y-4">
                <h3 class="font-semibold text-gray-800">{{ __('Price list') }}</h3>
                <p class="text-sm text-gray-600">{{ __('Only items with a price here are covered. Import a spreadsheet with SKU (or Barcode or Name), Pack (optional), Code and Price; importing again updates prices.') }}</p>
                <form method="POST" action="{{ route('dashboard.insurance.payers.prices.import', $payer) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-3">
                    @csrf
                    <input type="file" name="file" accept=".csv,.xlsx" required class="text-sm">
                    <x-primary-button>{{ __('Import prices') }}</x-primary-button>
                </form>
                <form method="GET" class="flex gap-2"><input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Search by name, SKU or code') }}" class="flex-1 rounded-md border-gray-300 text-sm"><button class="px-3 py-1.5 border border-gray-300 text-sm rounded-md">{{ __('Search') }}</button></form>
                <table class="w-full text-sm">
                    <thead class="text-left text-gray-500 border-b border-gray-100"><tr><th class="py-2 font-medium">{{ __('Item') }}</th><th class="py-2 font-medium">{{ __('Code') }}</th><th class="py-2 font-medium text-right">{{ __('Scheme price') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($prices as $price)
                            <tr>
                                <td class="py-2">{{ $price->menuItem?->name }}@if ($price->pack) ({{ $price->pack->name }})@endif</td>
                                <td class="py-2 font-mono text-xs">{{ $price->code }}</td>
                                <td class="py-2 text-right tabular-nums">GH₵{{ number_format($price->price / 100, 2) }}</td>
                                <td class="py-2 text-right"><form method="POST" action="{{ route('dashboard.insurance.payers.prices.destroy', [$payer, $price]) }}" onsubmit="return confirm(@js(__('Stop covering this item?')))">@csrf @method('DELETE')<button class="text-xs text-red-600 hover:underline">{{ __('Remove') }}</button></form></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-6 text-center text-gray-500">{{ __('No prices yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
                {{ $prices->links() }}
            </div>
        @endif
    </div>
</x-app-layout>
