<?php

namespace App\Filament\Marketplace\Resources\PartnerAdResource\Pages;

use App\Filament\Marketplace\Resources\PartnerAdResource;
use App\Services\Partners\PartnerAds;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListPartnerAds extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = PartnerAdResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Reclame parteneri'));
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
                ->modifyQueryUsing(fn ($query) => $query->where('status', \App\Models\PartnerAd::STATUS_ACTIVE))
                ->badge($count(\App\Models\PartnerAd::STATUS_ACTIVE)),
            'paused' => \Filament\Schemas\Components\Tabs\Tab::make(__('Pe pauză'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', \App\Models\PartnerAd::STATUS_PAUSED))
                ->badge($count(\App\Models\PartnerAd::STATUS_PAUSED)),
            'draft' => \Filament\Schemas\Components\Tabs\Tab::make(__('Ciorne'))
                ->modifyQueryUsing(fn ($query) => $query->where('status', \App\Models\PartnerAd::STATUS_DRAFT))
                ->badge($count(\App\Models\PartnerAd::STATUS_DRAFT)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('syncFormats')
                ->label(__('Actualizează zonele'))
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->action(function () {
                    $partners = PartnerAdResource::adPartners();

                    if ($partners->isEmpty()) {
                        Notification::make()
                            ->title(__('Niciun partener nu are adresa API pentru reclame'))
                            ->body(__('Completeaz-o în Parteneri media → Reclame.'))
                            ->warning()
                            ->send();

                        return;
                    }

                    foreach ($partners as $partner) {
                        try {
                            $count = app(PartnerAds::class)->syncFormats($partner);
                            Notification::make()
                                ->title("{$partner->name}: {$count} modele de reclamă")
                                ->success()
                                ->send();
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title("{$partner->name}: zonele nu s-au putut citi")
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }
                }),
            Actions\CreateAction::make()
                ->label(__('Reclamă nouă'))
                ->icon('heroicon-m-plus'),
        ];
    }
}
