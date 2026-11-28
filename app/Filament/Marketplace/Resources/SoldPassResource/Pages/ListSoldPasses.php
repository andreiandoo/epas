<?php

namespace App\Filament\Marketplace\Resources\SoldPassResource\Pages;

use App\Filament\Marketplace\Resources\SoldPassResource;
use Filament\Resources\Pages\ListRecords;

class ListSoldPasses extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;

    protected static string $resource = SoldPassResource::class;
}
