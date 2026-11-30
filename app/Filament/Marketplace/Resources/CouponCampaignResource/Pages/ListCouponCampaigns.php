<?php

namespace App\Filament\Marketplace\Resources\CouponCampaignResource\Pages;

use App\Filament\Marketplace\Resources\CouponCampaignResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ListCouponCampaigns extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = CouponCampaignResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Campanii cupoane'));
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

        $tab = fn (string $label, string $status) => Tab::make($label)
            ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status))
            ->badge($count($status));

        return [
            'all' => Tab::make(__('Toate'))->badge($count()),
            'active' => $tab(__('Active'), 'active'),
            'draft' => $tab(__('Ciorne'), 'draft'),
            'paused' => $tab(__('În pauză'), 'paused'),
            'expired' => $tab(__('Expirate'), 'expired'),
            'archived' => $tab(__('Arhivate'), 'archived'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
