{{-- Open a credit account (R10). --}}
<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Open an account') }}</h2></x-slot>
    <div class="max-w-screen-2xl mx-auto py-8 px-4 lg:px-8">
        <form method="POST" action="{{ route('dashboard.credit.store') }}" class="bg-white shadow rounded-lg p-6 space-y-4 form-cols">
            @csrf
            @foreach (['phone' => [__('Customer\'s phone'), true, '024-123-4567'], 'name' => [__('Customer\'s name'), true, ''], 'account_name' => [__('Company or account name (optional)'), false, __('e.g. Mensah Builders Ltd')]] as $field => [$label, $required, $hint])
                <div>
                    <x-input-label :for="$field" :value="$label" :required="$required" />
                    <x-text-input :id="$field" :name="$field" class="mt-1 block w-full" :value="old($field)" :required="$required" placeholder="{{ $hint }}" />
                    <x-input-error class="mt-2" :messages="$errors->get($field)" />
                </div>
            @endforeach
            <div>
                <x-input-label for="credit_limit" :value="__('Credit limit (GH₵)')" required />
                <x-text-input id="credit_limit" name="credit_limit" type="number" step="0.01" min="0" class="mt-1 w-40" :value="old('credit_limit')" required />
                <p class="text-xs text-gray-500 mt-1">{{ __('The most they may owe. Going over it needs a manager\'s PIN at the till.') }}</p>
                <x-input-error class="mt-2" :messages="$errors->get('credit_limit')" />
            </div>
            <div>
                <x-input-label for="notes" :value="__('Notes (optional)')" />
                <textarea id="notes" name="notes" rows="2" class="mt-1 block w-full rounded-md border-gray-300 text-sm" placeholder="{{ __('e.g. Pays at month end') }}">{{ old('notes') }}</textarea>
            </div>
            <x-primary-button>{{ __('Open account') }}</x-primary-button>
        </form>
    </div>
</x-app-layout>
