<?php

namespace App\Filament\Marketplace\Resources\PassProductResource\Pages;

use App\Filament\Marketplace\Resources\PassProductResource;
use App\Services\Passes\PassMode;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListPassProducts extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;

    protected static string $resource = PassProductResource::class;

    public function getSubheading(): ?string
    {
        $client = PassProductResource::getMarketplaceClient();

        return $client ? 'Vânzarea de abonamente: ' . PassMode::LABELS[PassMode::get($client)] : null;
    }

    protected function getHeaderActions(): array
    {
        $client = fn () => PassProductResource::getMarketplaceClient();

        return [
            Actions\Action::make('passMode')
                ->label('Pornește / oprește vânzarea')
                ->icon('heroicon-o-power')
                ->color('gray')
                ->modalHeading('Vânzarea de abonamente')
                ->modalDescription('Se aplică tuturor abonamentelor de pe acest marketplace. Cele deja cumpărate rămân valabile.')
                ->fillForm(fn () => ['mode' => $client() ? PassMode::get($client()) : PassMode::OFF])
                ->schema([
                    Forms\Components\Radio::make('mode')->hiddenLabel()->options(PassMode::LABELS)->required(),
                ])
                ->action(function (array $data) use ($client) {
                    if (!$client()) {
                        return;
                    }
                    PassMode::set($client(), $data['mode']);
                    Notification::make()->success()->title('Vânzare: ' . PassMode::LABELS[$data['mode']])->send();
                }),
            Actions\Action::make('testLink')
                ->label('Deschide linkul de test')
                ->icon('heroicon-o-beaker')
                ->color('warning')
                ->visible(fn () => $client() && PassMode::get($client()) === PassMode::TEST)
                ->url(function () use ($client) {
                    if (!$client()) {
                        return null;
                    }
                    $domain = rtrim((string) $client()->domain, '/');
                    if ($domain !== '' && !str_starts_with($domain, 'http')) {
                        $domain = 'https://' . $domain;
                    }

                    return $domain . '/abonamente?test=' . PassMode::testKey($client());
                }, shouldOpenInNewTab: true),
            Actions\CreateAction::make(),
        ];
    }
}
