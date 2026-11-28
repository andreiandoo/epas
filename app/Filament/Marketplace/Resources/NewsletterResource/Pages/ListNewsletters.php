<?php

namespace App\Filament\Marketplace\Resources\NewsletterResource\Pages;

use App\Filament\Marketplace\Resources\NewsletterResource;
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

class ListNewsletters extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = NewsletterResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Newslettere'));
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

    /** Vederi pe stare, cu numarul din fiecare. */
    public function getTabs(): array
    {
        $count = fn (?string $status = null) => function () use ($status) {
            $query = static::getResource()::getEloquentQuery();
            if ($status !== null) {
                $query->where('status', $status);
            }

            return number_format($query->count(), 0, ',', '.');
        };
        $tab = fn (string $label, string $status) => Tab::make($label)
            ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status))
            ->badge($count($status));

        return [
            'all' => Tab::make(__('Toate'))->badge($count()),
            'draft' => $tab(__('Ciorne'), 'draft'),
            'scheduled' => $tab(__('Programate'), 'scheduled'),
            'sending' => $tab(__('În trimitere'), 'sending'),
            'sent' => $tab(__('Trimise'), 'sent'),
            'cancelled' => $tab(__('Anulate'), 'cancelled'),
        ];
    }
}
