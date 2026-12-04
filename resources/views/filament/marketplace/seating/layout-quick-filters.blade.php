{{-- Filtrele Stare și Sursă, vizibile în stânga barei tabelului de hărți --}}
<style>
    .ep-lqf{display:flex;flex-wrap:wrap;align-items:center;gap:16px;order:-1}
    .ep-lqf-grp{display:flex;align-items:center;gap:4px}
    .ep-lqf-lbl{margin-right:4px;font-size:12px;font-weight:500;color:var(--l-faint)}
</style>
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
