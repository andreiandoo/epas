<x-filament-panels::page>
    @include('filament.marketplace.pages.c6-styles')
    <div class="ep-c6">
        {{-- Antet --}}
        <div class="c6-top">
            <p>
                {{ $locale === 'ro'
                    ? 'Ghid pas-cu-pas pentru utilizarea platformei. Alege un modul pentru a începe.'
                    : 'Step-by-step guide for using the platform. Choose a module to get started.' }}
            </p>
            <div class="c6-seg-sw">
                <button type="button" wire:click="switchLocale('ro')" @class(['is-on' => $locale === 'ro'])>{{ __('RO') }}</button>
                <button type="button" wire:click="switchLocale('en')" @class(['is-on' => $locale === 'en'])>{{ __('EN') }}</button>
            </div>
        </div>

        {{-- Module --}}
        <div class="c6-grid">
            @foreach($modules as $module)
                <a href="{{ $module['class']::getUrl() }}?lang={{ $locale }}" class="c6-card c6-mod">
                    <div style="display:flex;align-items:flex-start;gap:14px">
                        <div class="c6-av">
                            @php
                                $iconName = str_replace('heroicon-o-', '', $module['icon']);
                            @endphp
                            <x-dynamic-component :component="'heroicon-o-' . $iconName" />
                        </div>
                        <div class="c6-main">
                            <div class="c6-title">{{ $this->t($module['title']) }}</div>
                            <p class="c6-sub c6-clip" style="margin:0">{{ $this->t($module['description']) }}</p>
                            <div class="c6-mod-go">
                                {{ $locale === 'ro' ? 'Deschide ghidul' : 'Open guide' }}
                                <x-heroicon-m-arrow-right />
                            </div>
                        </div>
                    </div>
                </a>
            @endforeach
        </div>

        <p class="c6-foot" style="margin-top:20px;text-align:center">
            {{ $locale === 'ro'
                ? 'Ai nevoie de ajutor suplimentar? Contactează echipa de suport.'
                : 'Need more help? Contact the support team.' }}
        </p>
    </div>
</x-filament-panels::page>
