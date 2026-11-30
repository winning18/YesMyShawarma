@props(['item', 'available', 'full' => false])

{{-- Available at this branch, as an On/Off switch (owner, 2026-11-29): ticking it
     saves straight away through the same toggle as before. --}}
<form method="POST" action="{{ route('dashboard.menu-items.toggle-availability', $item) }}" {{ $attributes }}>
    @csrf
    <label class="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold {{ $full ? 'w-full justify-between px-2 py-1.5 rounded-md border '.($available ? 'border-green-200 bg-green-50 text-green-800' : 'border-gray-200 bg-gray-50 text-gray-600') : ($available ? 'text-green-800' : 'text-gray-600') }}">
        <span class="avail-word">{{ __('Available') }}</span>
        <span class="inline-flex items-center gap-1">
            <input type="checkbox" data-switch @checked($available) onchange="this.form.requestSubmit()"
                aria-label="{{ __('Available') }}: {{ $item->name }}" class="rounded border-gray-300 text-green-600">
        </span>
    </label>
</form>
