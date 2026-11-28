{{-- On account (R10): the customer's account, and a manager's PIN if the sale goes over its limit. --}}
<div x-show="paymentMethod === 'account'" x-cloak class="mt-3 space-y-2 rounded-md bg-indigo-50 border border-indigo-200 p-3 text-sm">
    <template x-if="!creditAccount">
        <div class="space-y-2">
            <input x-model="creditQuery" @input.debounce.250ms="searchCredit()" placeholder="{{ __('Find the account: name, company or phone') }}" class="w-full rounded-md border-gray-300 text-sm">
            <template x-for="a in creditResults" :key="a.id">
                <button type="button" @click="creditAccount = a; creditResults = []" class="block w-full text-left px-2 py-1 rounded hover:bg-white">
                    <span class="font-semibold" x-text="a.name"></span> <span class="text-xs text-gray-600" x-text="a.phone + ' · ' + @js(__('owes')) + ' ' + formatMoney(a.balance) + ' · ' + formatMoney(a.available) + ' ' + @js(__('left'))"></span>
                </button>
            </template>
        </div>
    </template>
    <template x-if="creditAccount">
        <div class="space-y-2">
            <p><span class="font-semibold" x-text="creditAccount.name"></span> · <span x-text="formatMoney(creditAccount.available) + ' ' + @js(__('left of')) + ' ' + formatMoney(creditAccount.limit)"></span> <button type="button" @click="creditAccount = null" class="text-xs underline">{{ __('Change') }}</button></p>
            <div x-show="creditOverLimit()" class="rounded bg-amber-50 border border-amber-300 p-2 space-y-1">
                <p class="text-amber-900">{{ __('This goes over their limit: a manager approves.') }}</p>
                <div class="grid grid-cols-2 gap-2">
                    <input x-model="creditStaffCode" placeholder="{{ __('Manager\'s Staff ID') }}" class="rounded-md border-gray-300 text-sm uppercase">
                    <input x-model="creditPin" type="password" inputmode="numeric" maxlength="6" placeholder="{{ __('PIN') }}" class="rounded-md border-gray-300 text-sm tracking-widest">
                </div>
            </div>
        </div>
    </template>
</div>
