<?php

namespace App\Filament\Marketplace\Resources\MarketplaceCustomerResource\Concerns;

use App\Filament\Marketplace\Resources\MarketplaceCustomerResource;
use App\Filament\Marketplace\Resources\OrderResource;
use App\Filament\Marketplace\Resources\TicketResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;

/**
 * Shared bits of the customer view / edit pages: page styles and the header actions
 * (Orders, Tickets and the "Mai multe" menu) that are the same on both pages.
 * Use together with HasRecordChrome.
 */
trait HasCustomerChrome
{
    public function bootHasCustomerChrome(): void
    {
        FilamentView::registerRenderHook(
            PanelsRenderHook::PAGE_START,
            fn (): string => view('filament.marketplace.customers.styles')->render(),
            scopes: static::class,
        );
    }

    /** Full name, or the email when the name is empty. */
    protected function customerDisplayName(): string
    {
        $name = trim(($this->record?->first_name ?? '') . ' ' . ($this->record?->last_name ?? ''));

        return $name !== '' ? $name : (string) ($this->record?->email ?? __('Client'));
    }

    /** Status pill; "Activ | email verificat" in one pill when the email is verified. */
    protected function customerStatusPill(bool $emailVerified): array
    {
        $suspended = $this->record?->status === 'suspended';
        $label = $suspended ? __('Suspendat') : __('Activ');
        if ($emailVerified) {
            $label .= ' | ' . __('email verificat');
        }

        return [$label, $suspended ? 'bad' : 'ok'];
    }

    /** "Comenzi" and "Bilete": the lists filtered on this customer (same URLs as before). */
    protected function customerListActions(): array
    {
        return [
            Actions\Action::make('view_orders')
                ->label(__('Comenzi'))
                ->icon('heroicon-o-shopping-bag')
                ->color('gray')
                ->url(fn () => OrderResource::getUrl('index', ['customer' => $this->record->id])),
            Actions\Action::make('view_tickets')
                ->label(__('Bilete'))
                ->icon('heroicon-o-ticket')
                ->color('gray')
                ->url(fn () => TicketResource::getUrl('index', ['customer' => $this->record->id])),
        ];
    }

    /**
     * "Mai multe" menu: send email, re-detect city, suspend / reactivate (+ delete on the edit page).
     *
     * @param  string  $returnPage  resource page to come back to after re-detecting the city
     */
    protected function customerMoreGroup(string $returnPage, bool $withDelete = false): Actions\ActionGroup
    {
        $items = [
            Actions\Action::make('send_email')
                ->label(__('Trimite email'))
                ->icon('heroicon-o-envelope')
                ->color('gray')
                ->url(fn () => 'mailto:' . $this->record->email),
            Actions\Action::make('detectCity')
                ->label(__('Re-detectează oraș'))
                ->icon('heroicon-o-map')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading(__('Re-detectează oraș'))
                ->modalDescription(__('Recalculează distribuția de orașe pentru acest client din istoricul de comenzi.'))
                ->modalSubmitActionLabel(__('Recalculează'))
                ->action(function () use ($returnPage) {
                    $exitCode = \Illuminate\Support\Facades\Artisan::call('customers:detect-cities', [
                        '--marketplace' => $this->record->marketplace_client_id,
                        '--customer' => $this->record->id,
                    ]);
                    if ($exitCode !== 0) {
                        Notification::make()->title(__('Detectarea a eșuat'))->danger()->send();

                        return;
                    }
                    Notification::make()->title(__('Oraș re-detectat'))
                        ->body(__('Reîncarcă pagina ca să vezi noua distribuție.'))
                        ->success()->send();
                    $this->redirect(MarketplaceCustomerResource::getUrl($returnPage, ['record' => $this->record]));
                }),
            Actions\Action::make('suspend')
                ->label(__('Suspendă clientul'))
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn () => $this->record->status === 'active')
                ->action(fn () => $this->changeCustomerStatus('suspended')),
            Actions\Action::make('reactivate')
                ->label(__('Reactivează clientul'))
                ->icon('heroicon-o-arrow-path')
                ->color('success')
                ->visible(fn () => $this->record->status === 'suspended')
                ->action(fn () => $this->changeCustomerStatus('active')),
        ];

        if ($withDelete) {
            $items[] = Actions\DeleteAction::make();
        }

        return Actions\ActionGroup::make($items)
            ->label(__('Mai multe'))
            ->icon('heroicon-m-chevron-down')
            ->iconPosition(\Filament\Support\Enums\IconPosition::After)
            ->color('gray')
            ->button();
    }

    protected function changeCustomerStatus(string $status): void
    {
        $old = $this->record->status;
        $this->record->update(['status' => $status]);

        if ($old !== $status) {
            activity('marketplace')
                ->performedOn($this->record)
                ->causedBy(\Illuminate\Support\Facades\Auth::guard('marketplace_admin')->user())
                ->withProperties(['old' => ['status' => $old], 'new' => ['status' => $status]])
                ->log($status === 'suspended' ? 'Client suspendat' : 'Client reactivat');
        }

        // The edit form still holds the old value of the status select.
        if (method_exists($this, 'refreshFormData')) {
            $this->refreshFormData(['status']);
        }
    }
}
