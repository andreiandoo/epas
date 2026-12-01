<?php

namespace App\Filament\Marketplace\Resources\SoldPassResource\Pages;

use App\Filament\Marketplace\Resources\SoldPassResource;
use Filament\Resources\Pages\ViewRecord;

class ViewSoldPass extends ViewRecord
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;

    protected static string $resource = SoldPassResource::class;

    public function getTitle(): string
    {
        return 'Abonament ' . $this->record->code;
    }

    public function getSubheading(): ?string
    {
        return $this->record->name . ' · ' . $this->record->category;
    }
}
