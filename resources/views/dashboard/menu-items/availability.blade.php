<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Item availability') }}</h2>
            <p class="text-sm text-gray-500">{{ $branch->name }}</p>
                <div class="mt-2"><x-branch-switcher /></div>
        </div>
    </x-slot>

    <div class="max-w-screen-2xl mx-auto py-8 px-4 lg:px-8 space-y-8">
        @if (session('status'))
            <div class="rounded-md bg-green-50 text-green-700 text-sm px-4 py-2">{{ session('status') }}</div>
        @endif

        <x-list-search :placeholder="__('Search by name')" :empty="__('No items match. Check the spelling, or search by category.')" class="space-y-8">
        @forelse ($categories as $group)
            <section class="space-y-3" data-search-group="{{ mb_strtolower($group['category']->name) }}">
                <h3 class="font-semibold text-gray-800">{{ $group['category']->name }}</h3>

                {{-- Tiles like the till's (owner, 2026-11-28): an On/Off switch for Available (owner, 2026-11-29). --}}
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6 gap-3">
                    @foreach ($group['items'] as $row)
                        @php $item = $row['item']; $pivot = $row['pivot']; $available = $pivot?->is_available ?? true; @endphp
                        <div data-search="{{ mb_strtolower($item->name) }}" class="bg-white border border-gray-200 rounded-lg p-3 flex flex-col gap-2 {{ $available ? '' : 'opacity-75' }}">
                            <x-product-image :item="$item" class="w-full" />
                            <p class="text-sm font-semibold text-gray-800 truncate" title="{{ $item->name }}">{{ $item->name }}</p>

                            <x-availability-switch :item="$item" :available="$available" :full="true" class="mt-auto" />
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
