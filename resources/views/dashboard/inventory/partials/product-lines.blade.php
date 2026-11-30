{{--
    Products chosen for a purchase order or a transfer (R4): search, pick the
    product or one of its packs, a quantity (and a cost for buying). Posts
    lines[i][menu_item_id], [pack_id], [quantity] / [units], [unit_cost].
    $mode: 'buy' or 'send'.
--}}
@php $splitBranches = ($splitBranches ?? collect())->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->values(); @endphp
<div x-data="productLines(@js($mode), @js(route('dashboard.inventory.products')), @js($receiving ?? false), @js($splitBranches))" class="space-y-3">
    {{-- One delivery for several branches (owner, 2026-11-30): a quantity per branch, one receipt each. --}}
    @if (($receiving ?? false) && $splitBranches->count() > 1)
        <label class="flex items-start gap-2 text-sm">
            <input type="checkbox" data-switch name="split" value="1" x-model="split" class="mt-0.5 rounded border-gray-300">
            <span>{{ __('Split across branches') }}<span class="block text-xs text-gray-500">{{ __('For one delivery shared between branches: enter how many went to each. Each branch gets its own receipt; the batch and expiry date are the same for all.') }}</span></span>
        </label>
    @endif
    <div class="relative">
        <input type="search" x-model="query" @input.debounce.250ms="search()" @keydown.enter.prevent="pickFirst()" autocomplete="off"
            placeholder="{{ __('Search or scan a product to add') }}" class="w-full rounded-md border-gray-300 text-sm">
        <ul x-show="results.length" x-cloak class="absolute z-10 mt-1 w-full bg-white border border-gray-200 rounded-md shadow divide-y divide-gray-100 max-h-72 overflow-y-auto">
            <template x-for="p in results" :key="p.id">
                <li class="p-2 text-sm flex flex-wrap items-center gap-2">
                    <span class="flex-1 font-medium" x-text="p.name"></span>
                    <button type="button" @click="add(p, null)" class="px-2 py-1 border border-gray-300 rounded text-xs" x-text="p.unit"></button>
                    <template x-if="mode === 'buy'">
                        <template x-for="k in p.packs" :key="k.id">
                            <button type="button" @click="add(p, k)" class="px-2 py-1 border border-gray-300 rounded text-xs" x-text="k.name"></button>
                        </template>
                    </template>
                </li>
            </template>
        </ul>
    </div>

    <div class="overflow-x-auto" x-show="lines.length" x-cloak>
    <table class="w-full text-sm">
        <thead class="text-left text-gray-500"><tr>
            <th class="py-1 font-medium">{{ __('Product') }}</th>
            <th class="py-1 font-medium" x-text="mode === 'buy' ? @js(__('Quantity')) : @js(__('Units to send'))"></th>
            <th class="py-1 font-medium" x-show="mode === 'buy'">{{ __('Cost each (GH₵)') }}</th>
            <th></th>
        </tr></thead>
        {{-- One tbody per product: its row, then (when receiving) its batch and expiry date or serials on a full-width row, so the date box is always in view. --}}
        <template x-for="(line, i) in lines" :key="line.key">
            <tbody class="border-t border-gray-100">
                <tr>
                    <td class="py-2 pr-2">
                        <span x-text="line.label"></span><span x-show="line.medicine" class="inline-block align-middle ml-1 text-[11px] leading-4 font-semibold px-1.5 rounded bg-amber-100 text-amber-800" title="{{ __('Has expiry date: kept in batches with their expiry dates') }}">{{ __('Expiry') }}</span>
                        <input type="hidden" :name="`lines[${i}][menu_item_id]`" :value="line.menu_item_id">
                        <input type="hidden" :name="`lines[${i}][pack_id]`" :value="line.pack_id ?? ''">
                    </td>
                    <td class="py-2 pr-2">
                        <input x-show="!split" type="number" min="1" :required="!split" :disabled="split" x-model.number="line.quantity" :name="mode === 'buy' ? `lines[${i}][quantity]` : `lines[${i}][units]`" class="w-20 sm:w-24 rounded-md border-gray-300 text-sm">
                        <span x-show="split" class="text-sm tabular-nums" x-text="splitTotal(line)"></span>
                    </td>
                    <td class="py-2 pr-2" x-show="mode === 'buy'"><input type="number" min="0" step="0.01" :required="mode === 'buy'" x-model="line.unit_cost" :name="`lines[${i}][unit_cost]`" class="w-24 sm:w-28 rounded-md border-gray-300 text-sm"></td>
                    <td class="py-2 text-right"><button type="button" @click="lines.splice(i, 1)" class="text-xs text-red-600 hover:underline">{{ __('Remove') }}</button></td>
                </tr>
                <tr x-show="split">
                    <td colspan="4" class="pb-3 pr-2">
                        <div class="flex flex-wrap gap-3">
                            <template x-for="b in branches" :key="b.id">
                                <label class="block text-xs text-gray-600"><span x-text="b.name"></span>
                                    <input type="number" min="0" x-model.number="line.splits[b.id]" :name="`lines[${i}][split][${b.id}]`" :disabled="!split" class="block w-24 rounded-md border-gray-300 text-sm">
                                    <template x-if="line.serials && (line.splits[b.id] || 0) > 0">
                                        <textarea :name="`lines[${i}][serials_by][${b.id}]`" rows="2" :placeholder="@js(__('Serials for this branch, one per line'))" class="mt-1 block w-48 rounded-md border-gray-300 text-xs font-mono"></textarea>
                                    </template>
                                </label>
                            </template>
                        </div>
                    </td>
                </tr>
                <tr x-show="receiving && (line.medicine || (line.serials && !split))">
                    <td colspan="4" class="pb-3 pr-2">
                        <template x-if="receiving && line.serials && !split">
                            <label class="block text-xs text-gray-600">{{ __('Serial or IMEI of each unit, one per line') }}
                                <textarea :name="`lines[${i}][serials]`" rows="3" required class="block w-full max-w-sm rounded-md border-gray-300 text-xs font-mono"></textarea>
                            </label>
                        </template>
                        <template x-if="receiving && line.medicine">
                            <span class="flex flex-wrap gap-3">
                                <label class="block text-xs text-gray-600">{{ __('Batch no.') }}
                                    <input :name="`lines[${i}][batch_number]`" maxlength="60" class="block w-32 rounded-md border-gray-300 text-sm">
                                </label>
                                <label class="block text-xs font-semibold text-amber-800">{{ __('Expiry date') }} <span class="text-red-600">*</span>
                                    <input type="date" :name="`lines[${i}][expiry_date]`" required class="block w-44 rounded-md border-gray-300 text-sm font-normal text-gray-900">
                                </label>
                            </span>
                        </template>
                    </td>
                </tr>
            </tbody>
        </template>
        <tfoot x-show="mode === 'buy'"><tr class="border-t border-gray-200 font-semibold"><td class="py-2">{{ __('Total') }}</td><td></td><td class="py-2" x-text="'GH₵' + total().toFixed(2)"></td><td></td></tr></tfoot>
    </table>
    </div>
    <p x-show="!lines.length" class="text-sm text-gray-500">{{ __('No products added yet.') }}</p>
