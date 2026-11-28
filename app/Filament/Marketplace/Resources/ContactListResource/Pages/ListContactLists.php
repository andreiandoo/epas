<?php

namespace App\Filament\Marketplace\Resources\ContactListResource\Pages;

use App\Filament\Marketplace\Resources\ContactListResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ListContactLists extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = ContactListResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Liste de contacte'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }

    /** Ca lista comuna, plus stilul celulelor din zona Comunicare. */
    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                SchemaView::make('filament.marketplace.lists.styles'),
                SchemaView::make('filament.marketplace.comms.list-styles'),
                $this->getTabsContentComponent(),
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
                EmbeddedTable::make(),
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
            ]);
    }

    public function getTabs(): array
    {
        $count = fn (?string $column = null, mixed $value = null) => function () use ($column, $value) {
            $query = static::getResource()::getEloquentQuery();
            if ($column !== null) {
                $query->where($column, $value);
            }

            return number_format($query->count(), 0, ',', '.');
        };

        return [
            'all' => Tab::make(__('Toate'))->badge($count()),
            'dynamic' => Tab::make(__('Dinamice'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('list_type', 'dynamic'))
                ->badge($count('list_type', 'dynamic')),
            'manual' => Tab::make(__('Manuale'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('list_type', 'manual'))
                ->badge($count('list_type', 'manual')),
            'inactive' => Tab::make('Inactive (listă)')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_active', false))
                ->badge($count('is_active', false)),
        ];
    }
}
