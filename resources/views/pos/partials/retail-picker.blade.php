{{--
    The pharmacy and shop till's left side (R3, 2026-11-27): one box for a
    barcode scanner (it types the code and Enter) or a name or code typed by
    hand; matches below, each with its packs (RetailPosController).
--}}
<div class="space-y-4">
    <form @submit.prevent="scanOrPick()" class="space-y-1">
        <label for="pos-scan" class="block text-xs font-medium text-gray-500">{{ __('Scan a barcode, or type a name or product code') }}</label>
        <input id="pos-scan" x-ref="scan" x-model="query" @input.debounce.250ms="searchProducts()" type="search" autocomplete="off" autofocus
            class="w-full rounded-md text-base" :class="scanError ? 'border-red-600 ring-1 ring-red-600' : 'border-gray-300'">
        <p x-show="scanError" x-cloak class="text-sm text-red-600" x-text="scanError"></p>
        <p x-show="scanAdded" x-cloak class="text-sm text-green-700" x-text="scanAdded"></p>
        <p x-show="stockWarning" x-cloak class="text-sm text-amber-800 bg-amber-50 rounded px-2 py-1" x-text="stockWarning"></p>
    </form>

    <ul class="divide-y divide-gray-100 bg-white rounded-lg border border-gray-200" x-show="results.length" x-cloak>
        <template x-for="product in results" :key="product.id">
            <li class="p-3 flex flex-wrap items-center gap-3">
                <div class="flex-1 min-w-[10rem]">
                    <p class="text-sm font-semibold text-gray-800"><span x-text="product.name"></span><span x-show="product.expiry" class="inline-block align-middle ml-1 text-[11px] leading-4 font-semibold px-1.5 rounded bg-amber-100 text-amber-800" title="{{ __('Has expiry date: kept in batches with their expiry dates') }}">{{ __('Expiry') }}</span></p>
                    <p class="text-xs text-gray-500"><span class="font-mono" x-text="product.sku"></span> · <span x-text="formatMoney(product.price) + (product.unit ? ' / ' + product.unit : '')"></span>
                        · <span :class="product.stock > 0 ? 'text-gray-500' : 'text-red-600 font-semibold'" x-text="@js(__('In stock:')) + ' ' + product.stock"></span></p>
                </div>
                <span x-show="product.serials" class="text-xs text-amber-800">{{ __('Scan the serial or IMEI on the unit') }}</span>
                <input type="number" min="1" x-model.number="product.qty" x-show="!product.by_weight && !product.serials" class="w-20 rounded-md border-gray-300 text-sm" aria-label="{{ __('Quantity') }}">
                {{-- Sold by weight (R8): the weight in kg; a scale label scans straight in. --}}
                <label x-show="product.by_weight" class="flex items-center gap-1 text-xs text-gray-600"><input type="number" min="0.001" step="0.001" x-model="product.kg" placeholder="0.000" class="w-24 rounded-md border-gray-300 text-sm"> kg</label>
                {{-- Sizes and colours (R7): a button per variant, with its stock. --}}
                <template x-for="v in product.variants" :key="v.id">
                    <button type="button" @click="addProduct({ ...product, id: v.id, name: product.name + ' — ' + v.label }, null)" class="px-3 py-1.5 border border-gray-300 text-xs font-semibold rounded-md hover:bg-gray-50"
                        :class="v.stock > 0 ? '' : 'text-red-700'" x-text="v.label + ' (' + v.stock + ')'"></button>
                </template>
                <button type="button" x-show="!product.variants.length && !product.serials" @click="addProduct(product, null)" class="px-3 py-1.5 bg-gray-800 text-white text-xs font-semibold rounded-md hover:bg-gray-900"
                    x-text="product.packs.length ? (product.unit || @js(__('Single'))) : @js(__('Add'))"></button>
                <template x-for="pack in product.packs" :key="pack.id">
                    <button type="button" @click="addProduct(product, pack)" class="px-3 py-1.5 border border-gray-300 text-xs font-semibold rounded-md hover:bg-gray-50"
                        x-text="pack.name + ' ' + formatMoney(pack.price)"></button>
                </template>
            </li>
        </template>
    </ul>
    <p x-show="query.trim() && !results.length && !searching && !scanError" x-cloak class="text-sm text-gray-500">{{ __('No products match. Check the spelling, or scan the barcode.') }}</p>
</div>
