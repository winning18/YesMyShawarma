{{-- Taking a customer's account payment into this till (R10). --}}
<button type="button" @click="creditPayOpen = true; creditPayMessage = null; creditPayError = null" class="mt-3 text-xs text-indigo-600 hover:underline">{{ __('Take an account payment') }}</button>
<div x-show="creditPayOpen" x-cloak class="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50" @keydown.escape.window="creditPayOpen = false">
    <div class="bg-white rounded-lg shadow-xl w-full max-w-md p-5 space-y-3 text-sm" @click.outside="creditPayOpen = false">
        <h3 class="font-semibold text-gray-800">{{ __('Account payment') }}</h3>
        <template x-if="!creditPayAccount">
            <div class="space-y-2">
                <input x-model="creditQuery" @input.debounce.250ms="searchCredit()" placeholder="{{ __('Find the account: name, company or phone') }}" class="w-full rounded-md border-gray-300 text-sm">
                <template x-for="a in creditResults" :key="a.id">
                    <button type="button" @click="creditPayAccount = a; creditResults = []" class="block w-full text-left px-2 py-1 rounded hover:bg-gray-50"><span class="font-semibold" x-text="a.name"></span> <span class="text-xs text-gray-600" x-text="@js(__('owes')) + ' ' + formatMoney(a.balance)"></span></button>
                </template>
            </div>
        </template>
        <template x-if="creditPayAccount">
            <div class="space-y-2">
                <p><span class="font-semibold" x-text="creditPayAccount.name"></span> · <span x-text="@js(__('owes')) + ' ' + formatMoney(creditPayAccount.balance)"></span></p>
                <div class="flex gap-2">
                    <input x-model="creditPayAmount" type="number" step="0.01" min="0.01" placeholder="GH₵" class="w-32 rounded-md border-gray-300 text-sm">
                    <label class="flex items-center gap-1"><input type="radio" x-model="creditPayMethod" value="cash"> {{ __('Cash') }}</label>
                    <label class="flex items-center gap-1"><input type="radio" x-model="creditPayMethod" value="momo"> MoMo</label>
                </div>
                <input x-show="creditPayMethod === 'momo'" x-model="creditPayReference" placeholder="{{ __('MoMo transaction ID') }}" class="w-full rounded-md border-gray-300 text-sm">
            </div>
        </template>
        <p x-show="creditPayError" class="text-red-600" x-text="creditPayError"></p>
        <p x-show="creditPayMessage" class="text-green-700" x-text="creditPayMessage"></p>
        <div class="flex justify-end gap-2">
            <button type="button" @click="creditPayOpen = false; creditPayAccount = null" class="px-3 py-2 text-gray-600">{{ __('Close') }}</button>
            <button type="button" x-show="creditPayAccount && !creditPayMessage" @click="takeCreditPayment()" class="px-3 py-2 bg-gray-800 text-white font-semibold rounded-md">{{ __('Record payment') }}</button>
        </div>
    </div>
</div>
