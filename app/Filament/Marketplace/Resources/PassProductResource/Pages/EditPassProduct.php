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
        $data['organizer_ids'] = $this->record->organizerIds();

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Primul organizator ales e firma care vinde abonamentul
        $ids = array_values(array_filter(array_map('intval', (array) ($data['organizer_ids'] ?? []))));
        if ($ids) {
            $data['marketplace_organizer_id'] = $ids[0];
        }
        unset($data['organizer_ids']);

        return $data;
    }

    protected function afterSave(): void
    {
        PassProductResource::saveOrganizers($this->record, (array) ($this->data['organizer_ids'] ?? []));
        $this->record->unsetRelation('extraOrganizers');

        // Lista (alese sau excluse) se păstrează și când se trece pe „toate evenimentele"
        if (!in_array($this->record->eligibility, ['selected', 'except'], true)) {
            return;
        }

        $allowed = array_keys(PassProductResource::eventOptions($this->record->organizerIds()));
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
