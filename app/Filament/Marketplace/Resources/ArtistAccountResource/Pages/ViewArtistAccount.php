<?php

namespace App\Filament\Marketplace\Resources\ArtistAccountResource\Pages;

use App\Filament\Marketplace\Resources\ArtistAccountResource;
use App\Filament\Marketplace\Resources\ArtistResource;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\HtmlString;

class ViewArtistAccount extends ViewRecord
{
    // HasRecordChrome defines getTitle, so no TranslatesPageLabels here.
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = ArtistAccountResource::class;

    protected function recordChromeTitle(): string
    {
        return trim((string) ($this->record?->full_name ?? ''));
    }

    protected function recordChromePills(): array
    {
        $r = $this->record;
        if (! $r) {
            return [];
        }

        $pills = [match ($r->status) {
            'pending' => [__('În review'), 'warn'],
            'active' => [__('Activ'), 'ok'],
            'rejected' => [__('Respins'), 'bad'],
            'suspended' => [__('Suspendat'), 'mute'],
            default => [(string) $r->status, 'mute'],
        }];
        if (! $r->isEmailVerified()) {
            $pills[] = [__('Email neconfirmat'), 'bad'];
        }

        return $pills;
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;
        if (! $r) {
            return [];
        }

        $claims = null;
        if ($r->artist_id && $r->artist) {
            $url = ArtistResource::getUrl('edit', ['record' => $r->artist_id]);
            $claims = new HtmlString(e(__('revendică')) . ' <a href="' . e($url) . '">' . e($r->artist->name) . '</a>');
        }

        return [
            $r->email,
            $r->phone,
            $claims,
            $r->claim_submitted_at ? __('aplicat') . ' ' . $r->claim_submitted_at->format('d.m.Y') : null,
        ];
    }

    /**
     * Same lifecycle actions as the table row. Each action's own ->visible()
     * gates by status; the state's main buttons stay visible (pending: Aprobă +
     * Respinge, active: Suspendă, suspended: Reactivează), the rest sits under
     * "Mai multe".
     */
    protected function getHeaderActions(): array
    {
        $primary = [];
        $more = [];
        foreach (ArtistAccountResource::getRecordActionsForPage() as $action) {
            match ($action->getName()) {
                'approve' => $primary[0] = $action->color('primary'),
                'reject' => $primary[1] = $action->color('gray'),
                'suspend' => $primary[2] = $action,
                'reactivate' => $primary[3] = $action,
                default => $more[] = $action,
            };
        }
        ksort($primary);

        return [
            ...array_values($primary),
            ActionGroup::make($more)
                ->label(__('Mai multe'))
                ->icon('heroicon-m-chevron-down')
                ->iconPosition(\Filament\Support\Enums\IconPosition::After)
                ->color('gray')
                ->button(),
        ];
    }
}
