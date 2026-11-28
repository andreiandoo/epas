<?php

namespace App\Filament\Marketplace\Resources\MarketplaceOrganizerTeamMemberResource\Pages;

use App\Filament\Marketplace\Resources\MarketplaceOrganizerTeamMemberResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditMarketplaceOrganizerTeamMember extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = MarketplaceOrganizerTeamMemberResource::class;

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record?->name ?: __('Membru echipă'));
    }

    protected function recordChromePills(): array
    {
        $r = $this->record;
        if (! $r) {
            return [];
        }

        $roles = ['admin' => __('Administrator'), 'manager' => __('Manager'), 'staff' => __('Staff')];

        return [
            match ((string) $r->status) {
                'active' => [__('Activ'), 'ok'],
                'pending' => [__('Invitat'), 'warn'],
                default => [__('Inactiv'), 'mute'],
            },
            [(string) ($roles[$r->role] ?? $r->role), 'info'],
        ];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            $r?->email ? (string) $r->email : null,
            $r?->organizer?->name ? __('Organizator') . ': ' . (string) $r->organizer->name : null,
            $r?->accepted_at ? __('Invitație acceptată') . ' ' . $r->accepted_at->timezone('Europe/Bucharest')->format('d.m.Y') : null,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('back_to_organizer')
                ->label(__('← Înapoi la echipa organizatorului'))
                ->color('gray')
                ->url(fn () => \App\Filament\Marketplace\Resources\OrganizerResource::getUrl('view', ['record' => $this->record?->marketplace_organizer_id]) . '?tab=echipa'),
            Actions\ActionGroup::make([
                Actions\DeleteAction::make()
                    ->label(__('Șterge membru'))
                    ->requiresConfirmation(),
            ])
                ->label(__('Mai multe'))
                ->icon('heroicon-m-ellipsis-horizontal')
                ->color('gray')
                ->button(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return \App\Filament\Marketplace\Resources\OrganizerResource::getUrl('view', ['record' => $this->record?->marketplace_organizer_id]) . '?tab=echipa';
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()
            ->success()
            ->title(__('Membru actualizat'))
            ->body(__('Modificările au fost salvate.'));
    }
}
