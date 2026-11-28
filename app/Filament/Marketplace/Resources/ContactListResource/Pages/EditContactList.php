<?php

namespace App\Filament\Marketplace\Resources\ContactListResource\Pages;

use App\Filament\Marketplace\Resources\ContactListResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;

class EditContactList extends EditRecord
{
    // Fara TranslatesPageLabels: ambele trait-uri definesc getTitle().
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = ContactListResource::class;

    public function boot(): void
    {
        FilamentView::registerRenderHook(
            PanelsRenderHook::PAGE_START,
            fn (): string => view('filament.marketplace.comms.edit-styles')->render(),
            scopes: static::class,
        );
    }

    protected function recordChromeTitle(): string
    {
        return (string) $this->record->name;
    }

    protected function recordChromePills(): array
    {
        return [
            $this->record->isDynamic() ? [__('Dinamică'), 'info'] : [__('Manuală'), 'mute'],
            $this->record->is_active ? [__('Activă'), 'ok'] : [__('Inactivă'), 'mute'],
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('sync_subscribers')
                ->label(__('Sync Subscribers'))
                ->icon('heroicon-o-arrow-path')
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading(__('Sync Subscribers'))
                ->modalDescription(__('This will add all customers matching the current rules to this list. Existing subscribers will not be removed.'))
                ->visible(fn () => $this->record->isDynamic())
                ->action(function () {
                    $added = $this->record->syncSubscribers();
                    \Filament\Notifications\Notification::make()
                        ->title(__('Sync Complete'))
                        ->body(__(':count abonați noi adăugați.', ['count' => $added]))
                        ->success()
                        ->send();
                }),
            Actions\Action::make('manage_subscribers')
                ->label(__('Gestionează abonații'))
                ->icon('heroicon-o-users')
                ->color('gray')
                ->url(fn () => ContactListResource::getUrl('subscribers', ['record' => $this->record])),
            Actions\DeleteAction::make()->outlined(),
        ];
    }

    protected function afterSave(): void
    {
        // Handle adding subscribers from the form
        $data = $this->form->getState();

        if (!empty($data['add_subscribers'])) {
            foreach ($data['add_subscribers'] as $customerId) {
                $this->record->addSubscriber($customerId);
            }
        }

        // If dynamic list, sync after save
        if ($this->record->isDynamic()) {
            $this->record->syncSubscribers();
        }
    }
}
