<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Item availability') }}</h2>
            <p class="text-sm text-gray-500">{{ $branch->name }}</p>
                <div class="mt-2"><x-branch-switcher /></div>
        </div>
    </x-slot>

    <div class="max-w-6xl mx-auto py-8 px-4 space-y-8">
        @if (session('status'))
            <div class="rounded-md bg-green-50 text-green-700 text-sm px-4 py-2">{{ session('status') }}</div>
        @endif

        <x-list-search :placeholder="__('Search by name')" :empty="__('No items match. Check the spelling, or search by category.')" class="space-y-8">
        @forelse ($categories as $group)
            <section class="space-y-3" data-search-group="{{ mb_strtolower($group['category']->name) }}">
                <h3 class="font-semibold text-gray-800">{{ $group['category']->name }}</h3>

                {{-- Tiles like the till's (owner, 2026-11-28): tap the button to switch between Available and Sold out. --}}
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
                    @foreach ($group['items'] as $row)
                        @php $item = $row['item']; $pivot = $row['pivot']; $available = $pivot?->is_available ?? true; @endphp
                        <div data-search="{{ mb_strtolower($item->name) }}" class="bg-white border border-gray-200 rounded-lg p-3 flex flex-col gap-2 {{ $available ? '' : 'opacity-75' }}">
                            <x-product-image :item="$item" class="w-full" />
                            <p class="text-sm font-semibold text-gray-800 truncate" title="{{ $item->name }}">{{ $item->name }}</p>

                            <form method="POST" action="{{ route('dashboard.menu-items.toggle-availability', $item) }}" class="mt-auto">
                                @csrf
                                <button
                                    type="submit"
                                    class="w-full text-xs font-semibold px-2 py-1.5 rounded-md {{ $available ? 'bg-green-50 text-green-700 hover:bg-green-100' : 'bg-red-50 text-red-700 hover:bg-red-100' }}"
                                >{{ $available ? __('Available') : __('Sold out') }}</button>
                            </form>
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
