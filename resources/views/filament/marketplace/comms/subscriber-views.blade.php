{{-- Vederile rapide ale paginii de membri (aceleasi pastile ca pe liste) --}}
<div class="ep-qv">
    @foreach (['all' => __('Toți'), 'active' => __('Activi'), 'out' => __('Dezabonați')] as $key => $label)
        <button type="button" class="ep-view {{ $active === $key ? 'on' : '' }}" aria-pressed="{{ $active === $key ? 'true' : 'false' }}" wire:click="setScope('{{ $key }}')">
            {{ $label }} <span class="n">{{ number_format($counts[$key], 0, ',', '.') }}</span>
        </button>
    @endforeach
</div>
