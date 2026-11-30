{{-- Stock → All branches (owner, 2026-11-30): each product's stock at every branch side by side, with the total. --}}
@php $num = fn ($q) => rtrim(rtrim(number_format((float) $q, 2, '.', ''), '0'), '.'); @endphp
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Stock at all branches') }}</h2>
        <p class="text-sm text-gray-500">{{ __('Red: below its low-stock level, or none.') }}</p>
    </x-slot>

    <div class="max-w-screen-2xl mx-auto py-8 px-4 lg:px-8 space-y-4">
        <form method="GET" class="flex flex-wrap gap-2">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Search by name, product code or barcode (or scan)') }}" class="flex-1 min-w-[16rem] rounded-md border-gray-300 text-sm">
            <select name="category" class="rounded-md border-gray-300 text-sm" onchange="this.form.submit()">
                <option value="">{{ __('All categories') }}</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((int) request('category') === $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
            <button class="px-3 py-1.5 bg-gray-800 text-white text-sm font-semibold rounded-md">{{ __('Search') }}</button>
        </form>

        <div class="bg-white shadow rounded-lg overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-left text-gray-500 border-b border-gray-100">
                    <tr>
                        <th class="px-4 py-3 font-medium sticky left-0 bg-white">{{ __('Product') }}</th>
                        @foreach ($branches as $branch)
                            <th class="px-4 py-3 font-medium text-right whitespace-nowrap">{{ $branch->name }}</th>
                        @endforeach
                        <th class="px-4 py-3 font-medium text-right">{{ __('Total') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($products as $product)
                        @php $row = $grid[$product->id] ?? []; @endphp
                        <tr>
                            <td class="px-4 py-2 sticky left-0 bg-white">
                                <span class="font-semibold text-gray-800">{{ $product->name }}</span>@if (app(\App\Services\Stock\BatchService::class)->tracks($product))<x-expiry-tag />@endif
                                <span class="block text-xs text-gray-500">{{ $product->sku }}@if ($product->unit_name) · {{ $product->unit_name }}@endif</span>
                            </td>
                            @foreach ($branches as $branch)
                                @php $cell = $row[$branch->id] ?? null; $qty = $cell['quantity'] ?? 0; @endphp
                                <td class="px-4 py-2 text-right tabular-nums {{ $qty <= 0 || ($cell['low'] ?? false) ? 'text-red-700 font-semibold' : '' }}">{{ $num($qty) }}</td>
                            @endforeach
                            <td class="px-4 py-2 text-right tabular-nums font-semibold">{{ $num(collect($row)->sum('quantity')) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $branches->count() + 2 }}" class="px-4 py-10 text-center text-gray-500">{{ __('No products found.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $products->links() }}
    </div>
</x-app-layout>
