<?php

namespace App\Filament\Marketplace\Resources\AffiliateConversionResource\Pages;

use App\Filament\Marketplace\Resources\AffiliateConversionResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;

class ListAffiliateConversions extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = AffiliateConversionResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Conversii afiliați'));
    }

    public function getTabs(): array
    {
        $count = fn (?string $status = null) => fn () => static::getResource()::getEloquentQuery()
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->count();

        return [
            'all' => Tab::make(__('Toate'))->badge($count()),
            'pending' => Tab::make(__('În așteptare'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', 'pending'))
                ->badge($count('pending'))
                ->badgeColor('warning'),
            'approved' => Tab::make(__('Aprobate'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', 'approved'))
                ->badge($count('approved'))
                ->badgeColor('success'),
            'reversed' => Tab::make(__('Anulate'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', 'reversed'))
                ->badge($count('reversed')),
        ];
    }
}
