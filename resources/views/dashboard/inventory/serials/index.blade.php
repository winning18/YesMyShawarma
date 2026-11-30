{{-- A product's serials at this branch (R9), and adding those of units already on the shelf. --}}
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $product->name }}: {{ __('serial numbers') }}</h2>
        <p class="text-sm text-gray-500">{{ $branch->name }} · {{ trans_choice('{0} none in stock|{1} 1 in stock|[2,*] :count in stock', $inStock) }}</p>
    </x-slot>
    <div class="max-w-screen-2xl mx-auto py-8 px-4 lg:px-8 space-y-4">
        @include('dashboard.inventory.partials.flash')
        <form method="POST" action="{{ route('dashboard.inventory.serials.store', $product) }}" class="bg-white shadow rounded-lg p-4 space-y-2">
            @csrf
            <p class="text-sm text-gray-600">{{ __('Units already on the shelf from before serials were kept: scan each one\'s serial or IMEI here, once. Until then they can\'t be sold. (New deliveries are scanned when received.)') }}</p>
            <textarea name="serials" rows="5" placeholder="{{ __('One per line') }}" class="w-full rounded-md border-gray-300 text-sm font-mono"></textarea>
            <x-primary-button>{{ __('Add serials') }}</x-primary-button>
        </form>
        <div class="bg-white shadow rounded-lg divide-y divide-gray-100 text-sm">
            @forelse ($serials as $s)
                <div class="px-4 py-2 flex justify-between"><span class="font-mono">{{ $s->serial }}</span><span class="text-gray-600">{{ ['in_stock' => __('In stock'), 'in_transit' => __('In transit'), 'sold' => __('Sold'), 'written_off' => __('Written off')][$s->status] ?? $s->status }}</span></div>
            @empty
                <p class="px-4 py-8 text-center text-gray-500">{{ __('No serials recorded here yet.') }}</p>
            @endforelse
        </div>
        {{ $serials->links() }}
    </div>
</x-app-layout>
