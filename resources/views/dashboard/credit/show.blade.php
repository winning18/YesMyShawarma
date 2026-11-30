{{-- A credit account (R10): its statement, payments, adjustments and settings. --}}
@php $money = fn (int $p) => ($p < 0 ? '-' : '').'GH₵'.number_format(abs($p) / 100, 2); @endphp
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $account->displayName() }}</h2>
        <p class="text-sm text-gray-500">{{ $account->customer?->name }} · {{ $account->customer?->phone }} · {{ __('owes :owes of a :limit limit', ['owes' => $money($account->balance), 'limit' => $money($account->credit_limit)]) }}@unless ($account->is_active) · {{ __('closed') }}@endunless</p>
    </x-slot>
    <div class="max-w-screen-2xl mx-auto py-8 px-4 lg:px-8 space-y-6">
        @include('dashboard.inventory.partials.flash')
        <div class="grid sm:grid-cols-2 gap-4">
            <form method="POST" action="{{ route('dashboard.credit.payment', $account) }}" class="bg-white shadow rounded-lg p-4 space-y-2">
                @csrf
                <h3 class="font-semibold text-gray-800">{{ __('Record a payment') }}</h3>
                <p class="text-xs text-gray-500">{{ __('For a bank transfer or cheque. Cash or MoMo paid at a till is taken at the POS, so it\'s in that till\'s cash-up.') }}</p>
                <div class="flex gap-2">
                    <x-text-input name="amount" type="number" step="0.01" min="0.01" class="w-32" placeholder="GH₵" required />
                    <select name="method" class="rounded-md border-gray-300 text-sm"><option value="bank">{{ __('Bank transfer') }}</option><option value="cheque">{{ __('Cheque') }}</option><option value="momo">MoMo</option><option value="cash">{{ __('Cash') }}</option></select>
                </div>
                <x-text-input name="reference" class="block w-full" placeholder="{{ __('Reference (optional)') }}" />
                <x-primary-button>{{ __('Record payment') }}</x-primary-button>
            </form>
            <form method="POST" action="{{ route('dashboard.credit.adjust', $account) }}" class="bg-white shadow rounded-lg p-4 space-y-2">
                @csrf
                <h3 class="font-semibold text-gray-800">{{ __('Adjust the balance') }}</h3>
                <p class="text-xs text-gray-500">{{ __('Plus to add to what they owe (e.g. an opening balance), minus to take off (e.g. written off).') }}</p>
                <x-text-input name="amount" type="number" step="0.01" class="w-32" placeholder="± GH₵" required />
                <x-text-input name="note" class="block w-full" placeholder="{{ __('Why (required)') }}" required />
                <button class="px-4 py-2 border border-gray-300 text-sm font-semibold rounded-md hover:bg-gray-50">{{ __('Adjust') }}</button>
            </form>
        </div>

        <section class="space-y-2">
            <form method="GET" class="flex flex-wrap items-end gap-3 text-sm">
                <h3 class="font-semibold text-gray-800 mr-auto">{{ __('Statement') }}</h3>
                <label>{{ __('From') }} <input type="date" name="from" value="{{ $from->format('Y-m-d') }}" class="block rounded-md border-gray-300 text-sm"></label>
                <label>{{ __('To') }} <input type="date" name="to" value="{{ $to->format('Y-m-d') }}" class="block rounded-md border-gray-300 text-sm"></label>
                <button class="px-3 py-2 bg-gray-800 text-white font-semibold rounded-md">{{ __('Show') }}</button>
                <a href="{{ route('dashboard.credit.show', [$account, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'print' => 1]) }}" target="_blank" class="px-3 py-2 border border-gray-300 font-semibold rounded-md">{{ __('Print') }}</a>
            </form>
            @include('dashboard.credit.partials.statement')
            @module('sms')
                @if ($account->customer?->phone)
                    <form method="POST" action="{{ route('dashboard.credit.sms', $account) }}">@csrf<button class="text-sm text-indigo-600 hover:underline">{{ __('Text them their balance') }}</button></form>
                @endif
            @endmodule
        </section>

        <form method="POST" action="{{ route('dashboard.credit.update', $account) }}" class="bg-white shadow rounded-lg p-4 grid sm:grid-cols-3 gap-3 items-end">
            @csrf @method('PUT')
            <div><x-input-label for="account_name" :value="__('Account name')" /><x-text-input id="account_name" name="account_name" class="mt-1 block w-full" :value="$account->account_name" /></div>
            <div><x-input-label for="credit_limit" :value="__('Credit limit (GH₵)')" /><x-text-input id="credit_limit" name="credit_limit" type="number" step="0.01" min="0" class="mt-1 block w-full" :value="number_format($account->credit_limit / 100, 2, '.', '')" /></div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" data-switch name="is_active" value="1" @checked($account->is_active) class="rounded border-gray-300"> {{ __('Open for sales on account') }}</label>
            <textarea name="notes" rows="2" class="sm:col-span-2 rounded-md border-gray-300 text-sm" placeholder="{{ __('Notes') }}">{{ $account->notes }}</textarea>
            <x-primary-button>{{ __('Save') }}</x-primary-button>
        </form>
        <a href="{{ route('dashboard.credit.index') }}" class="text-sm text-gray-600 hover:underline">{{ __('Back to accounts') }}</a>
    </div>
</x-app-layout>
