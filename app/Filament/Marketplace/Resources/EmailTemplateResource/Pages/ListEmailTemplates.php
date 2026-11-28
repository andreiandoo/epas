<?php

namespace App\Filament\Marketplace\Resources\EmailTemplateResource\Pages;

use App\Filament\Marketplace\Resources\EmailTemplateResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ListEmailTemplates extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = EmailTemplateResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Șabloane email'));
    }

    /** Vederi pe activare, cu numarul de sabloane din fiecare. */
    public function getTabs(): array
    {
        $count = fn (?bool $active = null) => function () use ($active) {
            $query = static::getResource()::getEloquentQuery();
            if ($active !== null) {
                $query->where('is_active', $active);
            }

            return number_format($query->count(), 0, ',', '.');
        };

        return [
            'all' => Tab::make(__('Toate'))->badge($count()),
            'active' => Tab::make(__('Active (listă)'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_active', true))
                ->badge($count(true)),
            'inactive' => Tab::make(__('Inactive (listă)'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_active', false))
                ->badge($count(false)),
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
