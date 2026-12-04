<?php

namespace App\Filament\Marketplace\Resources\SeatingLayoutResource\Pages;

use App\Filament\Marketplace\Resources\SeatingLayoutResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\View\TablesRenderHook;
use Illuminate\Contracts\Support\Htmlable;

class ListSeatingLayouts extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = SeatingLayoutResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Hărți'));
    }

    /** Stare + Sursă as always-visible filters at the left of the table toolbar. */
    public function boot(): void
    {
        FilamentView::registerRenderHook(
            TablesRenderHook::TOOLBAR_START,
            fn (): string => view('filament.marketplace.seating.layout-quick-filters', [
                'groups' => [
                    'status' => [__('Stare'), ['' => __('Toate'), 'published' => __('Publicat'), 'draft' => __('Draft')]],
                    'source' => [__('Sursă'), ['' => __('Toate'), '1' => __('Proprii'), '0' => __('Biblioteca Tixello')]],
                ],
                'state' => [
                    'status' => (string) ($this->tableFilters['status']['value'] ?? ''),
                    'source' => $this->ternaryState($this->tableFilters['source']['value'] ?? null),
                ],
            ])->render(),
            scopes: static::class,
        );
    }

    public function setLayoutFilter(string $filter, string $value): void
    {
        if (! in_array($filter, ['status', 'source'], true)) {
            return;
        }

        $this->tableFilters[$filter]['value'] = $value === '' ? null : $value;
        $this->updatedTableFilters();
    }

    private function ternaryState(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label(__('Hartă nouă'))
                ->icon('heroicon-m-plus'),
        ];
    }
}
