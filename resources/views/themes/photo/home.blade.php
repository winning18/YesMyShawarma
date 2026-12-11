{{--
    Photo-led home page (WebsiteThemeService::PHOTO): big photos (a slider when
    two or more categories are featured) with a
    short headline, the quick facts, then the food: favourites, the menu's
    categories as photo tiles, a gallery and reviews. Data from
    HomeController and ThemeHomeService.
--}}
<x-customer-layout
    :title="$meta['title']"
    body-class="bg-brand-white"
    main-class="max-w-screen-2xl"
    :og-image="$hero['imageUrl']"
    :og-description="$meta['description']"
>
    @foreach ($restaurantSchema as $branchSchema)
        <script type="application/ld+json">{!! json_encode($branchSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    @endforeach

    <x-slot name="fullHero">
        @include('themes.partials.promotion-banner')

        @if ($heroSlides->count() > 1)
        {{--
            Two or more featured categories: they take turns, as on Classic
            (owner, 2026-12-10) — same timing, pauses and iOS care as
            Classic's slider, in this theme's own look. Slides are drawn by
            the server so the first photo loads at once; the rest load lazily.
        --}}
        <section
            x-data="{
                count: {{ $heroSlides->count() }},
                active: 0,
                timer: null,
                menuOpen: false,
                start() { this.stop(); if (! document.hidden) this.timer = setInterval(() => this.next(), 5000) },
                stop() { clearInterval(this.timer); this.timer = null },
                next() { this.active = (this.active + 1) % this.count },
                prev() { this.active = (this.active - 1 + this.count) % this.count },
            }"
            x-init="start()"
            @mouseenter="stop()"
            @mouseleave="start()"
            @customer-drawer-opened.window="menuOpen = true; stop()"
            @customer-drawer-closed.window="menuOpen = false; start()"
            @visibilitychange.document="document.hidden ? stop() : start()"
            class="relative h-[72vh] min-h-[26rem] max-h-[44rem] overflow-hidden bg-brand-black"
            role="region"
            aria-label="{{ __('Featured menu categories') }}"
        >
            <h1 class="sr-only">{{ __('Order from :name', ['name' => config('app.name')]) }}</h1>

            @foreach ($heroSlides as $i => $slide)
                <div
                    class="absolute inset-0 transition-opacity duration-700 ease-out {{ $i === 0 ? '' : 'opacity-0' }}"
                    :class="[
                        active === {{ $i }} ? 'opacity-100' : 'opacity-0 pointer-events-none',
                        active !== {{ $i }} && menuOpen ? 'invisible' : '',
                        ! menuOpen && (active === {{ $i }} || (active + 1) % count === {{ $i }}) ? 'will-change-[opacity]' : '',
                    ]"
                    :aria-hidden="active !== {{ $i }}"
                >
                    @if ($slide['imageUrl'])
                        <img src="{{ $slide['imageUrl'] }}" alt="{{ $slide['name'] }}" decoding="async" @if ($i === 0) fetchpriority="high" @else loading="lazy" @endif class="absolute inset-0 w-full h-full object-cover">
                    @else
                        <div class="absolute inset-0 hero-slider-bg"></div>
                    @endif
                    <div class="absolute inset-0 bg-gradient-to-t from-brand-black/80 via-brand-black/30 to-brand-black/10"></div>

                    <div class="relative h-full max-w-screen-2xl mx-auto px-4 lg:px-8 pb-20 sm:pb-24 flex flex-col justify-end">
                        {{-- No tagline: the category's name is the heading, never another slide's words. --}}
                        @if ($slide['tagline'])
                            <p class="uppercase tracking-[0.2em] text-xs sm:text-sm font-semibold mb-3 text-brand-white/80">{{ $slide['name'] }}</p>
                        @endif
                        <p class="font-heading text-4xl sm:text-6xl leading-[1.05] max-w-3xl text-brand-white">{{ $slide['tagline'] ?: $slide['name'] }}</p>
                        <div class="mt-8 flex flex-wrap gap-3">
                            <a href="{{ route('menu.index') }}" class="inline-flex items-center px-7 py-3 rounded-full font-semibold transition bg-brand-yellow text-brand-on-primary hover:bg-brand-yellow-dark">{{ __('Order now') }}</a>
                            <a href="{{ route('branches.index') }}" class="inline-flex items-center px-7 py-3 rounded-full border font-semibold transition border-brand-white/70 text-brand-white hover:bg-brand-white hover:text-brand-black">{{ __('Find a branch') }}</a>
                        </div>
                    </div>
                </div>
            @endforeach

            <div class="absolute bottom-5 left-1/2 -translate-x-1/2 flex items-center gap-4">
                <button @click="prev()" type="button" aria-label="{{ __('Previous slide') }}" class="w-8 h-8 rounded-full bg-brand-black/40 text-brand-white flex items-center justify-center hover:bg-brand-black/60 transition">
                    <svg viewBox="0 0 24 24" fill="none" class="w-4 h-4"><path d="M15 18l-6-6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>
                </button>
                <div class="flex gap-2">
                    @foreach ($heroSlides as $i => $slide)
                        <button type="button" @click="active = {{ $i }}" aria-label="{{ __('Go to slide') }} {{ $i + 1 }}" :class="active === {{ $i }} ? 'bg-brand-yellow' : 'bg-brand-white/40'" class="w-2.5 h-2.5 rounded-full transition {{ $i === 0 ? 'bg-brand-yellow' : 'bg-brand-white/40' }}"></button>
                    @endforeach
                </div>
                <button @click="next()" type="button" aria-label="{{ __('Next slide') }}" class="w-8 h-8 rounded-full bg-brand-black/40 text-brand-white flex items-center justify-center hover:bg-brand-black/60 transition">
                    <svg viewBox="0 0 24 24" fill="none" class="w-4 h-4"><path d="M9 6l6 6-6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>
                </button>
            </div>
        </section>
        @else
        <section class="relative h-[72vh] min-h-[26rem] max-h-[44rem] overflow-hidden {{ $hero['imageUrl'] ? 'bg-brand-black' : 'bg-brand-yellow' }}">
            @if ($hero['imageUrl'])
                <img src="{{ $hero['imageUrl'] }}" alt="" fetchpriority="high" decoding="async" class="absolute inset-0 w-full h-full object-cover">
                <div class="absolute inset-0 bg-gradient-to-t from-brand-black/80 via-brand-black/30 to-brand-black/10"></div>
            @endif

            <div class="relative h-full max-w-screen-2xl mx-auto px-4 lg:px-8 pb-12 sm:pb-16 flex flex-col justify-end">
                <p class="uppercase tracking-[0.2em] text-xs sm:text-sm font-semibold mb-3 {{ $hero['imageUrl'] ? 'text-brand-white/80' : 'text-brand-on-primary/80' }}">{{ $hero['eyebrow'] }}</p>
                <h1 class="font-heading text-4xl sm:text-6xl leading-[1.05] max-w-3xl {{ $hero['imageUrl'] ? 'text-brand-white' : 'text-brand-on-primary' }}">{{ $hero['headline'] }}</h1>
                <div class="mt-8 flex flex-wrap gap-3">
                    <a href="{{ route('menu.index') }}" class="inline-flex items-center px-7 py-3 rounded-full font-semibold transition {{ $hero['imageUrl'] ? 'bg-brand-yellow text-brand-on-primary hover:bg-brand-yellow-dark' : 'bg-brand-surface text-brand-on-surface hover:opacity-90' }}">{{ __('Order now') }}</a>
                    <a href="{{ route('branches.index') }}" class="inline-flex items-center px-7 py-3 rounded-full border font-semibold transition {{ $hero['imageUrl'] ? 'border-brand-white/70 text-brand-white hover:bg-brand-white hover:text-brand-black' : 'border-brand-black text-brand-black hover:bg-brand-surface hover:text-brand-on-surface' }}">{{ __('Find a branch') }}</a>
                </div>
            </div>
        </section>
        @endif

        @include('themes.partials.quick-facts')
    </x-slot>

    @if ($featured->isNotEmpty())
        <section class="py-8">
            <div class="flex items-end justify-between gap-4 mb-6">
                <h2 class="font-heading text-3xl text-brand-black">{{ $popularItems->isNotEmpty() ? __('Most ordered this month') : __('Our favourites') }}</h2>
                <a href="{{ route('menu.index') }}" class="text-sm font-semibold underline underline-offset-4 shrink-0">{{ __('Full menu') }}</a>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-x-4 sm:gap-x-6 gap-y-8">
                @foreach ($featured as $item)
                    @include('themes.partials.dish-card', ['item' => $item, 'branch' => null, 'isPopular' => false])
                @endforeach
            </div>
        </section>
    @endif

    @if ($categoryTiles->isNotEmpty())
        <section class="py-8">
            <h2 class="font-heading text-3xl text-brand-black mb-6">{{ __('Explore the menu') }}</h2>
            <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
                @foreach ($categoryTiles as $tile)
                    <a href="{{ route('menu.index', ['category' => $tile['slug']]) }}" class="group relative block aspect-[4/3] overflow-hidden rounded-2xl {{ $tile['imageUrl'] ? 'bg-brand-black' : 'bg-brand-yellow-light' }}">
                        @if ($tile['imageUrl'])
                            <img src="{{ $tile['imageUrl'] }}" alt="" loading="lazy" decoding="async" class="absolute inset-0 w-full h-full object-cover opacity-90 group-hover:scale-[1.04] transition duration-500">
                            <span class="absolute inset-0 bg-gradient-to-t from-brand-black/70 to-transparent"></span>
                        @endif
                        <span class="absolute bottom-0 left-0 p-4 font-heading text-xl sm:text-2xl {{ $tile['imageUrl'] ? 'text-brand-white' : 'text-brand-black' }}">{{ $tile['name'] }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if ($gallery->count() >= 3)
        <section class="py-8">
            <h2 class="font-heading text-3xl text-brand-black mb-6">{{ __('From our kitchen') }}</h2>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                @foreach ($gallery->take(5) as $item)
                    <a href="{{ route('menu.show', $item) }}" class="relative block overflow-hidden rounded-xl bg-brand-gray-100 {{ $loop->first ? 'col-span-2 row-span-2 aspect-square' : 'aspect-square' }}">
                        <x-product-image :item="$item" class="absolute inset-0 w-full h-full rounded-none hover:scale-[1.04] transition duration-500" />
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if ($reviews->isNotEmpty())
        <section class="py-8">
            <h2 class="font-heading text-3xl text-brand-black mb-6">{{ __('What customers say') }}</h2>
            @include('themes.partials.reviews')
        </section>
    @endif

    <section class="my-10 rounded-3xl bg-brand-yellow text-brand-on-primary px-6 py-12 sm:px-12 text-center">
        <h2 class="font-heading text-3xl sm:text-4xl">{{ __('Hungry? Your order is a few taps away.') }}</h2>
        <a href="{{ route('menu.index') }}" class="inline-flex mt-6 items-center px-8 py-3 rounded-full bg-brand-surface text-brand-on-surface font-semibold hover:opacity-90 transition">{{ __('Order now') }}</a>
    </section>
</x-customer-layout>
