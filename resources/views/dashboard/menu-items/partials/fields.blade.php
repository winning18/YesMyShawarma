@php
    $menuItem = $menuItem ?? null;
    $assignedOptionGroupIds = $assignedOptionGroupIds ?? [];
    $value = fn (string $field, $default = null) => old($field, $menuItem?->{$field} ?? $default);
@endphp

<div>
    <x-input-label for="category_id" :value="__('Category')" required />
    <select id="category_id" name="category_id" class="mt-1 block w-full rounded-md border-gray-300" required>
        @foreach ($categories as $category)
            <option value="{{ $category->id }}" @selected(old('category_id', $menuItem?->category_id) == $category->id)>{{ $category->name }}</option>
        @endforeach
    </select>
    <x-input-error class="mt-2" :messages="$errors->get('category_id')" />
</div>

<div>
    <x-input-label for="name" :value="__('Name')" required />
    <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="$value('name')" required autofocus />
    <x-input-error class="mt-2" :messages="$errors->get('name')" />
</div>

@isset($menuItem)
    <div>
        <x-input-label for="slug" :value="__('Slug')" required />
        <x-text-input id="slug" name="slug" type="text" class="mt-1 block w-full" :value="$value('slug')" required />
        <x-input-error class="mt-2" :messages="$errors->get('slug')" />
    </div>
@endisset

<div>
    <x-input-label for="description" :value="__('Description (optional)')" />
    <textarea id="description" name="description" rows="3" class="mt-1 block w-full rounded-md border-gray-300">{{ $value('description') }}</textarea>
    <x-input-error class="mt-2" :messages="$errors->get('description')" />
</div>

<div>
    <x-input-label for="base_price" :value="__('Base price (GH₵)')" required />
    <x-text-input
        id="base_price" name="base_price" type="number" step="0.01" min="0.01" class="mt-1 block w-full"
        :value="old('base_price', $menuItem ? number_format($menuItem->base_price / 100, 2, '.', '') : '')" required
    />
    <x-input-error class="mt-2" :messages="$errors->get('base_price')" />
</div>

{{-- The website price, when it differs from the shop's (owner, 2026-11-30). With branch prices on, each branch's is set under Prices at each branch. --}}
@module('website')
<div>
    <x-input-label for="online_price" :value="__('Online price (GH₵, optional)')" />
    <x-text-input id="online_price" name="online_price" type="number" step="0.01" min="0.01" class="mt-1 block w-full"
        :value="old('online_price', $menuItem && $menuItem->getRawOriginal('online_price') !== null ? number_format($menuItem->getRawOriginal('online_price') / 100, 2, '.', '') : '')" />
    <p class="text-xs text-gray-500 mt-1">{{ __('What it costs on your website. Leave blank to charge the same as in the shop.') }}</p>
    <x-input-error class="mt-2" :messages="$errors->get('online_price')" />
</div>
@endmodule

