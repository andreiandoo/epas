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

    public function getSubheading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        $client = PassProductResource::getMarketplaceClient();

        if (! $client) {
            return null;
        }

        $text = 'Vânzare: ' . PassMode::LABELS[PassMode::get($client)]
            . ' · Rezervări: ' . PassMode::LABELS[PassMode::get($client, PassMode::RESERVATIONS)];

        return new \Illuminate\Support\HtmlString('<span style="display:block;font-size:14px;line-height:20px">' . e($text) . '</span>');
    }

    protected function getHeaderActions(): array
    {
        $client = fn () => PassProductResource::getMarketplaceClient();

        return [
            Actions\Action::make('passMode')
                ->label('Pornește / oprește')
                ->icon('heroicon-o-power')
                ->color('gray')
                ->modalHeading('Abonamente: vânzare și rezervări')
                ->modalDescription('Se aplică tuturor abonamentelor de pe acest marketplace. Cele deja cumpărate rămân valabile, iar rezervările făcute nu se anulează.')
                ->fillForm(fn () => [
                    'mode'         => $client() ? PassMode::get($client()) : PassMode::OFF,
                    'reservations' => $client() ? PassMode::get($client(), PassMode::RESERVATIONS) : PassMode::OFF,
                ])
                ->schema([
                    Forms\Components\Radio::make('mode')->label('Vânzarea')->options(PassMode::LABELS)->required(),
                    Forms\Components\Radio::make('reservations')->label('Rezervările din abonament')->options(PassMode::LABELS)->required(),
                ])
                ->action(function (array $data) use ($client) {
                    if (!$client()) {
                        return;
                    }
                    $target = $client();
                    PassMode::set($target, $data['mode']);
                    PassMode::set($target, $data['reservations'], PassMode::RESERVATIONS);
                    Notification::make()->success()->title('Setările abonamentelor au fost salvate')->send();
                }),
            Actions\Action::make('testLink')
                ->label('Deschide linkul de test')
                ->icon('heroicon-o-beaker')
                ->color('warning')
                ->visible(fn () => $client() && in_array(PassMode::TEST, [
                    PassMode::get($client()), PassMode::get($client(), PassMode::RESERVATIONS),
                ], true))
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
