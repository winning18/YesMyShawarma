@props(['dark' => false])

{{-- Dark mode, one tap (owner, 2026-11-30): a sun/moon button in the top bar of every staff and
     rider page. Saves the person's own choice (AppearanceService), as the old menu switch did. --}}
<form method="POST" action="{{ route('appearance.update') }}" {{ $attributes->merge(['class' => 'inline-flex']) }}>
    @csrf
    @method('PUT')
    <input type="hidden" name="dark" value="{{ $dark ? 0 : 1 }}">
    <button type="submit"
        class="inline-flex items-center gap-1.5 h-9 px-2.5 rounded-md border border-gray-200 bg-white text-gray-600 hover:text-gray-900 hover:bg-gray-50 text-sm font-medium"
        title="{{ $dark ? __('Switch to light mode') : __('Switch to dark mode') }}" aria-label="{{ $dark ? __('Switch to light mode') : __('Switch to dark mode') }}">
        @if ($dark)
            {{-- Sun: back to light. --}}
            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path stroke-linecap="round" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M4.93 19.07l1.41-1.41m11.32-11.32 1.41-1.41"/></svg>
            <span class="hidden sm:inline">{{ __('Light') }}</span>
        @else
            {{-- Moon: go dark. --}}
            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
            <span class="hidden sm:inline">{{ __('Dark') }}</span>
        @endif
    </button>
</form>
