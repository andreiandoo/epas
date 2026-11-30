<?php

namespace App\Filament\Marketplace\Resources\EventResource\Pages;

use App\Filament\Concerns\HasEventImport;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\EventResource;
use App\Models\MarketplaceOrganizer;
use App\Models\Tenant;
use Filament\Forms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Resources\Pages\Page;

class ImportEvents extends Page implements HasForms
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;

    use InteractsWithForms;
    use HasEventImport;
    use HasMarketplaceContext;

    protected static string $resource = EventResource::class;
    protected static ?string $title = 'Import Evenimente';
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-arrow-up-tray';
    protected static ?string $navigationLabel = 'Import Events';

    // Own copy of the shared view, so the Admin / Tenant import pages stay as they are.
    protected string $view = 'filament.marketplace.pages.import-events';

    /**
     * Same components as the shared form, grouped into cards: source, event, venue & artists,
     * taxonomies & commission (folded). Anything not recognised is kept, at the end.
     */
    public function eventSetupForm(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema
    {
        $source = [];
        $event = [];
        $venue = [];
        $extra = [];
        $rest = [];
        $sourceFields = ['marketplace_organizer_id', 'tenant_id', 'import_existing', 'existing_event_id', 'external_platform_name'];

        foreach ($this->eventSetupComponents() as $component) {
            $name = $component instanceof \Filament\Forms\Components\Field ? $component->getName() : null;
            $heading = $component instanceof \Filament\Schemas\Components\Section ? (string) $component->getHeading() : null;

            if ($name !== null && in_array($name, $sourceFields, true)) {
                $source[] = $component;
            } elseif ($component instanceof \Filament\Schemas\Components\Grid) {
                $source[] = $component; // import source + event status
            } elseif ($heading === 'Detalii eveniment') {
                $event[] = $component;
            } elseif ($heading === 'Locație și artiști') {
                $venue[] = $component;
            } elseif (in_array($heading, ['Taxonomii', 'Comision sursă externă'], true)) {
                $extra[] = $component;
            } else {
                $rest[] = $component;
            }
        }

        $card = fn (string $title, array $items, bool $collapsed = false) => \Filament\Schemas\Components\Section::make(__($title))
            ->schema($items)
            ->collapsible($collapsed)
            ->collapsed($collapsed);

        return $schema
            ->statePath('eventFormData')
            ->schema(array_values(array_filter([
                $source ? $card('Sursa', $source) : null,
                ...$event,
                ...$venue,
                $extra ? $card('Taxonomii și comision', $extra, true) : null,
                ...$rest,
            ])));
    }

    protected function resolveImportTenantId(): ?int
    {
        $tenantId = $this->eventFormData['tenant_id'] ?? null;
        if ($tenantId) {
            return (int) $tenantId;
        }

        $client = static::getMarketplaceClient();
        if ($client) {
            // Try allowed_tenants first
            $allowedTenants = $client->allowed_tenants ?? [];
            if (!empty($allowedTenants)) {
                $firstTenantId = is_array($allowedTenants) ? ($allowedTenants[0] ?? null) : null;
                if ($firstTenantId) return (int) $firstTenantId;
            }
        }

        return Tenant::first()?->id;
    }

    protected function getForms(): array
    {
        return [
            'eventSetupForm',
        ];
    }

    protected function getExtraEventFormFields(): array
    {
        $marketplace = static::getMarketplaceClient();

        return [
            Forms\Components\Select::make('marketplace_organizer_id')
                ->label(__('Organizator'))
                ->searchable()
                ->preload()
                ->options(function () use ($marketplace) {
                    if (!$marketplace) return [];
                    return MarketplaceOrganizer::where('marketplace_client_id', $marketplace->id)
                        ->orderBy('name')
                        ->get()
                        ->mapWithKeys(fn ($o) => [$o->id => ($o->company_name ?? $o->name ?? 'Organizator #' . $o->id)])
                        ->toArray();
                })
                ->required(),

            Forms\Components\Hidden::make('tenant_id')
                ->default(fn () => $this->resolveImportTenantId()),
        ];
    }
}
