<?php

namespace App\Filament\Marketplace\Resources\PassProductResource\Pages;

use App\Filament\Marketplace\Resources\PassProductResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePassProduct extends CreateRecord
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;

    protected static string $resource = PassProductResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['marketplace_client_id'] = PassProductResource::getMarketplaceClient()?->id;
        $ids = array_values(array_filter(array_map('intval', (array) ($data['organizer_ids'] ?? []))));
        $data['marketplace_organizer_id'] = $ids[0] ?? null;
        unset($data['organizer_ids']);

        return $data;
    }

    protected function afterCreate(): void
    {
        PassProductResource::saveOrganizers($this->record, (array) ($this->data['organizer_ids'] ?? []));
        $this->record->unsetRelation('extraOrganizers');

        $allowed = array_keys(PassProductResource::eventOptions($this->record->organizerIds()));
        $this->record->events()->sync(array_intersect(array_map('intval', (array) ($this->data['event_ids'] ?? [])), $allowed));
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
