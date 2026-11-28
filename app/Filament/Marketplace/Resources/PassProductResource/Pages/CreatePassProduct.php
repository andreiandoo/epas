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

        return $data;
    }

    protected function afterCreate(): void
    {
        $allowed = array_keys(PassProductResource::eventOptions((int) $this->record->marketplace_organizer_id));
        $this->record->events()->sync(array_intersect(array_map('intval', (array) ($this->data['event_ids'] ?? [])), $allowed));
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
