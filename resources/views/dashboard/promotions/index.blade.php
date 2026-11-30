<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Promotions') }}</h2>
            <a href="{{ route('dashboard.promotions.create') }}" class="px-3 py-1.5 bg-gray-800 text-white text-sm font-semibold rounded-md hover:bg-gray-900">
                {{ __('Add promotion') }}
            </a>
        </div>
    </x-slot>

    <div class="max-w-screen-2xl mx-auto py-8 px-4 lg:px-8 space-y-6">
        @if (session('status'))
            <div class="rounded-md bg-green-50 text-green-700 text-sm px-4 py-2">{{ session('status') }}</div>
        @endif

        @forelse ($promotions as $promotion)
            @if ($loop->first)
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
            @endif

            {{-- Tiles like the till's (owner, 2026-11-28): the offer in big type where a product's photo would be. --}}
            <div class="bg-white border border-gray-200 rounded-lg p-3 flex flex-col gap-2 {{ $promotion->is_active ? '' : 'opacity-75' }}">
                <div class="aspect-[4/3] rounded-md bg-brand-gray-100 flex items-center justify-center text-center px-2">
                    <span class="text-2xl font-bold text-gray-800 leading-tight">
                        @switch($promotion->type)
                            @case('percentage') {{ __(':value% off', ['value' => $promotion->value]) }} @break
                            @case('fixed') {{ __('GH₵:amount off', ['amount' => number_format($promotion->value / 100, 2)]) }} @break
                            @case('buy_x_get_y_free') {{ __('Buy :buy get :free free', ['buy' => $promotion->buy_quantity, 'free' => $promotion->free_quantity]) }} @break
                        @endswitch
                    </span>
                </div>
                <p class="font-semibold text-gray-800 font-mono">
                    {{ $promotion->code }}
                    @unless ($promotion->is_active)
                        <span class="text-xs px-2 py-0.5 rounded-md bg-gray-100 text-gray-500 align-middle font-sans">{{ __('Inactive') }}</span>
                    @endunless
                    @if ($promotion->is_automatic)
                        <span class="text-xs px-2 py-0.5 rounded-md bg-green-100 text-green-700 align-middle font-sans">{{ __('Automatic') }}</span>
                    @endif
                </p>
                <p class="text-sm text-gray-500">{{ __(':count uses', ['count' => $promotion->redemptions_count]) }}</p>
                <a href="{{ route('dashboard.promotions.edit', $promotion) }}" class="mt-auto block text-center px-3 py-1.5 border border-gray-300 rounded-md text-sm font-semibold text-gray-700 hover:bg-gray-50">
                    {{ __('Edit') }}
                </a>
            </div>

            @if ($loop->last)
                </div>
            @endif
        @empty
            <div class="bg-white shadow rounded-lg p-6 text-center text-sm text-gray-500">{{ __('No promotions yet.') }}</div>
        @endforelse
    </div>
</x-app-layout>
