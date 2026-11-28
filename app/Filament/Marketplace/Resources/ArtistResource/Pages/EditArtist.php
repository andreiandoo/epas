<?php

namespace App\Filament\Marketplace\Resources\ArtistResource\Pages;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\ArtistResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

class EditArtist extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome {
        getHeading as protected chromeHeading;
    }

    use HasMarketplaceContext;

    protected static string $resource = ArtistResource::class;

    protected bool $shouldClose = false;

    /**
     * Resolve the record without applying the country filter from getEloquentQuery().
     * Only enforce that the artist is actually a partner of the current marketplace.
     */
    public function resolveRecord(int|string $key): \Illuminate\Database\Eloquent\Model
    {
        $marketplace = static::getMarketplaceClient();

        $artist = \App\Models\Artist::whereHas(
            'marketplaceClients',
            fn ($q) => $q->where('marketplace_artist_partners.marketplace_client_id', $marketplace?->id)
        )->find($key);

        if (!$artist) {
            abort(404);
        }

        return $artist;
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $marketplace = static::getMarketplaceClient();
        if ($marketplace) {
            $pivot = $this->record->marketplaceClients()
                ->where('marketplace_artist_partners.marketplace_client_id', $marketplace->id)
                ->first();
            $data['partner_notes'] = $pivot?->pivot?->partner_notes;
        }
        return $data;
    }

    protected function afterSave(): void
    {
        $marketplace = static::getMarketplaceClient();
        if ($marketplace) {
            $this->record->marketplaceClients()->syncWithoutDetaching([
                $marketplace->id => [
                    'is_partner' => true,
                    'partner_notes' => $this->data['partner_notes'] ?? null,
                ],
            ]);
        }
    }

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record?->name ?? '');
    }

    public function getHeading(): string|Htmlable
    {
        $r = $this->record;
        $img = $r?->main_image_url ?: $r?->portrait_url;
        if (filled($img)) {
            $src = preg_match('#^https?://#i', (string) $img) ? $img : asset('storage/' . ltrim((string) $img, '/'));
            $avatar = '<span class="ep-art-av"><img src="' . e($src) . '" alt="" loading="lazy"></span>';
        } else {
            $initials = collect(preg_split('/\s+/u', trim((string) $r?->name)))
                ->filter()
                ->take(2)
                ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))
                ->implode('');
            $avatar = '<span class="ep-art-av" aria-hidden="true">' . e($initials !== '' ? $initials : '·') . '</span>';
        }

        return new HtmlString($avatar . $this->chromeHeading()->toHtml());
    }

    protected function recordChromePills(): array
    {
        $r = $this->record;
        if (! $r) {
            return [];
        }

        $pills = [$r->is_active ? [__('Activ'), 'ok'] : [__('Inactiv'), 'mute']];
        if ($r->is_featured) {
            $pills[] = [__('Promovat'), 'info'];
        }
        $type = $r->artistTypes
            ->map(fn ($t) => $t->getTranslation('name', 'ro') ?: $t->getTranslation('name', 'en'))
            ->filter()
            ->implode(', ');
        $genre = $r->artistGenres
            ->map(fn ($g) => $g->getTranslation('name', 'ro') ?: $g->getTranslation('name', 'en'))
            ->filter()
            ->first();
        $label = collect([$type, $genre])->filter()->implode(' · ');
        if ($label !== '') {
            $pills[] = [$label, 'mute'];
        }

        return $pills;
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;
        if (! $r) {
            return [];
        }

        $total = $r->events()->count();
        $upcoming = $r->events()->where('event_date', '>=', now())->count();
        $events = $total . ' ' . __('evenimente') . ($total > 0 ? ' · ' . __(':n viitoare', ['n' => $upcoming]) : '');

        return [
            collect([$r->city, $r->country])->filter()->implode(', '),
            $events,
            $this->recordChromeCode($r->slug, '/'),
            $r->spotify_monthly_listeners
                ? 'Spotify ' . ArtistResource::formatNumber((int) $r->spotify_monthly_listeners) . ' ' . __('ascultători')
                : null,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            // Only when the public address can be derived (marketplace domain + slug)
            Actions\Action::make('view_public')
                ->label(__('Pagina publică'))
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn () => ArtistResource::publicUrl($this->record), shouldOpenInNewTab: true)
                ->visible(fn () => ArtistResource::publicUrl($this->record) !== null),
            Actions\Action::make('view_events')
                ->label(__('Evenimente'))
                ->color('gray')
                ->url(fn () => \App\Filament\Marketplace\Resources\EventResource::getUrl('index', ['tableFilters[artist][value]' => $this->record->id])),
            Actions\Action::make('saveAndClose')
                ->label(__('Salvează și închide'))
                ->action(function () {
                    $this->shouldClose = true;
                    $this->save();
                })
                ->color('gray')
                ->icon('heroicon-o-check'),
        ];
    }

    protected function getRedirectUrl(): string
    {
        if ($this->shouldClose) {
            return $this->getResource()::getUrl('index');
        }

        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
