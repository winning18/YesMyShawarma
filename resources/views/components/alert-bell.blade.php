{{--
    The alert bell (owner, 2026-11-30; the `alert_bell` module): a count of what
    needs attention, opening the same list as the Dashboard's panel
    (AttentionService). Each person sees only what they can act on.
--}}
@php
    // Counted at most once a minute per person: the bell is on every page.
    $items = \Illuminate\Support\Facades\Cache::remember('attention:'.auth()->id(), 60, fn () => app(\App\Services\Navigation\AttentionService::class)->items(auth()->user()));
    $total = array_sum(array_column($items, 'count'));
@endphp
<div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false">
    <button type="button" @click="open = ! open" :aria-expanded="open.toString()"
        class="relative inline-flex items-center justify-center h-9 w-9 rounded-md border border-gray-200 bg-white text-gray-600 hover:text-gray-900 hover:bg-gray-50"
        aria-label="{{ $total ? trans_choice('{1} Alerts: 1 thing needs attention|[2,*] Alerts: :count things need attention', $total) : __('Alerts: nothing needs attention') }}">
        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 1 0-12 0v3.2a2 2 0 0 1-.6 1.4L4 17h5m6 0a3 3 0 1 1-6 0"/></svg>
        @if ($total)
            <span class="absolute -top-1.5 -right-1.5 min-w-[1.25rem] h-5 px-1 rounded-full bg-red-600 text-white text-[11px] font-bold leading-5 text-center">{{ $total > 99 ? '99+' : $total }}</span>
        @endif
    </button>
    <div x-show="open" x-cloak x-transition.opacity
        {{-- Phone: pinned under the top bar across the screen (the bell isn't at the edge); larger screens: under the bell. --}}
        class="fixed inset-x-4 top-16 md:absolute md:inset-x-auto md:top-auto md:right-0 md:mt-2 md:w-80 z-50 max-h-[70vh] overflow-y-auto bg-white border border-gray-200 rounded-lg shadow-lg">
        <p class="px-4 py-2.5 text-sm font-semibold text-gray-800 border-b border-gray-100">{{ __('Needs attention') }}</p>
        @forelse (collect($items)->groupBy('group') as $group => $lines)
            <p class="px-4 pt-2 text-[11px] font-semibold uppercase tracking-wide text-gray-500">{{ $group }}</p>
            <ul>
                @foreach ($lines as $item)
                    <li><a href="{{ $item['url'] }}" class="flex items-center justify-between gap-3 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                        <span>{{ $item['label'] }}</span>
                        <span class="shrink-0 rounded-full bg-red-50 text-red-700 text-xs font-semibold px-2">{{ $item['count'] }}</span>
                    </a></li>
                @endforeach
            </ul>
        @empty
            <p class="px-4 py-4 text-sm text-gray-500">{{ __('Nothing needs attention right now.') }}</p>
        @endforelse
    </div>
</div>
