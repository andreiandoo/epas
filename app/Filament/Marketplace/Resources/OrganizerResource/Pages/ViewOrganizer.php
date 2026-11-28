<?php

namespace App\Filament\Marketplace\Resources\OrganizerResource\Pages;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\OrganizerResource;
use App\Filament\Marketplace\Resources\OrganizerResource\Concerns\HasOrganizerChrome;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewOrganizer extends ViewRecord
{
    use HasOrganizerChrome;
    use HasMarketplaceContext;

    protected static string $resource = OrganizerResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $this->fillOrganizerIntegrations($data);
    }

    protected function getHeaderActions(): array
    {
        return $this->organizerHeaderActions(Actions\EditAction::make());
    }
}
