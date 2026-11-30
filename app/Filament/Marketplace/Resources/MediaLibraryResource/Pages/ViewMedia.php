<?php

namespace App\Filament\Marketplace\Resources\MediaLibraryResource\Pages;

use App\Filament\Marketplace\Resources\MediaLibraryResource;
use App\Models\MediaLibrary;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Support\Htmlable;

class ViewMedia extends ViewRecord
{
    // Fara TranslatesPageLabels: ambele trait-uri definesc getTitle().
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = MediaLibraryResource::class;

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record->filename ?? __('Vizualizare Media'));
    }

    protected function recordChromePills(): array
    {
        return isset($this->record->metadata['compressed_at']) ? [[__('Comprimat'), 'ok']] : [];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            $r->collection,
            $r->human_readable_size,
            $r->width && $r->height ? $r->width . '×' . $r->height : null,
            $r->created_at?->format('d.m.Y'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('download')
                ->label(__('Descarcă'))
                ->icon('heroicon-o-arrow-down-tray')
                ->color('primary')
                ->url(fn () => $this->record->url)
                ->openUrlInNewTab(),

            Actions\Action::make('copy_url')
                ->label(__('Copiază URL'))
                ->icon('heroicon-o-clipboard-document')
                ->color('gray')
                ->action(function () {
                    Notification::make()
                        ->title(__('URL Copiat'))
                        ->body(__('URL-ul fișierului a fost copiat în clipboard.'))
                        ->success()
                        ->send();
                })
                ->extraAttributes([
                    'x-data' => '{}',
                    'x-on:click' => 'navigator.clipboard.writeText(' . json_encode((string) ($this->record->url ?? ''), JSON_UNESCAPED_SLASHES | JSON_HEX_APOS) . ')',
                ]),

            Actions\DeleteAction::make()
                ->label(__('Șterge'))
                ->requiresConfirmation()
                ->modalHeading(__('Șterge Media'))
                ->modalDescription(__('Sigur dorești să ștergi acest fișier media? Această acțiune nu poate fi anulată.'))
                ->modalIcon('heroicon-o-exclamation-triangle'),
        ];
    }
}
