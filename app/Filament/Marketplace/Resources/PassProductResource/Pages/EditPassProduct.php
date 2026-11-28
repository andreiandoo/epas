<?php

namespace App\Filament\Marketplace\Resources\PassProductResource\Pages;

use App\Filament\Marketplace\Resources\PassProductResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditPassProduct extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;

    protected static string $resource = PassProductResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['event_ids'] = $this->record->events()->pluck('events.id')->all();

        return $data;
    }

    protected function afterSave(): void
    {
        // Lista se păstrează și când se trece pe „toate evenimentele"
        if ($this->record->eligibility !== 'selected') {
            return;
        }

        $allowed = array_keys(PassProductResource::eventOptions((int) $this->record->marketplace_organizer_id));
        $kept = array_intersect(array_map('intval', (array) ($this->data['event_ids'] ?? [])), $allowed);
        $this->record->events()->sync($kept);
    }

    protected function getHeaderActions(): array
    {
        // Un pachet vândut nu se șterge; se trece pe ciornă
        return [
            Actions\DeleteAction::make()->visible(fn () => !$this->record->passes()->exists()),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
