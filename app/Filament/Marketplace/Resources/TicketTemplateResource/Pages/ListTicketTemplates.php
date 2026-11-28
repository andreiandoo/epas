<?php

namespace App\Filament\Marketplace\Resources\TicketTemplateResource\Pages;

use App\Filament\Marketplace\Resources\TicketTemplateResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListTicketTemplates extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = TicketTemplateResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Șabloane bilete'));
    }

    public function getTabs(): array
    {
        $count = fn (?string $status = null) => fn () => static::getResource()::getEloquentQuery()
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->count();

        return [
            'all' => \Filament\Schemas\Components\Tabs\Tab::make(__('Toate'))
                ->badge($count()),
            'active' => \Filament\Schemas\Components\Tabs\Tab::make(__('Active (listă)'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', 'active'))
                ->badge($count('active')),
            'draft' => \Filament\Schemas\Components\Tabs\Tab::make(__('Ciorne'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', 'draft'))
                ->badge($count('draft')),
            'archived' => \Filament\Schemas\Components\Tabs\Tab::make(__('Arhivate'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', 'archived'))
                ->badge($count('archived')),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label(__('Șablon nou'))
                ->icon('heroicon-m-plus'),
        ];
    }
}
