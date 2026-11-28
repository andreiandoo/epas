<?php

namespace App\Filament\Marketplace\Resources\EmailLogResource\Pages;

use App\Filament\Marketplace\Resources\EmailLogResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ListEmailLogs extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = EmailLogResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Jurnal emailuri'));
    }

    /** Vederi pe rezultatul trimiterii, cu numarul de emailuri din fiecare. */
    public function getTabs(): array
    {
        $sent = ['sent', 'delivered', 'opened', 'clicked'];
        $failed = ['failed', 'bounced'];

        $count = fn (?array $statuses = null) => function () use ($statuses) {
            $query = static::getResource()::getEloquentQuery();
            if ($statuses !== null) {
                $query->whereIn('status', $statuses);
            }

            return number_format($query->count(), 0, ',', '.');
        };

        return [
            'all' => Tab::make(__('Toate'))->badge($count()),
            'sent' => Tab::make(__('Trimise'))
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', $sent))
                ->badge($count($sent)),
            'failed' => Tab::make(__('Eșuate'))
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', $failed))
                ->badge($count($failed)),
            'pending' => Tab::make(__('În așteptare'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'pending'))
                ->badge($count(['pending'])),
        ];
    }
}
