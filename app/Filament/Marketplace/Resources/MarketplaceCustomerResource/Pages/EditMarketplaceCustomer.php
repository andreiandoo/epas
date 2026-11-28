<?php

namespace App\Filament\Marketplace\Resources\MarketplaceCustomerResource\Pages;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Concerns\HasRecordChrome;
use App\Filament\Marketplace\Resources\MarketplaceCustomerResource;
use App\Filament\Marketplace\Resources\MarketplaceCustomerResource\Concerns\HasCustomerChrome;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Hash;

class EditMarketplaceCustomer extends EditRecord
{
    use HasRecordChrome;
    use HasCustomerChrome;
    use HasMarketplaceContext;

    protected static string $resource = MarketplaceCustomerResource::class;

    protected function recordChromeTitle(): string
    {
        return $this->customerDisplayName();
    }

    protected function recordChromePills(): array
    {
        $pills = [$this->customerStatusPill($this->record?->email_verified_at !== null)];

        $source = $this->record?->settings['imported_from'] ?? null;
        if (! empty($source)) {
            $pills[] = [__('Importat din :source', ['source' => $source]), 'mute'];
        }

        return $pills;
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            $r?->email,
            ((int) $r?->total_orders === 1 ? __('1 comandă') : __(':n comenzi', ['n' => (int) $r?->total_orders])) . ' · ' . number_format((float) $r?->total_spent, 2, ',', '.') . ' RON',
            $r?->last_login_at ? __('ultimul login') . ' ' . $r->last_login_at->diffForHumans() : null,
            $this->recordChromeCode((string) $r?->id, 'ID '),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('viewProfile')
                ->label(__('Profil client'))
                ->icon('heroicon-o-user-circle')
                ->color('gray')
                ->url(fn () => static::getResource()::getUrl('view', ['record' => $this->record])),
            ...$this->customerListActions(),
            $this->customerMoreGroup('edit', withDelete: true),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // The password fields are not dehydrated, so read them from the raw form state.
        // No email to the customer on an admin password change (owner's decision).
        $newPassword = (string) ($this->data['new_password'] ?? '');

        if ($newPassword !== '') {
            $this->record->password = Hash::make($newPassword);
            $this->record->wp_password_hash = null;
            $this->record->save();

            $linkedUpdated = rescue(fn () => app(\App\Services\Marketplace\AccountPasswordSync::class)
                ->applyToAll($this->record->marketplace_client_id, $this->record->email, $newPassword, $this->record), []);

            $this->data['new_password'] = null;
            $this->data['new_password_confirmation'] = null;

            Notification::make()
                ->title(__('Parola a fost schimbată'))
                ->body($linkedUpdated ? \App\Services\Marketplace\AccountPasswordSync::appliedNotice($linkedUpdated) : null)
                ->success()
                ->send();
        }

        unset($data['new_password'], $data['new_password_confirmation']);

        return $data;
    }
}
