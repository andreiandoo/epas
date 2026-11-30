<?php

namespace App\Filament\Marketplace\Resources\GroupBookingResource\Pages;

use App\Filament\Marketplace\Resources\GroupBookingResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ListGroupBookings extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = GroupBookingResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Rezervări de grup'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }

    public function getTabs(): array
    {
        $count = fn (?array $statuses = null) => function () use ($statuses) {
            $query = static::getResource()::getEloquentQuery();
            if ($statuses !== null) {
                $query->whereIn('status', $statuses);
            }

            return number_format($query->count(), 0, ',', '.');
        };

        $tab = fn (string $label, array $statuses) => Tab::make($label)
            ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', $statuses))
            ->badge($count($statuses));

        return [
            'all' => Tab::make(__('Toate'))->badge($count()),
            'pending' => $tab('În așteptare', ['draft', 'pending']),
            'confirmed' => $tab('Confirmate', ['confirmed']),
            'paid' => $tab('Plătite', ['paid']),
            'cancelled' => $tab('Anulate', ['cancelled']),
        ];
    }
}
