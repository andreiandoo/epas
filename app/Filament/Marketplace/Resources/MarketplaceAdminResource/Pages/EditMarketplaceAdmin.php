<?php

namespace App\Filament\Marketplace\Resources\MarketplaceAdminResource\Pages;

use App\Filament\Marketplace\Resources\MarketplaceAdminResource;
use App\Models\MarketplaceAdmin;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditMarketplaceAdmin extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = MarketplaceAdminResource::class;

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record?->name ?: $this->record?->email ?: '');
    }

    protected function recordChromePills(): array
    {
        $r = $this->record;
        if (! $r) {
            return [];
        }

        $role = (string) $r->role;
        $pills = [[(string) (MarketplaceAdmin::roles()[$role] ?? $role), $role === 'super_admin' ? 'bad' : 'info']];
        $pills[] = match ((string) $r->status) {
            'active' => [__('Activ'), 'ok'],
            'suspended' => [__('Suspendat'), 'bad'],
            default => [__('Inactiv'), 'mute'],
        };

        return $pills;
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            $r?->email ? (string) $r->email : null,
            $r?->phone ? (string) $r->phone : null,
            $r?->last_login_at ? __('Ultima autentificare') . ' ' . $r->last_login_at->format('d.m.Y H:i') : null,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            MarketplaceAdminResource::deactivateAction(),
            MarketplaceAdminResource::activateAction(),
            Actions\ActionGroup::make([
                Actions\DeleteAction::make(),
            ])
                ->label(__('Mai multe'))
                ->icon('heroicon-m-ellipsis-horizontal')
                ->color('gray')
                ->button(),
        ];
    }
}
