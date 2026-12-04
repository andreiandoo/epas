{{-- Filtrele Stare și Sursă, vizibile în stânga barei tabelului de hărți --}}
<div class="ep-lqf">
    @foreach ($groups as $key => [$label, $options])
        <div class="ep-qv ep-lqf-grp" role="radiogroup" aria-label="{{ $label }}">
            <span class="ep-lqf-lbl">{{ $label }}</span>
            @foreach ($options as $value => $text)
                @php $on = (string) $value === ($state[$key] ?? ''); @endphp
                <button type="button" role="radio" wire:key="ep-lqf-{{ $key }}-{{ $value === '' ? 'all' : $value }}"
                        aria-checked="{{ $on ? 'true' : 'false' }}"
                        class="ep-view{{ $on ? ' on' : '' }}"
                        wire:click="setLayoutFilter('{{ $key }}', '{{ $value }}')">{{ $text }}</button>
            @endforeach
        </div>
    @endforeach
</div>
