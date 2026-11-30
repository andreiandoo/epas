<?php

namespace App\Filament\Marketplace\Resources\AttractionResource\Pages;

use App\Filament\Marketplace\Resources\AttractionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ListAttractions extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = AttractionResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Atracții'));
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    public function getTabs(): array
    {
        // The param MUST be named $query: Tab::modifyQuery() applies the modifier
        // via Filament's evaluate(['query' => $query]), which injects by parameter
        // NAME. A param named $q is left null → the active tab 500s. (The default
        // 'all' tab never evaluates a modifier, which is why the list itself loaded.)
        // whereRaw (parenthesised) avoids the where(Closure) path entirely.
        $pg = DB::getDriverName() === 'pgsql';
        $noImage = fn (Builder $query) => $query->whereRaw("(cover_image_url is null or cover_image_url = '')");
        $noCity  = fn (Builder $query) => $query->whereNull('marketplace_city_id');
        $noAddr  = fn (Builder $query) => $query->whereRaw("(address is null or address = '')");
        $noGall  = fn (Builder $query) => $query->whereRaw($pg
            ? "(gallery is null or gallery::text in ('[]', 'null', '{}'))"
            : "(gallery is null or gallery = '[]' or gallery = '')");

        $count = fn (callable $mod) => $mod($this->getResource()::getEloquentQuery())->count();

        return [
            'all'        => Tab::make('Toate')
                ->badge(fn () => number_format($this->getResource()::getEloquentQuery()->count(), 0, ',', '.')),
            'no_image'   => Tab::make('Fără imagine')
                ->modifyQueryUsing($noImage)
                ->badge(fn () => $count($noImage))
                ->badgeColor('danger'),
            'no_city'    => Tab::make('Fără oraș')
                ->modifyQueryUsing($noCity)
                ->badge(fn () => $count($noCity))
                ->badgeColor('warning'),
            'no_address' => Tab::make('Fără adresă')
                ->modifyQueryUsing($noAddr)
                ->badge(fn () => $count($noAddr))
                ->badgeColor('warning'),
            'no_gallery' => Tab::make('Fără galerie')
                ->modifyQueryUsing($noGall)
                ->badge(fn () => $count($noGall))
                ->badgeColor('gray'),
        ];
    }
}
