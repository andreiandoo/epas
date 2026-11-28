<?php

namespace App\Filament\Marketplace\Resources\ArtistAccountResource\Pages;

use App\Filament\Marketplace\Resources\ArtistAccountResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class ListArtistAccounts extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = ArtistAccountResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        $pendingCount = number_format(
            static::getResource()::getEloquentQuery()->where('status', 'pending')->count()
        );
        $totalCount = number_format(static::getResource()::getEloquentQuery()->count(), 0, ',', '.');

        return new HtmlString(
            e(__('Conturi Artist')) . ' <span class="ep-lst-count">' . $totalCount . '</span> '
            . ($pendingCount > 0
                ? '<span class="ml-1 inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-sm font-medium text-amber-700 dark:bg-amber-500/20 dark:text-amber-400">' . e($pendingCount . ' ' . __('în review')) . '</span>'
                : '')
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label(__('Cont nou'))
                ->icon('heroicon-m-plus'),
        ];
    }

    /** Status views with counts; "În review" is first, so it opens by default (as the old status filter did). */
    public function getTabs(): array
    {
        $count = fn (?string $status = null) => function () use ($status) {
            $query = static::getResource()::getEloquentQuery();
            if ($status !== null) {
                $query->where('status', $status);
            }

            return number_format($query->count(), 0, ',', '.');
        };

        return [
            'pending' => Tab::make(__('În review'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'pending'))
                ->badge($count('pending')),
            'active' => Tab::make(__('Active (listă)'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'active'))
                ->badge($count('active')),
            'rejected' => Tab::make(__('Respinse'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'rejected'))
                ->badge($count('rejected')),
            'suspended' => Tab::make(__('Suspendate'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'suspended'))
                ->badge($count('suspended')),
            'all' => Tab::make(__('Toate'))
                ->badge($count()),
        ];
    }
}
