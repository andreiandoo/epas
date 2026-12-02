<?php

namespace App\Support\Marketplace;

use App\Models\Invoice;
use App\Models\MarketplacePayout;
use App\Models\MarketplaceRefundRequest;
use App\Models\Order;
use App\Models\OrderCompanyInvoice;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * Success notices for money moments in the marketplace panel (refund, payout paid, invoice issued / paid):
 * the title says what happened with the amount, the body says to whom and which document. Shown 8 seconds.
 * Every builder falls back to a plain title when a detail is missing, so a notice never breaks the action.
 */
final class MoneyNotice
{
    public const DURATION = 8000;

    public static function money(float|string|null $value, ?string $currency = null): string
    {
        $cur = strtoupper((string) ($currency ?: 'RON'));

        return number_format((float) $value, 2, ',', '.') . ' ' . ($cur === 'RON' ? 'lei' : $cur);
    }

    private static function base(string $title, ?string $body = null): Notification
    {
        return Notification::make()->success()->title($title)->body($body)->duration(self::DURATION);
    }

    /** Refund done through the processor, recorded as external, or finished by hand. */
    public static function refund(Order $order, ?int $refundRequestId, ?string $reference = null, bool $external = false, ?string $orderUrl = null): Notification
    {
        try {
            $req = $refundRequestId ? MarketplaceRefundRequest::find($refundRequestId) : null;
            $amount = $req ? ($req->approved_amount ?? $req->requested_amount) : null;
            $orderNo = $order->order_number ?: '#' . $order->id;

            if ($amount === null) {
                return self::base(
                    $external ? __('Rambursare externă înregistrată') : __('Rambursare procesată'),
                    trim($orderNo . ($reference ? ' · ' . __('Referință') . ': ' . $reference : ''))
                );
            }

            $who = trim((string) ($order->customer_name ?: $order->customer_email));
            $how = match ($req->refund_method) {
                'original_payment' => __('pe metoda folosită la plată'),
                'bank_transfer' => __('prin transfer bancar'),
                'manual' => __('prin altă metodă'),
                default => null,
            };
            $tickets = is_array($req->ticket_ids) ? count($req->ticket_ids) : 0;

            $parts = [];
            if ($who !== '') {
                $parts[] = __('Către') . ' ' . $who . ($how ? ', ' . $how : '') . '.';
            }
            $parts[] = __('Comanda') . ' ' . $orderNo
                . ($tickets > 0 ? ', ' . $tickets . ' ' . ($tickets === 1 ? __('bilet rambursat') : __('bilete rambursate')) : '') . '.';
            if ($reference) {
                $parts[] = __('Referință') . ': ' . $reference . '.';
            }

            $n = self::base(
                ($external ? __('Rambursare externă înregistrată') : __('Rambursat')) . ': ' . self::money($amount, $order->currency),
                implode(' ', $parts)
            );
            if ($orderUrl) {
                $n->actions([Action::make('open_order')->label(__('Vezi comanda'))->url($orderUrl)]);
            }

            return $n;
        } catch (\Throwable $e) {
            report($e);

            return self::base($external ? __('Rambursare externă înregistrată') : __('Rambursare procesată'));
        }
    }

    /** Refund request approved; the money leaves at the next step. */
    public static function refundRequestApproved(MarketplaceRefundRequest $req): Notification
    {
        try {
            $req->loadMissing('order');
            $order = $req->order;
            $who = $order ? trim((string) ($order->customer_name ?: $order->customer_email)) : '';
            $body = trim(($order ? __('Comanda') . ' ' . ($order->order_number ?: '#' . $order->id) : (string) $req->reference)
                . ($who !== '' ? ', ' . $who : '')) . '. ' . __('Urmează rambursarea: o faci din cerere.');

            return self::base(__('Cerere de retur aprobată') . ': ' . self::money($req->approved_amount ?? $req->requested_amount, $order?->currency), $body);
        } catch (\Throwable $e) {
            report($e);

            return self::base(__('Refund Approved'));
        }
    }

