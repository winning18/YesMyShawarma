{{-- Needs attention (owner, 2026-11-30; AttentionService): what's waiting on this person, with links. Stock has its own panel below. --}}
@php $attention = app(\App\Services\Navigation\AttentionService::class)->items(auth()->user()); @endphp
<section class="bg-white shadow rounded-lg p-4 space-y-3" aria-labelledby="needs-attention-heading">
    <h3 id="needs-attention-heading" class="font-semibold text-gray-800">{{ __('Needs attention') }}</h3>
    @if ($attention === [])
        <p class="text-sm text-gray-500">{{ __('Nothing is waiting on you right now.') }}</p>
    @else
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3">
            @foreach (collect($attention)->groupBy('group') as $group => $lines)
                <div class="border border-gray-200 rounded-lg p-3">
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-1">{{ $group }}</p>
                    <ul class="space-y-1">
                        @foreach ($lines as $item)
                            <li><a href="{{ $item['url'] }}" class="flex items-center justify-between gap-3 text-sm text-gray-700 hover:underline">
                                <span>{{ $item['label'] }}</span>
                                <span class="shrink-0 rounded-full bg-red-50 text-red-700 text-xs font-semibold px-2">{{ $item['count'] }}</span>
                            </a></li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    @endif
</section>
