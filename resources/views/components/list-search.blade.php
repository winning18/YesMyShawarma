@props(['placeholder' => __('Search'), 'empty' => __('Nothing matches. Check the spelling.'), 'label' => null])
{{--
    A search box over a list already on the page (owner, 2026-11-28): Users,
    Menu, Product availability. Filters as you type, nothing sent to the
    server. Inside the slot:
      - data-search="words to match" on each thing that can be found;
      - data-search-group="heading words" on a block holding several (a
        category): hidden when none inside match, and its heading matching
        shows the whole block.
--}}
<div
    x-data="{ q: '', none: false }"
    x-effect="
        const term = q.trim().toLowerCase();
        let found = false;
        $el.querySelectorAll('[data-search-group]').forEach((group) => {
            const groupHit = term !== '' && group.dataset.searchGroup.includes(term);
            let inside = false;
            group.querySelectorAll('[data-search]').forEach((item) => {
                const hit = term === '' || groupHit || item.dataset.search.includes(term);
                item.style.display = hit ? '' : 'none';
                inside = inside || hit;
            });
            group.style.display = inside ? '' : 'none';
            found = found || inside;
        });
        $el.querySelectorAll('[data-search]').forEach((item) => {
            if (item.closest('[data-search-group]')) return;
            const hit = term === '' || item.dataset.search.includes(term);
            item.style.display = hit ? '' : 'none';
            found = found || hit;
        });
        none = term !== '' && !found;
    "
    {{ $attributes->merge(['class' => 'space-y-4']) }}
>
    <div class="max-w-md">
        <label class="sr-only" x-bind:for="$id('list-search')">{{ $label ?? $placeholder }}</label>
        <input x-bind:id="$id('list-search')" type="search" x-model="q" placeholder="{{ $placeholder }}" autocomplete="off"
            class="w-full rounded-md border-gray-300 text-sm">
    </div>

    {{ $slot }}

    <p x-show="none" x-cloak class="text-sm text-gray-500">{{ $empty }}</p>
</div>
