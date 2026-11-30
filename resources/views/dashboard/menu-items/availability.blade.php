<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Item availability') }}</h2>
            <p class="text-sm text-gray-500">{{ $branch->name }}</p>
                <div class="mt-2"><x-branch-switcher /></div>
        </div>
    </x-slot>

    <div class="max-w-screen-2xl mx-auto py-8 px-4 lg:px-8 space-y-8" x-data="displayChoice('availability', @js($display))" x-bind:data-display="format">
        @if (session('status'))
            <div class="rounded-md bg-green-50 text-green-700 text-sm px-4 py-2">{{ session('status') }}</div>
        @endif

        <div class="flex justify-end"><x-display-choice /></div>

        <x-list-search :placeholder="__('Search by name')" :empty="__('No items match. Check the spelling, or search by category.')" class="space-y-8">
        @forelse ($categories as $group)
            <section class="space-y-3" data-search-group="{{ mb_strtolower($group['category']->name) }}">
                <h3 class="font-semibold text-gray-800">{{ $group['category']->name }}</h3>

                {{-- Large tiles, small tiles or a list (owner, 2026-11-30); each with the Available switch (2026-11-29). --}}
                <div class="grid"
                    x-cloak x-bind:class="format === 'large' ? 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6 gap-3' : (format === 'small' ? 'grid-cols-3 sm:grid-cols-4 lg:grid-cols-6 xl:grid-cols-8 2xl:grid-cols-10 gap-2' : 'grid-cols-1 lg:grid-cols-2 2xl:grid-cols-3 gap-2')">
                    @foreach ($group['items'] as $row)
                        @php $item = $row['item']; $pivot = $row['pivot']; $available = $pivot?->is_available ?? true; @endphp
                        <div data-search="{{ mb_strtolower($item->name) }}"
                            class="bg-white border border-gray-200 rounded-lg flex {{ $available ? '' : 'opacity-75' }}"
                            x-bind:class="format === 'list' ? 'flex-row items-center gap-3 p-2' : (format === 'small' ? 'flex-col gap-1.5 p-2' : 'flex-col gap-2 p-3')">
                            <x-product-image :item="$item" x-bind:class="format === 'list' ? 'w-12 h-12 shrink-0' : 'w-full'" />
                            <p class="font-semibold text-gray-800 truncate min-w-0" title="{{ $item->name }}"
                                x-bind:class="format === 'list' ? 'flex-1 text-sm' : (format === 'small' ? 'text-xs' : 'text-sm')">{{ $item->name }}</p>

                            <x-availability-switch :item="$item" :available="$available" :full="true"
                                x-bind:class="format === 'list' ? 'shrink-0 sm:w-44' : 'mt-auto'" />
                        </div>
                    @endforeach
                </div>
            </section>
        @empty
            <p class="text-sm text-gray-500">{{ __('No menu items yet.') }}</p>
        @endforelse
        </x-list-search>
    </div>
</x-app-layout>
