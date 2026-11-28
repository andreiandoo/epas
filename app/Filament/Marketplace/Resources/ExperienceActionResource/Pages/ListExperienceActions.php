<?php

namespace App\Filament\Marketplace\Resources\ExperienceActionResource\Pages;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\ExperienceActionResource;
use App\Models\Gamification\ExperienceAction;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;

class ListExperienceActions extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;
    use HasMarketplaceContext;

    protected static string $resource = ExperienceActionResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Acțiuni XP'));
    }

    public function getTabs(): array
    {
        $count = fn (?bool $active = null) => fn () => static::getResource()::getEloquentQuery()
            ->when($active !== null, fn ($q) => $q->where('is_active', $active))
            ->count();

        return [
            'all' => Tab::make(__('Toate'))
                ->badge($count()),
            'active' => Tab::make(__('Active (listă)'))
                ->modifyQueryUsing(fn ($query) => $query->where('is_active', true))
                ->badge($count(true)),
            'inactive' => Tab::make(__('Inactive (listă)'))
                ->modifyQueryUsing(fn ($query) => $query->where('is_active', false))
                ->badge($count(false)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label(__('Acțiune nouă'))
                ->icon('heroicon-m-plus'),
            Actions\Action::make('create_defaults')
                ->label(__('Create Default Actions'))
                ->action(function () {
                    $marketplaceClientId = static::getMarketplaceClientId();
                    if ($marketplaceClientId) {
                        ExperienceAction::createDefaultsForMarketplace($marketplaceClientId);
                    }
                    $this->redirect(ExperienceActionResource::getUrl());
                })
                ->requiresConfirmation()
                ->color('gray'),
        ];
    }
}