{{-- A pharmacy's or shop's product fields (R2, ProductCatalogService). --}}
@unlessrestaurant
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <x-input-label for="sku" :value="__('Product code (SKU, optional)')" />
            <x-text-input id="sku" name="sku" type="text" maxlength="64" class="mt-1 block w-full font-mono" :value="$value('sku')" />
            <p class="text-xs text-gray-500 mt-1">{{ __('Leave blank and one is made, e.g. P-00042.') }}</p>
            <x-input-error class="mt-2" :messages="$errors->get('sku')" />
        </div>
        <div>
            <x-input-label for="barcode" :value="__('Barcode (optional)')" />
            <x-text-input id="barcode" name="barcode" type="text" maxlength="64" inputmode="numeric" class="mt-1 block w-full font-mono" :value="$value('barcode')" />
            <p class="text-xs text-gray-500 mt-1">{{ __('Click here and scan the item, or type the number under the bars.') }}</p>
            <x-input-error class="mt-2" :messages="$errors->get('barcode')" />
        </div>
        <div>
            <x-input-label for="unit_name" :value="__('Sold by (optional)')" />
            <x-text-input id="unit_name" name="unit_name" type="text" maxlength="30" class="mt-1 block w-full" :value="$value('unit_name')" placeholder="{{ __('e.g. tablet, piece, bottle') }}" />
            <x-input-error class="mt-2" :messages="$errors->get('unit_name')" />
        </div>
        <div>
            <x-input-label for="cost_price" :value="__('Cost price, per unit (GH₵, optional)')" />
            <x-text-input id="cost_price" name="cost_price" type="number" step="0.01" min="0" class="mt-1 block w-full"
                :value="old('cost_price', $menuItem && $menuItem->cost_price !== null ? number_format($menuItem->cost_price / 100, 2, '.', '') : '')" />
            <p class="text-xs text-gray-500 mt-1">{{ __('What you pay for it. Used for profit; customers never see it.') }}</p>
            <x-input-error class="mt-2" :messages="$errors->get('cost_price')" />
        </div>
    </div>

    {{-- Where a new product is sold (owner, 2026-11-30): every branch ticked to start; an unticked one has it switched off. --}}
    @unless ($menuItem)
        @php $allBranches = \App\Models\Branch::orderBy('name')->get(['id', 'name']); @endphp
        @if ($allBranches->count() > 1)
            <fieldset class="border-t border-gray-100 pt-4">
                <legend class="text-sm font-medium text-gray-700">{{ __('Sold at') }}</legend>
                <p class="text-xs text-gray-500">{{ __('Untick a branch that won\'t sell it. You can switch it on there later under Item availability.') }}</p>
                <div class="mt-2 flex flex-wrap gap-x-5 gap-y-2">
                    @foreach ($allBranches as $b)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="branch_ids[]" value="{{ $b->id }}" @checked(in_array($b->id, array_map('intval', old('branch_ids', $allBranches->pluck('id')->all())), true)) class="rounded border-gray-300"> {{ $b->name }}</label>
                    @endforeach
                </div>
                <input type="hidden" name="branch_ids_shown" value="1">
                <x-input-error class="mt-2" :messages="$errors->get('branch_ids')" />
            </fieldset>
        @endif
    @endunless

    {{-- Stock: the low-stock level for a new product (owner, 2026-11-30: never left at 0 by accident) and expiry dates. --}}
    <div class="border-t border-gray-100 pt-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
        @unless ($menuItem)
            <div>
                <x-input-label for="low_stock_threshold" :value="__('Low-stock level')" required />
                <x-text-input id="low_stock_threshold" name="low_stock_threshold" type="number" min="0" step="any" class="mt-1 w-32" :value="old('low_stock_threshold')" required />
                <p class="text-xs text-gray-500 mt-1">{{ __('Warn when stock falls below this many, in the unit it\'s sold by. Set for every branch; change one branch\'s under Stock → Stock levels. 0 means never warn.') }}</p>
                <x-input-error class="mt-2" :messages="$errors->get('low_stock_threshold')" />
            </div>
        @endunless
        <label class="flex items-start gap-2 text-sm">
            <input type="hidden" name="has_expiry" value="0">
            <input type="checkbox" data-switch name="has_expiry" value="1" @checked(old('has_expiry', $menuItem?->has_expiry)) class="mt-0.5 rounded border-gray-300">
            <span>{{ __('Has expiry date') }}<span class="block text-xs text-gray-500">{{ __('Kept in batches with their expiry dates: the one expiring first sells first, expired stock can\'t be sold, and you\'re warned before it expires.') }}@pharmacy {{ __('Medicines always have one.') }}@endpharmacy</span></span>
        </label>
    </div>

    {{-- Sold by weight (R8). --}}
    @module('weighed_items')
        <div class="border-t border-gray-100 pt-4 grid grid-cols-1 sm:grid-cols-2 gap-4" x-data="{ byWeight: @js((bool) old('sold_by_weight', $menuItem?->sold_by_weight)) }">
            <label class="flex items-start gap-2 text-sm sm:col-span-2">
                <input type="hidden" name="sold_by_weight" value="0">
                <input type="checkbox" data-switch name="sold_by_weight" value="1" x-model="byWeight" class="mt-0.5 rounded border-gray-300">
                <span>{{ __('Sold by weight') }}<span class="block text-xs text-gray-500">{{ __('The price above is then per kg, stock is kept in kg, and the till takes a weight or a scale label.') }}</span></span>
            </label>
            <div x-show="byWeight">
                <x-input-label for="scale_code" :value="__('Scale code (PLU)')" />
                <x-text-input id="scale_code" name="scale_code" inputmode="numeric" maxlength="5" class="mt-1 block w-full font-mono" :value="$value('scale_code')" placeholder="{{ __('e.g. 1234') }}" />
                <p class="text-xs text-gray-500 mt-1">{{ __('The number this product has on your label scale, so its labels scan straight in.') }}</p>
                <x-input-error class="mt-2" :messages="$errors->get('scale_code')" />
            </div>
        </div>
    @endmodule

    {{-- Serial numbers and warranty (R9). --}}
    @module('serials')
        <div class="border-t border-gray-100 pt-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
            <label class="flex items-start gap-2 text-sm">
                <input type="hidden" name="tracks_serials" value="0">
                <input type="checkbox" data-switch name="tracks_serials" value="1" @checked(old('tracks_serials', $menuItem?->tracks_serials)) class="mt-0.5 rounded border-gray-300">
                <span>{{ __('Has serial numbers (IMEI)') }}<span class="block text-xs text-gray-500">{{ __('Each unit\'s serial is scanned when it arrives and when it\'s sold.') }}</span></span>
            </label>
            <div>
                <x-input-label for="warranty_months" :value="__('Warranty (months, optional)')" />
                <x-text-input id="warranty_months" name="warranty_months" type="number" min="0" max="120" class="mt-1 w-28" :value="$value('warranty_months')" />
                <p class="text-xs text-gray-500 mt-1">{{ __('From the day it\'s sold; printed on the receipt.') }}</p>
            </div>
        </div>
    @endmodule

    {{-- A pharmacy's medicine details (R5). --}}
    @pharmacy
        <div class="border-t border-gray-100 pt-4 space-y-4">
            <div>
                <x-input-label for="medicine_class" :value="__('Medicine class')" />
                <select id="medicine_class" name="medicine_class" class="mt-1 block w-full rounded-md border-gray-300">
                    <option value="">{{ __('Not a medicine') }}</option>
                    @foreach (\App\Models\MenuItem::MEDICINE_CLASSES as $key => $label)
                        <option value="{{ $key }}" @selected(old('medicine_class', $menuItem?->medicine_class) === $key)>{{ __($label) }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-gray-500 mt-1">{{ __('A medicine always has an expiry date. Pharmacy medicines need a manager\'s approval at the till; Prescription only and Controlled need a prescription too.') }}</p>
                <x-input-error class="mt-2" :messages="$errors->get('medicine_class')" />
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                @foreach (['generic_name' => [__('Generic name'), __('e.g. Paracetamol')], 'strength' => [__('Strength'), __('e.g. 500mg, 125mg/5ml')], 'dosage_form' => [__('Form'), __('e.g. Tablet, Syrup, Capsule')], 'fda_number' => [__('FDA Ghana registration no.'), '']] as $field => [$label, $hint])
                    <div>
                        <x-input-label :for="$field" :value="$label" />
                        <x-text-input :id="$field" :name="$field" type="text" class="mt-1 block w-full" :value="$value($field)" placeholder="{{ $hint }}" />
                        <x-input-error class="mt-2" :messages="$errors->get($field)" />
                    </div>
                @endforeach
            </div>
        </div>
    @endpharmacy
@endrestaurant

<div>
    <x-input-label for="sort_order" :value="__('Sort order')" />
    <x-text-input id="sort_order" name="sort_order" type="number" min="0" class="mt-1 block w-full" :value="$value('sort_order', 0)" />
    <x-input-error class="mt-2" :messages="$errors->get('sort_order')" />
</div>

<div>
    <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" data-switch name="is_active" value="1" @checked(old('is_active', $menuItem?->is_active ?? true)) class="rounded border-gray-300">
        {{ __('Active') }}
    </label>
</div>

@if ($optionGroups->isNotEmpty() && app(\App\Services\Settings\BusinessType::class)->isRestaurant())
    <div>
        <x-input-label :value="__('Option groups')" />
        <div class="mt-1 space-y-1">
            @foreach ($optionGroups as $group)
                <label class="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox" name="option_group_ids[]" value="{{ $group->id }}"
                        @checked(in_array($group->id, old('option_group_ids', $assignedOptionGroupIds)))
                        class="rounded border-gray-300"
                    >
                    {{ $group->name }}
                </label>
            @endforeach
        </div>
        <x-input-error class="mt-2" :messages="$errors->get('option_group_ids')" />
    </div>
@endif
