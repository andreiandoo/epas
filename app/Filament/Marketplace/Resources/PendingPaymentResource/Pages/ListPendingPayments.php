<?php

namespace App\Filament\Marketplace\Resources\PendingPaymentResource\Pages;

use App\Filament\Marketplace\Resources\PendingPaymentResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListPendingPayments extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = PendingPaymentResource::class;

    public function getTitle(): string
    {
        return 'De plătit';
    }

    public function getHeading(): string|\Illuminate\Contracts\Support\Htmlable
    {
        return $this->listHeading(__('De plătit'));
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getSubheading(): ?string
    {
        return 'Deconturile care necesită transfer către organizatori. Comută între tab-urile de status pentru a filtra rapid.';
    }

    /**
     * Status tabs above the table. "În așteptare" first → it's the default
     * Filament selects automatically. Each tab carries a count badge so the
     * operator sees the queue size at a glance.
     */
    public function getTabs(): array
    {
        $resource = $this->getResource();

        return [
            'in_asteptare' => Tab::make('În așteptare')
                ->modifyQueryUsing(fn (Builder $query) => $query
                    ->whereIn('status', ['pending', 'approved', 'processing']))
                ->badge(fn () => $resource::getEloquentQuery()
                    ->whereIn('status', ['pending', 'approved', 'processing'])
                    ->count())
                ->badgeColor('warning'),

            'achitat' => Tab::make('Achitat')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'completed'))
                ->badge(fn () => $resource::getEloquentQuery()
                    ->where('status', 'completed')
                    ->count())
                ->badgeColor('success'),

            'respins' => Tab::make('Respins')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'rejected'))
                ->badge(fn () => $resource::getEloquentQuery()
                    ->where('status', 'rejected')
                    ->count())
                ->badgeColor('danger'),
        ];
    }
}
