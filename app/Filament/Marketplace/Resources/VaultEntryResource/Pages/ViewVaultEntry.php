<?php

namespace App\Filament\Marketplace\Resources\VaultEntryResource\Pages;

use App\Filament\Marketplace\Resources\VaultEntryResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewVaultEntry extends ViewRecord
{
    // Fara TranslatesPageLabels: ambele trait-uri definesc getTitle().
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = VaultEntryResource::class;

    protected function recordChromeTitle(): string
    {
        return (string) $this->getRecord()->name;
    }

    protected function recordChromePills(): array
    {
        return $this->getRecord()->requires_2fa ? [[__('Necesită 2FA'), 'info']] : [];
    }

    protected function recordChromeMeta(): array
    {
        $url = $this->getRecord()->url;

        return [$url ? (parse_url($url, PHP_URL_HOST) ?: $url) : null];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make(),
            Actions\DeleteAction::make(),
        ];
    }
}
