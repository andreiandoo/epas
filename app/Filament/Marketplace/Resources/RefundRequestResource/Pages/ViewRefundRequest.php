<?php

namespace App\Filament\Marketplace\Resources\RefundRequestResource\Pages;

use App\Filament\Marketplace\Resources\OrderResource;
use App\Filament\Marketplace\Resources\RefundRequestResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use Filament\Notifications\Notification;
use Illuminate\Support\HtmlString;

class ViewRefundRequest extends ViewRecord
{
    // Not together with TranslatesPageLabels: both define getTitle().
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = RefundRequestResource::class;

    // Read-only layout in the card style; the form schema stays on the resource.
    protected string $view = 'filament.marketplace.refund-requests.view-refund-request';

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record?->reference ?: __('Cerere retur'));
    }

    /** @return array{0: string, 1: string} */
    public function statusPill(): array
    {
        return match ($this->record?->status) {
            'pending' => [__('În așteptare'), 'warn'],
            'under_review' => [__('În analiză'), 'warn'],
            'approved' => [__('Aprobată'), 'ok'],
            'rejected' => [__('Respinsă'), 'bad'],
            'processing' => [__('În procesare'), 'warn'],
            'refunded' => [__('Rambursată'), 'ok'],
            'partially_refunded' => [__('Rambursată parțial'), 'warn'],
            'failed' => [__('Eșuată'), 'bad'],
            default => [ucfirst((string) $this->record?->status), 'mute'],
        };
    }

    protected function recordChromePills(): array
    {
        return $this->record ? [$this->statusPill()] : [];
    }

    public function typeLabel(): string
    {
        return match ($this->record?->type) {
            'full_refund' => __('Rambursare integrală'),
            'partial_refund' => __('Rambursare parțială'),
            'cancellation' => __('Anulare'),
            default => (string) $this->record?->type,
        };
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;
        if (! $r) {
            return [];
        }

        $order = $r->order_id
            ? new HtmlString('<a href="' . e(OrderResource::getUrl('view', ['record' => $r->order_id])) . '">' . e(__('Comanda') . ' #' . str_pad((string) $r->order_id, 6, '0', STR_PAD_LEFT)) . '</a>')
            : null;

        return [
            $r->customer?->full_name,
            $order,
            $r->organizer?->name,
            $this->typeLabel(),
            number_format((float) $r->requested_amount, 2, ',', '.') . ' ' . ($r->currency ?: 'RON'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('approve')
                ->icon('heroicon-o-check')
                ->color('success')
                ->form([
                    \Filament\Forms\Components\TextInput::make('approved_amount')
                        ->label(__('Approved Amount'))
                        ->numeric()
                        ->required()
                        ->default(fn () => $this->record->requested_amount)
                        ->prefix('RON'),
                    \Filament\Forms\Components\Textarea::make('notes')
                        ->label(__('Admin Notes')),
                ])
                ->visible(fn () => in_array($this->record->status, ['pending', 'under_review']))
                ->action(function (array $data) {
                    $this->record->approve($data['approved_amount'], $data['notes']);
                    \App\Support\Marketplace\MoneyNotice::refundRequestApproved($this->record->fresh())->send();
                    $this->refreshFormData(['status', 'approved_amount', 'admin_notes']);
                }),

            Actions\Action::make('reject')
                ->icon('heroicon-o-x-mark')
                ->color('danger')
                ->form([
                    \Filament\Forms\Components\Textarea::make('reason')
                        ->label(__('Rejection Reason'))
                        ->required(),
                ])
                ->visible(fn () => in_array($this->record->status, ['pending', 'under_review']))
                ->requiresConfirmation()
                ->action(function (array $data) {
                    $this->record->reject($data['reason']);
                    Notification::make()
                        ->title(__('Refund Rejected'))
                        ->warning()
                        ->send();
                    $this->refreshFormData(['status', 'admin_notes']);
                }),

            Actions\Action::make('process_refund')
                ->label(__('Process Refund'))
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->form([
                    \Filament\Forms\Components\Select::make('method')
                        ->label(__('Refund Method'))
                        ->options([
                            'auto' => __('Automatic (via payment provider)'),
                            'manual' => __('Manual (mark as completed)'),
                        ])
                        ->required()
                        ->default('auto'),
                    \Filament\Forms\Components\TextInput::make('reference')
                        ->label(__('Reference Number'))
                        ->helperText(__('Required for manual refunds')),
                ])
                ->visible(fn () => $this->record->status === 'approved')
                ->action(function (array $data) {
                    if ($data['method'] === 'auto') {
                        $success = $this->record->attemptAutoRefund();
                        if (!$success) {
                            Notification::make()
                                ->title(__('Auto Refund Failed'))
                                ->body($this->record->auto_refund_error)
                                ->danger()
                                ->send();
                            return;
                        }
                    } else {
                        $this->record->markRefunded($data['reference'], auth()->id());
                    }

                    $this->record->order
                        ? \App\Support\Marketplace\MoneyNotice::refund($this->record->order, $this->record->id, $this->record->fresh()->payment_refund_id, false, ($this->record->order ? \App\Filament\Marketplace\Resources\OrderResource::getUrl('view', ['record' => $this->record->order]) : null))->send()
                        : Notification::make()->title(__('Refund Processed'))->success()->send();

                    $this->refreshFormData(['status', 'refund_reference', 'processed_at']);
                }),
        ];
    }
}
