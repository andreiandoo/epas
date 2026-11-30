<?php

namespace App\Filament\Marketplace\Resources\TourResource\Pages;

use App\Filament\Marketplace\Resources\TourResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ListTours extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = TourResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Turnee'));
    }

    public function getTabs(): array
    {
        $count = fn (?string $status = null) => function () use ($status) {
            $query = static::getResource()::getEloquentQuery();
            if ($status !== null) {
                $query->where('status', $status);
            }

            return number_format($query->count(), 0, ',', '.');
        };
        $only = fn (string $status) => fn (Builder $query) => $query->where('status', $status);

        return [
            'all' => Tab::make(__('Toate'))->badge($count()),
            'on_sale' => Tab::make(__('În vânzare'))->modifyQueryUsing($only('on_sale'))->badge($count('on_sale')),
            'planning' => Tab::make(__('În planificare'))->modifyQueryUsing($only('planning'))->badge($count('planning')),
            'completed' => Tab::make(__('Finalizat'))->modifyQueryUsing($only('completed'))->badge($count('completed')),
            'cancelled' => Tab::make(__('Anulat'))->modifyQueryUsing($only('cancelled'))->badge($count('cancelled')),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label(__('Crează turneu')),
        ];
    }
}
