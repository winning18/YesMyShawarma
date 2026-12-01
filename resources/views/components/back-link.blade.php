{{-- "← Back to …" above an inner page's heading (owner, 2026-11-30; BackLinks). --}}
@php $back = app(\App\Services\Navigation\BackLinks::class)->for(request()->route()?->getName()); @endphp
@if ($back)
    <div class="bg-white">
        <div class="max-w-screen-2xl mx-auto px-4 sm:px-6 lg:px-8 pt-3">
            <a href="{{ $back[0] }}" class="inline-flex items-center gap-1 text-sm font-medium text-gray-600 hover:text-gray-900 hover:underline">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                {{ __('Back to :page', ['page' => $back[1]]) }}
            </a>
        </div>
    </div>
@endif
