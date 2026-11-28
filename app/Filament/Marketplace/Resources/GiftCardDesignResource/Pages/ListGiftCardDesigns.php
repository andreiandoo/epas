<?php

namespace App\Filament\Marketplace\Resources\GiftCardDesignResource\Pages;

use App\Filament\Marketplace\Resources\GiftCardDesignResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListGiftCardDesigns extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = GiftCardDesignResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Designuri carduri cadou'));
    }

    public function getTabs(): array
    {
        $count = fn (?bool $active = null) => fn () => static::getResource()::getEloquentQuery()
            ->when($active !== null, fn ($q) => $q->where('is_active', $active))
            ->count();

        return [
            'all' => \Filament\Schemas\Components\Tabs\Tab::make(__('Toate'))
                ->badge($count()),
            'active' => \Filament\Schemas\Components\Tabs\Tab::make(__('Active (listă)'))
                ->modifyQueryUsing(fn ($query) => $query->where('is_active', true))
                ->badge($count(true)),
            'inactive' => \Filament\Schemas\Components\Tabs\Tab::make(__('Inactive (listă)'))
                ->modifyQueryUsing(fn ($query) => $query->where('is_active', false))
                ->badge($count(false)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label(__('Design nou'))
                ->icon('heroicon-m-plus'),
        ];
    }
}
