<?php

namespace App\Filament\Marketplace\Resources\TaxTemplateResource\Pages;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\TaxTemplateResource;
use Filament\Actions;
use Filament\Forms;
use Filament\Schemas;
use Filament\Resources\Pages\ListRecords;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ListTaxTemplates extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    use HasMarketplaceContext;

    protected static string $resource = TaxTemplateResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Doc Templates'));
    }

    /** Tipurile de document se aduna intr-un meniu, ca sa nu aglomereze bara. */
    protected function listTodoTabKeys(): array
    {
        return array_map(fn ($type) => 'type_' . $type, array_keys(\App\Models\MarketplaceTaxTemplate::TYPES));
    }

    protected function listTodoTabsLabel(): string
    {
        return __('Tip document');
    }

    public function getTabs(): array
    {
        $count = fn (?callable $mod = null) => function () use ($mod) {
            $query = static::getResource()::getEloquentQuery();
            if ($mod) {
                $mod($query);
            }

            return number_format($query->count(), 0, ',', '.');
        };
        $active = fn (Builder $query) => $query->where('is_active', true);
        $inactive = fn (Builder $query) => $query->where('is_active', false);

        $tabs = [
            'all' => Tab::make(__('Toate'))->badge($count()),
            'active' => Tab::make('Active (listă)')->modifyQueryUsing($active)->badge($count($active)),
            'inactive' => Tab::make('Inactive (listă)')->modifyQueryUsing($inactive)->badge($count($inactive)),
        ];
        foreach (\App\Models\MarketplaceTaxTemplate::TYPES as $type => $label) {
            $mod = fn (Builder $query) => $query->where('type', $type);
            $tabs['type_' . $type] = Tab::make($label)->modifyQueryUsing($mod)->badge($count($mod));
        }

        return $tabs;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('contractSettings')
                ->label(__('Contract Settings'))
                ->icon('heroicon-o-cog-6-tooth')
                ->color('gray')
                ->modalHeading(__('Contract & Document Settings'))
                ->modalDescription(__('Configure contract numbering and upload your signature image.'))
                ->modalWidth('lg')
                ->form([
                    Schemas\Components\Section::make(__('Contract Numbering'))
                        ->description(__('Set the next contract number. Each generated organizer contract will use this number and auto-increment it.'))
                        ->schema([
                            Forms\Components\TextInput::make('next_contract_number')
                                ->label(__('Next Contract Number'))
                                ->numeric()
                                ->minValue(1)
                                ->required()
                                ->helperText(__('This number will be used for the next generated contract, then auto-incremented.')),
                        ]),
                    Schemas\Components\Section::make(__('Signature Image'))
                        ->description(__('Upload a signature image to use in contracts via the {{marketplace_signature_image}} variable.'))
                        ->schema([
                            Forms\Components\FileUpload::make('signature_image')
                                ->label(__('Signature Image'))
                                ->image()
                                ->disk('public')
                                ->directory('marketplace-signatures')
                                ->maxSize(1024) // 1MB
                                ->helperText(__('Upload a PNG/JPG signature image (max 1MB). Use {{marketplace_signature_image}} in your template to place it.')),
                        ]),
                ])
                ->fillForm(function () {
                    $marketplace = static::getMarketplaceClient();
                    return [
                        'next_contract_number' => $marketplace?->next_contract_number ?? 1,
                        'signature_image' => $marketplace?->signature_image,
                    ];
                })
                ->action(function (array $data) {
                    $marketplace = static::getMarketplaceClient();
                    if (!$marketplace) {
                        return;
                    }

                    $updateData = [
                        'next_contract_number' => (int) $data['next_contract_number'],
                    ];

                    // Handle signature image
                    if (array_key_exists('signature_image', $data)) {
                        $updateData['signature_image'] = $data['signature_image'];
                    }

                    $marketplace->update($updateData);

                    Notification::make()
                        ->title(__('Settings saved'))
                        ->body("Next contract number: {$data['next_contract_number']}")
                        ->success()
                        ->send();
                }),

            Actions\CreateAction::make(),
        ];
    }
}
