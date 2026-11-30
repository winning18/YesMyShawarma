<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Menu') }}</h2>
                <p class="text-sm text-gray-500">{{ $branch->name }}</p>
                <div class="mt-2"><x-branch-switcher /></div>
            </div>
            @can('menu.edit_content')
                <a href="{{ route('dashboard.menu-items.create') }}" class="px-3 py-1.5 bg-gray-800 text-white text-sm font-semibold rounded-md hover:bg-gray-900">
                    {{ __('Add item') }}
                </a>
            @endcan
        </div>
    </x-slot>

    <div class="max-w-screen-2xl mx-auto py-8 px-4 lg:px-8 space-y-8" x-data="displayChoice('products', @js($display))" x-bind:data-display="format">
        @if (session('status'))
            <div class="rounded-md bg-green-50 text-green-700 text-sm px-4 py-2">{{ session('status') }}</div>
        @endif

        <div class="flex justify-end"><x-display-choice /></div>

        <x-list-search :placeholder="__('Search the menu by name')" :empty="__('No items match. Check the spelling, or search by category.')" class="space-y-8">
        @forelse ($categories as $group)
            <section class="space-y-4" data-search-group="{{ mb_strtolower($group['category']->name) }}">
                <h3 class="font-semibold text-gray-800">{{ $group['category']->name }}</h3>

                {{-- Large tiles (today's cards), small tiles or a list (owner, 2026-11-30). --}}
                <div class="grid"
                    x-cloak x-bind:class="format === 'large' ? 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4' : (format === 'small' ? 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 xl:grid-cols-6 2xl:grid-cols-8 gap-3' : 'grid-cols-1 gap-2')">
                    @foreach ($group['items'] as $row)
                        @php $item = $row['item']; $pivot = $row['pivot']; @endphp
                        <div data-search="{{ mb_strtolower($item->name.' '.$item->description) }}"
                            class="bg-white shadow rounded-lg flex"
                            x-bind:class="format === 'list' ? 'flex-row items-center gap-3 p-3' : (format === 'small' ? 'flex-col gap-2 p-3' : 'flex-col gap-3 p-4')">
                            <x-product-image :item="$item" class="rounded-md" x-bind:class="format === 'list' ? 'w-14 h-14 shrink-0' : 'w-full'" />

                            <div class="flex-1 min-w-0" x-bind:class="format === 'list' ? 'flex flex-wrap items-center justify-between gap-x-4 gap-y-2' : 'space-y-3'">
                                <div class="min-w-0">
                                    <p class="font-semibold text-gray-800" x-bind:class="format === 'small' ? 'text-sm truncate' : ''" title="{{ $item->name }}">
                                        {{ $item->name }}
                                        @unless ($item->is_active)
                                            <span class="text-xs px-2 py-0.5 rounded-md bg-gray-100 text-gray-500 align-middle">{{ __('Inactive') }}</span>
                                        @endunless
                                    </p>
                                    @if ($item->description)
                                        <p class="text-sm text-gray-500" x-show="format === 'large'">{{ Str::limit($item->description, 60) }}</p>
                                    @endif
                                    <p class="text-sm text-gray-500">
                                        <span x-show="format !== 'small'">{{ __('Base price') }}: </span>GH₵{{ number_format($item->base_price / 100, 2) }}
                                    </p>
                                </div>

                                <div class="flex items-center gap-3" x-bind:class="format === 'small' ? 'flex-wrap' : ''">
                                    @if ($canToggleAvailability)
                                        <x-availability-switch :item="$item" :available="$pivot?->is_available ?? true" />
                                    @endif

                                    @can('menu.edit_content')
                                        <a href="{{ route('dashboard.menu-items.edit', $item) }}" class="text-sm text-gray-600 hover:underline">
                                            {{ __('Edit') }}
                                        </a>
                                    @endcan
                                </div>
                            </div>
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
