{{--
    The tab strip on every Products, Stock and Settings page (owner, 2026-11-30;
    SectionTabs), drawn by the app layout above the page heading, like the
    Reports and invoices tabs.
--}}
@php
    $nav = app(\App\Services\Navigation\SectionTabs::class);
    $section = $nav->current(request()->route()?->getName(), auth()->user());
    $tabs = $section ? $nav->visible($section, auth()->user()) : [];
@endphp
@if (count($tabs) > 1)
    <nav class="bg-white border-b border-gray-200" aria-label="{{ $nav->sections(auth()->user())[$section]['label'] }}">
        <div class="max-w-screen-2xl mx-auto px-4 sm:px-6 lg:px-8 flex items-center gap-6 overflow-x-auto whitespace-nowrap">
            @foreach ($tabs as $tab)
                @php $on = request()->routeIs(...$tab['active']); @endphp
                <a href="{{ route($tab['route']) }}" @if ($on) aria-current="page" @endif
                    class="pt-3 pb-2.5 text-sm font-semibold border-b-2 -mb-px {{ $on ? 'border-green-600 text-gray-800' : 'border-transparent text-gray-500 hover:text-gray-700' }}">{{ $tab['label'] }}</a>
            @endforeach
        </div>
    </nav>
@endif
