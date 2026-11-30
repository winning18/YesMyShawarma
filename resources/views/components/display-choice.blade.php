{{--
    Display choice (owner-approved 2026-11-30; DisplayChoiceService): three
    buttons, large tiles, small tiles or a list. Sits inside an element with
    x-data="displayChoice('<screen>', '<format>')". The view changes at once,
    without a reload (a till keeps its basket), and the choice is saved in the
    background so it follows the person to every device.
--}}
<div {{ $attributes->merge(['class' => 'inline-flex rounded-md border border-gray-300 bg-white p-0.5 text-sm']) }} role="group" aria-label="{{ __('Display') }}">
    @foreach ([
        'large' => [__('Large tiles'), 'M3 3h6v6H3V3zm8 0h6v6h-6V3zM3 11h6v6H3v-6zm8 0h6v6h-6v-6z'],
        'small' => [__('Small tiles'), 'M2 2h4v4H2V2zm6 0h4v4H8V2zm6 0h4v4h-4V2zM2 8h4v4H2V8zm6 0h4v4H8V8zm6 0h4v4h-4V8zM2 14h4v4H2v-4zm6 0h4v4H8v-4zm6 0h4v4h-4v-4z'],
        'list' => [__('List'), 'M2 4h2v2H2V4zm4 0h12v2H6V4zM2 9h2v2H2V9zm4 0h12v2H6V9zm-4 5h2v2H2v-2zm4 0h12v2H6v-2z'],
    ] as $format => [$label, $icon])
        <button type="button" @click="setFormat('{{ $format }}')" title="{{ $label }}" aria-label="{{ $label }}"
            :aria-pressed="format === '{{ $format }}'"
            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded"
            :class="format === '{{ $format }}' ? 'bg-gray-800 text-white' : 'text-gray-600 hover:bg-gray-100'">
            <svg class="w-4 h-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="{{ $icon }}"/></svg>
            <span class="hidden sm:inline">{{ $label }}</span>
        </button>
    @endforeach
</div>

@once
    <script>
        function displayChoice(screen, initial) {
            return {
                format: initial,
                setFormat(format) {
                    if (format === this.format) return;
                    this.format = format;
                    // Best effort: the view has already changed; a lost save only means today's display next time.
                    fetch(@js(route('display-choices.update')), {
                        method: 'PUT',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        },
                        body: JSON.stringify({ screen, format }),
                    }).catch(() => {});
                },
            };
        }
    </script>
@endonce
