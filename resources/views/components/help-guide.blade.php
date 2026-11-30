@props(['title', 'summary' => null])
{{--
    A Help guide's frame (step 10): title, Back and Print buttons, and print
    styles that leave out the app's navigation so the guide prints clean.
--}}
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $title }}</h2>
            <div class="flex items-center gap-3">
                <a href="{{ route('dashboard.help.index') }}" class="text-sm text-gray-600 hover:underline">{{ __('All guides') }}</a>
                <button type="button" onclick="window.print()" class="px-4 py-2 bg-gray-800 text-white text-sm font-semibold rounded-md hover:bg-gray-900">{{ __('Print') }}</button>
            </div>
        </div>
    </x-slot>

    <style>
        @media print {
            nav, header, aside, [data-print-hide] { display: none !important; }
            body { background: #fff !important; }
            .help-guide { box-shadow: none !important; padding: 0 !important; }
            .help-guide section { break-inside: avoid; }
        }
        .help-guide h3 { font-weight: 600; font-size: 1.05rem; color: #1f2937; margin-top: 1.75rem; margin-bottom: .5rem; }
        .help-guide h3:first-child { margin-top: 0; }
        .help-guide p { color: #4b5563; font-size: .9rem; margin-bottom: .5rem; }
        .help-guide ol { list-style: decimal; padding-left: 1.25rem; color: #374151; font-size: .9rem; }
        .help-guide ul { list-style: disc; padding-left: 1.25rem; color: #374151; font-size: .9rem; }
        .help-guide li { margin-bottom: .35rem; }
        .help-guide .tip { background: #f9fafb; border-left: 3px solid #9ca3af; padding: .5rem .75rem; font-size: .85rem; color: #4b5563; margin: .75rem 0; }
        .help-guide b { color: #111827; }
        @media screen { .help-guide section.help-off { display: none; } }
    </style>

    {{--
        Sections (owner, 2026-11-28): a button per section at the top, one
        section on screen at a time with Previous and Next, or All. Built
        from the guide's own <section><h3>, so every guide gets it; the
        section shown is in the address (#part-3) so it can be shared.
        Printing always prints the whole guide.
    --}}
    <div class="max-w-screen-2xl mx-auto py-8 px-4 lg:px-8" x-data="helpSections()" x-init="start($refs.guide)">
        <nav x-show="titles.length > 1" x-cloak class="flex flex-wrap gap-2 mb-4 print:hidden" aria-label="{{ __('Sections') }}">
            <template x-for="(title, i) in titles" :key="i">
                <button type="button" @click="show(i)" x-text="title" :aria-current="current === i ? 'true' : 'false'"
                    :class="current === i ? 'bg-gray-800 text-white border-gray-800' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"
                    class="px-3 py-1.5 border rounded-full text-sm font-medium"></button>
            </template>
            <button type="button" @click="show(-1)" :aria-current="current === -1 ? 'true' : 'false'"
                :class="current === -1 ? 'bg-gray-800 text-white border-gray-800' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"
                class="px-3 py-1.5 border rounded-full text-sm font-medium">{{ __('All') }}</button>
        </nav>

        <article x-ref="guide" class="help-guide bg-white shadow rounded-lg p-6 sm:p-8">
            <p class="hidden print:block text-lg font-semibold text-gray-900">{{ $title }}</p>
            @if ($summary)
                <p class="!text-gray-500 !mb-6">{{ $summary }}</p>
            @endif
            {{ $slot }}

            <div x-show="current >= 0 && titles.length > 1" x-cloak class="mt-8 pt-4 border-t border-gray-100 flex items-center justify-between gap-3 print:hidden">
                <button type="button" x-show="current > 0" @click="show(current - 1)" class="text-sm text-gray-600 hover:underline text-left">
                    &larr; <span x-text="titles[current - 1]"></span>
                </button>
                <span x-show="current === 0"></span>
                <button type="button" x-show="current < titles.length - 1" @click="show(current + 1)" class="px-4 py-2 bg-gray-800 text-white text-sm font-semibold rounded-md hover:bg-gray-900 text-right">
                    {{ __('Next:') }} <span x-text="titles[current + 1]"></span> &rarr;
                </button>
            </div>
        </article>
    </div>

    <script>
        function helpSections() {
            return {
                sections: [],
                titles: [],
                current: 0,
                start(guide) {
                    this.sections = [...guide.querySelectorAll(':scope > section')];
                    this.titles = this.sections.map((s, i) => (s.querySelector('h3')?.textContent || '').trim() || String(i + 1));
                    const fromAddress = /^#part-(\d+)$/.exec(location.hash);
                    const asked = fromAddress ? Number(fromAddress[1]) - 1 : 0;
                    this.show(asked >= 0 && asked < this.sections.length ? asked : 0, false);
                },
                show(i, scroll = true) {
                    this.current = this.sections.length > 1 ? i : -1;
                    this.sections.forEach((s, j) => s.classList.toggle('help-off', this.current !== -1 && j !== this.current));
                    history.replaceState(null, '', this.current === -1 ? location.pathname + location.search : '#part-' + (this.current + 1));
                    if (scroll) window.scrollTo({ top: 0, behavior: 'smooth' });
                },
            };
        }
    </script>
</x-app-layout>
