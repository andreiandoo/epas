<x-filament-panels::page>
    {{-- Settings as a side menu in five groups; the first tab of each group carries the group name. --}}
    <style>
        .ep-settings-tabs.fi-vertical { align-items: flex-start; gap: 20px; }
        .ep-settings-tabs > .fi-tabs.fi-vertical { flex: 0 0 236px; position: sticky; top: 12px; align-self: flex-start; padding: 8px; }
        .ep-settings-tabs > .fi-tabs.fi-vertical .fi-tabs-item { justify-content: flex-start; width: 100%; }
        .ep-settings-tabs > .fi-tabs.fi-vertical .fi-tabs-item[data-ep-group] { position: relative; margin-top: 26px; }
        .ep-settings-tabs > .fi-tabs.fi-vertical .fi-tabs-item[data-ep-group]:first-child { margin-top: 22px; }
        .ep-settings-tabs > .fi-tabs.fi-vertical .fi-tabs-item[data-ep-group]::before {
            content: attr(data-ep-group); position: absolute; left: 10px; top: -20px;
            font-size: 11px; font-weight: 600; letter-spacing: .04em; text-transform: uppercase;
            color: rgb(107 114 128); pointer-events: none;
        }
        .dark .ep-settings-tabs > .fi-tabs.fi-vertical .fi-tabs-item[data-ep-group]::before { color: rgb(139 149 163); }
        @media (max-width: 1023px) {
            .ep-settings-tabs > .fi-tabs.fi-vertical { position: static; flex-basis: auto; width: 100%; }
        }
    </style>

    <form wire:submit="save">
        {{ $this->form }}

        <div class="mt-6">
            <x-filament::button type="submit">
                {{ __('Save Settings') }}
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
