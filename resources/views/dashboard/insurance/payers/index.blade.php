{{-- Claims → Schemes (R6): NHIS and the insurers this pharmacy bills. --}}
<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Schemes') }}</h2>
            <a href="{{ route('dashboard.insurance.payers.create') }}" class="px-3 py-1.5 bg-gray-800 text-white text-sm font-semibold rounded-md hover:bg-gray-900">{{ __('Add scheme') }}</a>
        </div>
    </x-slot>
    <div class="max-w-screen-2xl mx-auto py-8 px-4 lg:px-8 space-y-4">
        @include('dashboard.inventory.partials.flash')
        <div class="bg-white shadow rounded-lg divide-y divide-gray-100">
            @forelse ($payers as $payer)
                <a href="{{ route('dashboard.insurance.payers.edit', $payer) }}" class="block px-4 py-3 hover:bg-gray-50 text-sm">
                    <span class="font-semibold text-gray-800">{{ $payer->name }}</span>
                    @unless ($payer->is_active)<span class="ml-1 text-xs px-2 py-0.5 rounded-md bg-gray-100 text-gray-500">{{ __('Not taken') }}</span>@endunless
                    <span class="block text-xs text-gray-500">{{ $payer->kind === 'nhis' ? 'NHIS' : __('Private insurer') }} · {{ trans_choice('{0} no prices yet|{1} 1 item covered|[2,*] :count items covered', $payer->prices_count) }}@if ($payer->copay() > 0) · {{ __(':n% co-pay', ['n' => $payer->copay()]) }}@endif</span>
                </a>
            @empty
                <p class="px-4 py-10 text-center text-sm text-gray-500">{{ __('No schemes yet. Add NHIS and the insurers you accept, then import each one\'s price list.') }}</p>
            @endforelse
        </div>
    </div>
</x-app-layout>
