{{--
    Prices at each branch (owner, 2026-11-30, GAP 16; BranchPriceController):
    with branch prices on, owners and general managers (theirs) set a
    branch's own shop and online price for the product and each pack. Blank
    means the usual price. A product with sizes or colours isn't sold itself:
    each size or colour has its own.
--}}
@php
    $prices = app(\App\Services\Menu\BranchPriceService::class);
    $context = app(\App\Services\Branches\BranchContext::class);
    $me = auth()->user();
    $mine = $context->hasRoleAtAnyBranch($me, 'owner')
        ? \App\Models\Branch::orderBy('name')->get(['id', 'name'])
        : \App\Models\Branch::whereIn('id', $context->branchIdsForRole($me, 'general_manager'))->orderBy('name')->get(['id', 'name']);
@endphp
@if ($prices->enabled() && $mine->isNotEmpty() && ! ($menuItem->hasVariants() && $menuItem->variants()->exists()))
    @php
        $rows = $prices->rowsFor($menuItem);
        $packs = $menuItem->packs()->get();
        $cedis = fn (?int $p) => $p === null ? '' : number_format($p / 100, 2, '.', '');
        $online = app(\App\Services\Modules\ModuleService::class)->enabled(\App\Services\Modules\ModuleService::WEBSITE);
        $targets = collect([['item', __('One :unit', ['unit' => $menuItem->unit_name ?: __('item')]), $menuItem->getRawOriginal('base_price'), $menuItem->getRawOriginal('online_price')]])
            ->merge($packs->map(fn ($p) => [$p->id, $p->name, $p->getRawOriginal('price'), $p->getRawOriginal('online_price')]));
    @endphp
    <div id="branch-prices" class="bg-white shadow rounded-lg p-6 space-y-4">
        <div>
            <h3 class="font-semibold text-gray-800">{{ __('Prices at each branch') }}</h3>
            <p class="text-xs text-gray-500 mt-1">{{ __('Leave a box blank to use the usual price (shown faintly). A change reaches open sales at once: the till shows it before payment.') }}</p>
        </div>
        <form method="POST" action="{{ route('dashboard.menu-items.branch-prices.update', $menuItem) }}" class="space-y-3">
            @csrf
            @method('PUT')
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-gray-500 border-b border-gray-100"><tr>
                        <th class="py-2 pr-3 font-medium">{{ __('Branch') }}</th>
                        <th class="py-2 pr-3 font-medium">{{ __('Sold as') }}</th>
                        <th class="py-2 pr-3 font-medium">{{ __('Shop price (GH₵)') }}</th>
                        @if ($online)<th class="py-2 font-medium">{{ __('Online price (GH₵)') }}</th>@endif
                    </tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($mine as $branch)
                            @foreach ($targets as $t => [$key, $label, $usual, $usualOnline])
                                @php $row = $rows[$branch->id.'|'.($key === 'item' ? '' : $key)] ?? null; $f = "prices.{$branch->id}.{$key}"; @endphp
                                <tr>
                                    <td class="py-2 pr-3 whitespace-nowrap {{ $t === 0 ? 'font-semibold text-gray-800' : 'text-transparent' }}">{{ $branch->name }}</td>
                                    <td class="py-2 pr-3 whitespace-nowrap text-gray-600">{{ $label }}</td>
                                    <td class="py-2 pr-3">
                                        <input name="prices[{{ $branch->id }}][{{ $key }}][price]" type="number" step="0.01" min="0.01" value="{{ old("$f.price", $cedis($row?->price)) }}" placeholder="{{ $cedis($usual) }}" aria-label="{{ __(':branch shop price for :what', ['branch' => $branch->name, 'what' => $label]) }}" class="w-28 rounded-md text-sm {{ $errors->has("$f.price") ? 'border-red-600 ring-1 ring-red-600' : 'border-gray-300' }}">
                                    </td>
                                    @if ($online)
                                        <td class="py-2">
                                            <input name="prices[{{ $branch->id }}][{{ $key }}][online_price]" type="number" step="0.01" min="0.01" value="{{ old("$f.online_price", $cedis($row?->online_price)) }}" placeholder="{{ $cedis($usualOnline ?? $row?->price ?? $usual) }}" aria-label="{{ __(':branch online price for :what', ['branch' => $branch->name, 'what' => $label]) }}" class="w-28 rounded-md text-sm {{ $errors->has("$f.online_price") ? 'border-red-600 ring-1 ring-red-600' : 'border-gray-300' }}">
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
            @foreach ($errors->getMessages() as $key => $messages)
                @if (str_starts_with($key, 'prices.'))<p class="text-sm text-red-600">{{ $messages[0] }}</p>@endif
            @endforeach
            <button type="submit" class="px-4 py-2 bg-gray-800 text-white text-xs font-semibold rounded-md hover:bg-gray-900">{{ __('Save branch prices') }}</button>
        </form>
    </div>
@endif