    /** Payout marked paid (completed). */
    public static function payoutPaid(MarketplacePayout $payout, ?string $payoutUrl = null, ?string $extra = null): Notification
    {
        try {
            $payout->loadMissing('organizer');
            $org = $payout->organizer;
            $who = $org ? ($org->company_name ?: $org->name) : null;
            $iban = (string) ($payout->payout_method['iban'] ?? '');
            $doc = $payout->decont_series ?: $payout->reference;

            $parts = [];
            if ($who) {
                $parts[] = __('Către') . ' ' . $who . ($iban !== '' ? ', ' . self::maskIban($iban) : '') . '.';
            }
            $parts[] = trim($doc . ($payout->payment_reference ? ', ' . __('referința plății') . ' ' . $payout->payment_reference : '')) . '.';
            if ($org && isset($org->available_balance)) {
                $parts[] = __('Soldul organizatorului') . ': ' . self::money($org->fresh()?->available_balance, $payout->currency) . '.';
            }

            if ($extra) {
                $parts[] = $extra;
            }

            $n = self::base(__('Decont plătit') . ': ' . self::money($payout->amount, $payout->currency), implode(' ', $parts));
            if ($payoutUrl) {
                $n->actions([Action::make('open_payout')->label(__('Deschide decontul'))->url($payoutUrl)]);
            }

            return $n;
        } catch (\Throwable $e) {
            report($e);

            return self::base(__('Decont finalizat'));
        }
    }

    /** Platform invoice on a company, issued and e-mailed to the buyer. */
    public static function companyInvoiceIssued(OrderCompanyInvoice $row): Notification
    {
        try {
            $row->refresh();
            $number = $row->meta['accounting']['invoice_number'] ?? $row->invoice?->number;
            $company = trim((string) ($row->company['name'] ?? ''));
            $cui = trim((string) ($row->company['cui'] ?? ''));
            $email = $row->sent_to_customer_at ? $row->order?->customer_email : null;

            $body = self::money($row->amount, $row->currency)
                . ($company !== '' || $cui !== '' ? ' ' . __('pe') . ' ' . trim($company . ($cui !== '' ? ' (CUI ' . $cui . ')' : '')) : '')
                . ($email ? ', ' . __('trimisă la') . ' ' . $email : '') . '.';

            return self::base($number ? __('Factură emisă') . ': ' . $number : __('Factura a fost emisă'), $body);
        } catch (\Throwable $e) {
            report($e);

            return self::base(__('Factura a fost emisă și trimisă clientului'));
        }
    }

    /** Organizer invoice (commission / services) marked paid. */
    public static function invoicePaid(Invoice $invoice): Notification
    {
        try {
            $org = $invoice->marketplace_organizer_id ? \App\Models\MarketplaceOrganizer::find($invoice->marketplace_organizer_id) : null;
            $who = $org ? ($org->company_name ?: $org->name) : null;

            $body = self::money($invoice->amount, $invoice->currency) . ($who ? ' ' . __('de la') . ' ' . $who : '') . '.';
            if ($org) {
                $open = Invoice::where('marketplace_organizer_id', $org->id)
                    ->where('marketplace_client_id', $invoice->marketplace_client_id)
                    ->whereIn('status', ['outstanding', 'new', 'overdue'])
                    ->sum('amount');
                $body .= ' ' . __('Neachitate rămase de la organizator') . ': ' . self::money($open, $invoice->currency) . '.';
            }

            return self::base(__('Factură achitată') . ': ' . $invoice->number, $body);
        } catch (\Throwable $e) {
            report($e);

            return self::base(__('Factură marcată ca achitată.'));
        }
    }

    public static function maskIban(string $iban): string
    {
        $clean = strtoupper(preg_replace('/\s+/', '', $iban));
        if (strlen($clean) <= 8) {
            return $clean;
        }

        return substr($clean, 0, 4) . ' ' . substr($clean, 4, 4) . ' •••• ' . substr($clean, -4);
    }
}