</div>

@once
<script>
    function productLines(mode, url, receiving, branches) {
        return {
            mode, receiving, branches: branches || [], split: false, query: '', results: [], lines: [], next: 1,
            splitTotal(line) { return Object.values(line.splits).reduce((s, q) => s + (parseInt(q) || 0), 0); },
            async search() {
                const q = this.query.trim();
                if (!q) { this.results = []; return; }
                const r = await fetch(url + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
                this.results = r.ok ? (await r.json()).products : [];
            },
            pickFirst() { if (this.results.length === 1) this.add(this.results[0], null); },
            add(p, pack) {
                const cost = pack ? pack.cost : p.cost;
                this.lines.push({ key: this.next++, medicine: p.medicine, serials: p.serials, menu_item_id: p.id, pack_id: pack ? pack.id : null, splits: {}, label: p.name + (pack ? ' (' + pack.name + ')' : ' (' + p.unit + ')'), quantity: 1, unit_cost: cost === null ? '' : (cost / 100).toFixed(2) });
                this.query = ''; this.results = [];
            },
            total() { return this.lines.reduce((s, l) => s + (parseFloat(l.unit_cost) || 0) * (this.split ? this.splitTotal(l) : (l.quantity || 0)), 0); },
        };
    }
</script>
@endonce
