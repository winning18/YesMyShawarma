@props(['dark' => false])

{{-- Each person's own Dark mode switch (2026-11-29; AppearanceService): saves
     as it's switched and follows them on every device. --}}
<form method="POST" action="{{ route('appearance.update') }}" {{ $attributes }} x-on:click.stop>
    @csrf
    @method('PUT')
    <input type="hidden" name="dark" value="0">
    <label class="flex items-center justify-between gap-3 cursor-pointer text-sm text-gray-700">
        <span>{{ __('Dark mode') }}</span>
        <span class="inline-flex items-center gap-1">
            <input type="checkbox" data-switch name="dark" value="1" @checked($dark)
                onchange="this.form.requestSubmit()" class="rounded border-gray-300">
        </span>
    </label>
</form>
