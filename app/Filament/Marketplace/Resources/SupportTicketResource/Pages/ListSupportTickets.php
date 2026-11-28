<?php

namespace App\Filament\Marketplace\Resources\SupportTicketResource\Pages;

use App\Filament\Marketplace\Resources\SupportTicketResource;
use App\Models\SupportTicket;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ListSupportTickets extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = SupportTicketResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Tichete suport'));
    }

    /** Same default view as before the redesign (first tab = "Toate"). */
    public function getDefaultActiveTab(): string|int|null
    {
        return 'open';
    }

    /** Like the shared list content, plus the ticket-specific cell styles. */
    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                SchemaView::make('filament.marketplace.lists.styles'),
                SchemaView::make('filament.marketplace.support-tickets.list-styles'),
                $this->getTabsContentComponent(),
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
                EmbeddedTable::make(),
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
            ]);
    }

    public function getTabs(): array
    {
        $adminId = Auth::guard('marketplace_admin')->id();
        $closedStatuses = [
            SupportTicket::STATUS_RESOLVED,
            SupportTicket::STATUS_CLOSED,
        ];

        // Closure parameter MUST be named `$query` (matches Filament's
        // `evaluate(['query' => $query])`) AND type-hinted Builder, otherwise
        // Filament's reflection-based DI may pass null and the chained
        // ->whereNotIn(...) call crashes.

        return [
            'open' => Tab::make(__('Active (listă)'))
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNotIn('status', $closedStatuses))
                ->badge(fn () => SupportTicketResource::getEloquentQuery()
                    ->whereNotIn('status', $closedStatuses)
                    ->count() ?: null)
                ->badgeColor('warning'),

            'unassigned' => Tab::make(__('Nealocate'))
                ->modifyQueryUsing(fn (Builder $query) => $query
                    ->whereNull('assigned_to_marketplace_admin_id')
                    ->whereNotIn('status', $closedStatuses))
                ->badge(fn () => SupportTicketResource::getEloquentQuery()
                    ->whereNull('assigned_to_marketplace_admin_id')
                    ->whereNotIn('status', $closedStatuses)
                    ->count() ?: null)
                ->badgeColor('danger'),

            'mine' => Tab::make(__('Asignate mie'))
                ->modifyQueryUsing(fn (Builder $query) => $query
                    ->where('assigned_to_marketplace_admin_id', $adminId)
                    ->whereNotIn('status', $closedStatuses))
                ->badge(fn () => SupportTicketResource::getEloquentQuery()
                    ->where('assigned_to_marketplace_admin_id', $adminId)
                    ->whereNotIn('status', $closedStatuses)
                    ->count() ?: null)
                ->badgeColor('primary'),

            'awaiting_staff' => Tab::make(__('Așteaptă staff'))
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [
                    SupportTicket::STATUS_OPEN,
                    SupportTicket::STATUS_IN_PROGRESS,
                ]))
                ->badge(fn () => SupportTicketResource::getEloquentQuery()
                    ->whereIn('status', [SupportTicket::STATUS_OPEN, SupportTicket::STATUS_IN_PROGRESS])
                    ->count() ?: null),

            'closed' => Tab::make(__('Închise'))
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', $closedStatuses))
                ->badge(fn () => SupportTicketResource::getEloquentQuery()
                    ->whereIn('status', $closedStatuses)
                    ->count() ?: null),

            'all' => Tab::make(__('Toate'))
                ->badge(fn () => SupportTicketResource::getEloquentQuery()->count() ?: null),
        ];
    }
}
