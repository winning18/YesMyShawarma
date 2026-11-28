{{-- The pharmacy and shop till's buttons above the sale (R3): hold, held sales, return. --}}
<div class="flex flex-wrap gap-2 mb-3">
    @pharmacy
        @if ($payers->isNotEmpty())
            <button type="button" @click="openPayer()" class="px-3 py-1.5 border border-gray-300 text-xs font-semibold rounded-md hover:bg-gray-50">{{ __('Bill to NHIS / insurance') }}</button>
        @endif
    @endpharmacy
    <button type="button" @click="holdSale()" :disabled="lines.length === 0" class="px-3 py-1.5 border border-gray-300 text-xs font-semibold rounded-md hover:bg-gray-50 disabled:opacity-40">{{ __('Hold sale') }}</button>
    <button type="button" @click="openHeld()" class="px-3 py-1.5 border border-gray-300 text-xs font-semibold rounded-md hover:bg-gray-50">{{ __('Held sales') }}</button>
    <button type="button" @click="openReturn()" class="px-3 py-1.5 border border-gray-300 text-xs font-semibold rounded-md hover:bg-gray-50">{{ __('Return') }}</button>
</div>
{{-- Billed to NHIS or an insurer (R6): what the scheme pays, and what the patient pays now. --}}
<div x-show="payer" x-cloak class="mb-3 rounded-md border border-indigo-300 bg-indigo-50 px-3 py-2 text-sm text-indigo-900 space-y-1">
    <p class="font-semibold" x-text="(payer?.name ?? '') + ' · ' + (payer?.member_name ?? '') + ' · ' + (payer?.member_number ?? '')"></p>
    <p x-text="@js(__('Scheme pays')) + ' ' + formatMoney(Math.min(payer?.owes ?? 0, subtotal - displayedDiscount() + tax().added)) + ' · ' + @js(__('Patient pays now')) + ' ' + formatMoney(Math.max(0, subtotal - displayedDiscount() + tax().added - (payer?.owes ?? 0)))"></p>
    <p class="text-xs" x-show="lines.some(l => l.claim_amount === 0 && !l.is_free)">{{ __('Items the scheme doesn\'t cover are paid by the patient.') }}</p>
    <div class="flex gap-3 text-xs"><button type="button" @click="openPayer()" class="underline">{{ __('Change') }}</button><button type="button" @click="clearPayer()" class="underline">{{ __('Bill the patient instead') }}</button></div>
</div>

{{-- A pharmacy's restricted medicines (R5): approved by a manager before the sale is placed. --}}
<div x-show="pharmacy && pharmacy.needs_approval" x-cloak class="mb-3 rounded-md border px-3 py-2 text-sm"
    :class="pharmacy?.approved ? 'border-green-300 bg-green-50 text-green-800' : 'border-red-300 bg-red-50 text-red-800'">
    <template x-if="pharmacy?.approved">
        <p x-text="@js(__('Approved by')) + ' ' + pharmacy.approved_by + (pharmacy.needs_prescription ? ' · ' + @js(__('prescription recorded')) : '')"></p>
    </template>
    <template x-if="pharmacy && !pharmacy.approved">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p x-text="pharmacy.needs_prescription ? @js(__('Prescription-only medicine: record the prescription and have a manager approve.')) : @js(__('Pharmacy medicine: a manager approves before the sale.'))"></p>
            <button type="button" @click="openCheck()" class="px-3 py-1.5 bg-gray-800 text-white text-xs font-semibold rounded-md">{{ __('Approve') }}</button>
        </div>
    </template>
</div>
<p x-show="tillMessage" x-cloak class="mb-3 text-sm text-green-700 bg-green-50 rounded-md px-3 py-2" x-text="tillMessage"></p>
{{-- An exchange: what came back, set against the new sale. --}}
<div x-show="returnCredit > 0" x-cloak class="mb-3 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm">
    <p><span class="font-semibold">{{ __('Returned') }}</span> <span x-text="formatMoney(returnCredit)"></span></p>
    <p x-show="lines.length" x-text="(subtotal - displayedDiscount() + tax().added) >= returnCredit
        ? @js(__('Exchange: the customer pays')) + ' ' + formatMoney(subtotal - displayedDiscount() + tax().added - returnCredit) + ' ' + @js(__('more (record the full sale, then give back the return).'))
        : @js(__('Exchange: give the customer back')) + ' ' + formatMoney(returnCredit - (subtotal - displayedDiscount() + tax().added)) + '.'"></p>
    <button type="button" @click="returnCredit = 0" class="text-xs underline text-gray-600">{{ __('Done') }}</button>
</div>
