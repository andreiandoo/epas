<?php

namespace App\Filament\Marketplace\Resources\TicketTemplateResource\Pages;

use App\Filament\Marketplace\Resources\TicketTemplateResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditTicketTemplate extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = TicketTemplateResource::class;

    protected function recordChromeTitle(): string
    {
        return html_entity_decode((string) ($this->record?->name ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    protected function recordChromePills(): array
    {
        $pills = [match ($this->record?->status) {
            'active' => [__('Active'), 'ok'],
            'draft' => [__('Draft'), 'warn'],
            'archived' => [__('Archived'), 'mute'],
            default => [(string) $this->record?->status, 'mute'],
        }];
        if ($this->record?->is_default) {
            $pills[] = [__('Implicit'), 'info'];
        }

        return $pills;
    }

    protected function recordChromeMeta(): array
    {
        $data = $this->record?->template_data;
        $meta = is_array($data) ? ($data['meta'] ?? []) : [];
        $w = $meta['size_mm']['w'] ?? null;
        $h = $meta['size_mm']['h'] ?? null;

        return [
            (is_scalar($w) && is_scalar($h)) ? "{$w}×{$h} mm" : null,
            $this->record?->updated_at ? __('Modificat') . ' ' . $this->record->updated_at->format('d.m.Y H:i') : null,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('visual_editor')
                ->label(__('Open Visual Editor'))
                ->icon('heroicon-o-pencil-square')
                ->color('warning')
                ->url(fn () => route('marketplace.ticket-customizer.edit', ['template' => $this->record->id], false))
                ->openUrlInNewTab(),
            Actions\ActionGroup::make([
                Actions\DeleteAction::make(),
            ])
                ->label(__('Mai multe'))
                ->icon('heroicon-m-ellipsis-horizontal')
                ->color('gray')
                ->button(),
        ];
    }

    /**
     * Preserve layers, assets, and other visual editor data when saving
     * the form. The Filament form only has template_data.meta.* fields,
     * so without this merge the layers/assets would be wiped on save.
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (isset($data['template_data']) && $this->record) {
            $existing = $this->record->template_data ?? [];
            $formMeta = $data['template_data']['meta'] ?? [];
            // Multi-page: toggle-ul 'template_data.page_2.enabled' din form trebuie
            // pastrat, dar layers/meta pentru pagina 2 vin exclusiv din Visual Editor
            // — nu suprascriem din formul asta. Asa ca facem array_merge_recursive doar
            // pe cheia 'enabled' cu subtree-ul page_2 existent.
            $formPage2Enabled = $data['template_data']['page_2']['enabled'] ?? null;
            $existingPage2 = $existing['page_2'] ?? null;

            $merged = array_merge($existing, [
                'meta' => array_merge($existing['meta'] ?? [], $formMeta),
            ]);
            if ($formPage2Enabled !== null) {
                $merged['page_2'] = array_merge(is_array($existingPage2) ? $existingPage2 : [], [
                    'enabled' => (bool) $formPage2Enabled,
                ]);
                // Cand dezactivezi, pastram meta+layers-ul paginii 2 in caz ca reactivi
                // (nu pierzi munca; le stergi manual daca vrei).
            }
            $data['template_data'] = $merged;
        }

        return $data;
    }
}
