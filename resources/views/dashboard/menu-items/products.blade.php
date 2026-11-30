{{--
    Products (R2, 2026-11-27): a pharmacy's or shop's product list, a
    searchable table 50 a page (ProductCatalogService::search()). A
    restaurant's menu keeps its cards (index.blade.php).
--}}
@php $cedis = fn (?int $pesewas) => $pesewas === null ? '—' : 'GH₵'.number_format($pesewas / 100, 2); @endphp
@php $expiry = app(\App\Services\Stock\BatchService::class); @endphp
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap justify-between items-center gap-3">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Menu') }}</h2>
                <p class="text-sm text-gray-500">{{ $branch->name }}</p>
                <div class="mt-2"><x-branch-switcher /></div>
            </div>
            @if ($canEditContent)
                <div class="flex gap-2">
                    <a href="{{ route('dashboard.products.import') }}" class="px-3 py-1.5 border border-gray-300 text-sm font-semibold rounded-md hover:bg-gray-50">{{ __('Import') }}</a>
                    <a href="{{ route('dashboard.menu-items.create') }}" class="px-3 py-1.5 bg-gray-800 text-white text-sm font-semibold rounded-md hover:bg-gray-900">{{ __('Add product') }}</a>
                </div>
            @endif
        </div>
    </x-slot>

    <div class="max-w-screen-2xl mx-auto py-8 px-4 lg:px-8 space-y-4" x-data="displayChoice('products', @js($display))" x-bind:data-display="format">
        @if (session('status'))
            <div class="rounded-md bg-green-50 text-green-700 text-sm px-4 py-2">{{ session('status') }}</div>
        @endif

        <form method="GET" class="flex flex-wrap gap-2">
            <input type="search" name="q" value="{{ request('q') }}" autofocus placeholder="{{ __('Search by name, product code or barcode (or scan)') }}" class="flex-1 min-w-[16rem] rounded-md border-gray-300 text-sm">
            <select name="category" class="rounded-md border-gray-300 text-sm" onchange="this.form.submit()">
                <option value="">{{ __('All categories') }}</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((int) request('category') === $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
            <button class="px-3 py-1.5 bg-gray-800 text-white text-sm font-semibold rounded-md hover:bg-gray-900">{{ __('Search') }}</button>
            <x-display-choice class="ml-auto" />
        </form>

        {{-- Large or small tiles (owner, 2026-11-30); List is the table below. --}}
        <div x-show="format !== 'list'" class="grid"
            x-cloak x-bind:class="format === 'small' ? 'grid-cols-3 sm:grid-cols-4 lg:grid-cols-6 xl:grid-cols-8 2xl:grid-cols-10 gap-2' : 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6 gap-3'">
            @foreach ($products as $item)
                @php $available = $item->branches->first()?->pivot?->is_available ?? true; $onHand = $stock[$item->id] ?? 0; @endphp
                <div class="bg-white shadow rounded-lg flex flex-col {{ $available ? '' : 'opacity-75' }}" x-bind:class="format === 'small' ? 'gap-1.5 p-2' : 'gap-2 p-3'">
                    <x-product-image :item="$item" class="w-full" />
                    <div class="min-w-0">
                        @if ($canEditContent)
                            <a href="{{ route('dashboard.menu-items.edit', $item) }}" class="block font-semibold text-gray-800 hover:underline truncate" x-bind:class="format === 'small' ? 'text-xs' : 'text-sm'" title="{{ $item->name }}">{{ $item->name }}</a>
                        @else
                            <p class="font-semibold text-gray-800 truncate" x-bind:class="format === 'small' ? 'text-xs' : 'text-sm'" title="{{ $item->name }}">{{ $item->name }}</p>
                        @endif
                        @if ($expiry->tracks($item))<x-expiry-tag class="!ml-0" />@endif
                        <p class="text-xs text-gray-500 truncate" x-show="format === 'large'">{{ $item->sku }}@if ($item->unit_name) · {{ __('per :unit', ['unit' => $item->unit_name]) }}@endif</p>
                        <p class="flex items-baseline justify-between gap-2 text-xs mt-0.5">
                            <span class="font-semibold tabular-nums text-gray-800">{{ $cedis($item->base_price) }}</span>
                            <span class="tabular-nums {{ $onHand <= 0 ? 'text-red-700' : 'text-gray-500' }}"><span x-show="format === 'large'">{{ __('In stock') }}: </span>{{ rtrim(rtrim(number_format($onHand, 2, '.', ''), '0'), '.') }}</span>
                        </p>
                    </div>
                    @if ($canToggleAvailability)
                        <x-availability-switch :item="$item" :available="$available" :full="true" class="mt-auto" />
                    @else
                        <p class="mt-auto text-xs text-gray-500">{{ $available ? __('On') : __('Off') }}</p>
                    @endif
                </div>
            @endforeach
        </div>
        @if ($products->isEmpty())
            <p x-show="format !== 'list'" x-cloak class="py-10 text-center text-sm text-gray-500">{{ request('q') || request('category') ? __('No menu items match your search.') : __('No menu items yet.') }}</p>
        @endif

        <div class="bg-white shadow rounded-lg overflow-x-auto" x-cloak x-show="format === 'list'">
            <table class="w-full text-sm">
                <thead class="text-left text-gray-500 border-b border-gray-100">
                    <tr>
                        <th class="px-4 py-3 font-medium">{{ __('Product') }}</th>
                        <th class="px-4 py-3 font-medium">{{ __('Code') }}</th>
                        <th class="px-4 py-3 font-medium">{{ __('Barcode') }}</th>
                        <th class="px-4 py-3 font-medium text-right">{{ __('Price') }}</th>
                        <th class="px-4 py-3 font-medium text-right">{{ __('Cost') }}</th>
                        <th class="px-4 py-3 font-medium">{{ __('Packs') }}</th>
                        <th class="px-4 py-3 font-medium text-right">{{ __('In stock') }}</th>
                        <th class="px-4 py-3 font-medium">{{ __('At this branch') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($products as $item)
                        @php $available = $item->branches->first()?->pivot?->is_available ?? true; @endphp
                        <tr>
                            <td class="px-4 py-2">
                                @if ($canEditContent)
                                    <a href="{{ route('dashboard.menu-items.edit', $item) }}" class="font-semibold text-gray-800 hover:underline">{{ $item->name }}</a>
                                @else
                                    <span class="font-semibold text-gray-800">{{ $item->name }}</span>
                                @endif
                                @if ($expiry->tracks($item))<x-expiry-tag />@endif
                                @unless ($item->is_active)<span class="ml-1 text-xs px-2 py-0.5 rounded-md bg-gray-100 text-gray-500">{{ __('Inactive') }}</span>@endunless
                                <span class="block text-xs text-gray-500">{{ $item->category?->name }}@if ($item->unit_name) · {{ __('per :unit', ['unit' => $item->unit_name]) }}@endif @if ($item->variants_count) · {{ trans_choice('{1} 1 variant|[2,*] :count variants', $item->variants_count) }}@endif</span>
                            </td>
                            <td class="px-4 py-2 font-mono text-xs">{{ $item->sku }}</td>
                            <td class="px-4 py-2 font-mono text-xs">{{ $item->barcode }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ $cedis($item->base_price) }}</td>
                            <td class="px-4 py-2 text-right tabular-nums text-gray-500">{{ $cedis($item->cost_price) }}</td>
                            <td class="px-4 py-2">{{ $item->packs_count ?: '' }}</td>
                            <td class="px-4 py-2 text-right tabular-nums {{ ($stock[$item->id] ?? 0) <= 0 ? 'text-red-700' : '' }}">{{ rtrim(rtrim(number_format($stock[$item->id] ?? 0, 2, '.', ''), '0'), '.') }}</td>
                            <td class="px-4 py-2">
                                @if ($canToggleAvailability)
                                    <x-availability-switch :item="$item" :available="$available" />
                                @else
                                    {{ $available ? __('On') : __('Off') }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-10 text-center text-gray-500">
                            @if (request('q') || request('category'))
                                {{ __('No menu items match your search.') }}
                            @else
                                {{ __('No menu items yet.') }} @if ($canEditContent)<a href="{{ route('dashboard.products.import') }}" class="text-indigo-600 hover:underline">{{ __('Import your product list') }}</a>@endif
                            @endif
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $products->links() }}
    </div>
</x-app-layout>
