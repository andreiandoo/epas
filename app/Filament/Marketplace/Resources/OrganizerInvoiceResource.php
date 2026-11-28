<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\OrganizerInvoiceResource\Pages;
use App\Models\Invoice;
use App\Models\MarketplaceOrganizer;
use App\Support\Marketplace\SafeBulkDelete;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

class OrganizerInvoiceResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    protected static ?string $model = Invoice::class;
    protected static ?string $navigationLabel = 'Facturi';
    protected static ?string $modelLabel = 'Factură';
    protected static ?string $pluralModelLabel = 'Facturi Organizatori';

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-document-text';
    protected static \UnitEnum|string|null $navigationGroup = 'Organizers';
    protected static ?int $navigationSort = 6;

    public static function getEloquentQuery(): Builder
    {
        $marketplaceAdmin = Auth::guard('marketplace_admin')->user();

        return parent::getEloquentQuery()
            ->where('marketplace_client_id', $marketplaceAdmin?->marketplace_client_id)
            // + facturile platformei către firme, la comenzi (fără organizator)
            ->where(fn (Builder $q) => $q->whereNotNull('marketplace_organizer_id')
                ->orWhereRaw("(meta->>'recipient_type') = ?", [\App\Services\Invoicing\CompanyInvoiceService::RECIPIENT_TYPE]))
            ->with(['organizer', 'payout:id,reference,event_id', 'payout.event:id,title']);
    }

    public static function form(Schema $form): Schema
    {
        // Single read-only display section. All editing paths that used to
        // live on this form (mark paid, send to Oblio, resend email, etc.)
        // are now header actions on EditOrganizerInvoice — the form itself
        // exists only to render what's on the invoice, not to mutate it.
        return $form
            ->columns(1)
            ->schema([
                Section::make(__('Detalii factură'))
                    ->schema([
                        Forms\Components\Placeholder::make('invoice_details_view')
                            ->label('')
                            ->content(function ($record) {
                                if (!$record) return '-';
                                $org = $record->organizer;
                                $meta = $record->meta ?? [];
                                $issuer = $meta['issuer'] ?? [];
                                $client = $meta['client'] ?? [];
                                $items = $meta['items'] ?? [];
                                $currency = $record->currency ?? 'RON';
                                $vatRate = (float) ($record->vat_rate ?? 19);

                                // Also load current marketplace data for comparison
                                $marketplace = \App\Models\MarketplaceClient::find($record->marketplace_client_id);

                                $warn = fn ($val, $label) => empty($val)
                                    ? "<span style='color:#ef4444;font-weight:600;'>⚠ {$label} LIPSEȘTE</span>"
                                    : e($val);

                                $row = fn ($label, $value) => "<tr><td style='padding:6px 12px 6px 0;opacity:0.7;white-space:nowrap;'>{$label}</td><td style='padding:6px 0;'>{$value}</td></tr>";

                                $money = fn ($val) => number_format((float) $val, 2, ',', '.') . ' ' . $currency;
                                $fmtDate = fn ($val) => $val instanceof \Carbon\Carbon ? $val->format('d.m.Y') : (is_string($val) && $val !== '' ? \Carbon\Carbon::parse($val)->format('d.m.Y') : '—');

                                $html = '<div style="font-size:14px;line-height:1.6;">';

                                // ── HEADER: număr + status + tip + Oblio refs ──
                                $typeLabel = ($record->type === 'proforma') ? 'Proformă' : (($record->type === 'fiscal') ? 'Fiscală' : ucfirst((string) $record->type));
                                $statusMap = [
                                    'paid' => ['label' => 'Achitată', 'bg' => '#16a34a', 'fg' => '#ffffff'],
                                    'outstanding' => ['label' => 'Neachitată', 'bg' => '#f59e0b', 'fg' => '#0f172a'],
                                ];
                                $statusInfo = $statusMap[$record->status] ?? ['label' => ucfirst((string) $record->status), 'bg' => '#64748b', 'fg' => '#ffffff'];

                                $oblioFiscal = $meta['accounting']['invoice_number'] ?? $meta['accounting']['external_ref'] ?? null;
                                $oblioProforma = $meta['accounting_proforma']['invoice_number'] ?? $meta['accounting_proforma']['external_ref'] ?? null;

                                $html .= '<div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px;margin-bottom:20px;padding-bottom:16px;border-bottom:2px solid rgba(128,128,128,0.2);">';
                                $html .= '<div style="font-size:24px;font-weight:700;">' . e($record->number ?? '—') . '</div>';
                                $html .= '<span style="display:inline-block;padding:4px 10px;border-radius:6px;background:rgba(59,130,246,0.15);color:#2563eb;font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:0.05em;">' . e($typeLabel) . '</span>';
                                $html .= '<span style="display:inline-block;padding:4px 10px;border-radius:6px;background:' . $statusInfo['bg'] . ';color:' . $statusInfo['fg'] . ';font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.05em;">' . e($statusInfo['label']) . '</span>';
                                if ($oblioFiscal) {
                                    $html .= '<span style="margin-left:auto;font-size:12px;opacity:0.7;">Oblio fiscală: <strong style="font-family:monospace;font-size:13px;">' . e($oblioFiscal) . '</strong></span>';
                                } elseif ($oblioProforma) {
                                    $html .= '<span style="margin-left:auto;font-size:12px;opacity:0.7;">Oblio proformă: <strong style="font-family:monospace;font-size:13px;">' . e($oblioProforma) . '</strong></span>';
                                }
                                $html .= '</div>';

                                // ── HEADER 2: date + amounts pe două coloane ──
                                $html .= '<div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-bottom:24px;">';

                                // Left col: dates
                                $html .= '<div><h4 style="font-weight:700;font-size:13px;text-transform:uppercase;opacity:0.5;margin:0 0 8px;letter-spacing:0.05em;">Date</h4>';
                                $html .= '<table style="width:100%;">';
                                $html .= $row('Emiterii', $fmtDate($record->issue_date));
                                $html .= $row('Scadenței', $fmtDate($record->due_date));
                                if ($record->period_start || $record->period_end) {
                                    $html .= $row('Perioadă', $fmtDate($record->period_start) . ' — ' . $fmtDate($record->period_end));
                                }
                                $html .= '</table></div>';

                                // Right col: amounts
                                $html .= '<div><h4 style="font-weight:700;font-size:13px;text-transform:uppercase;opacity:0.5;margin:0 0 8px;letter-spacing:0.05em;">Sume</h4>';
                                $html .= '<table style="width:100%;">';
                                $html .= $row('Subtotal', $money($record->subtotal));
                                $html .= $row('TVA (' . ((int) $vatRate) . '%)', $money($record->vat_amount));
                                $html .= $row('<strong>Total</strong>', '<strong style="font-size:16px;">' . $money($record->amount) . '</strong>');
                                $html .= '</table></div>';

                                $html .= '</div>';

                                // ── DESCRIERE (dacă există) ──
                                if (!empty($record->description)) {
                                    $html .= '<div style="margin-bottom:24px;padding:12px 16px;background:rgba(148,163,184,0.08);border-radius:8px;font-size:13px;">'
                                        . '<div style="opacity:0.5;text-transform:uppercase;font-size:11px;font-weight:600;letter-spacing:0.05em;margin-bottom:4px;">Descriere</div>'
                                        . e($record->description)
                                        . '</div>';
                                }

                                // ── EVENIMENT & DECONT(URI) ──
                                // Linkuri către evenimentul facturii și către
                                // decontul/deconturile aceluiași eveniment.
                                $invPayout = $record->payout;
                                $invEvent = $invPayout?->event;
                                if ($invEvent || $invPayout) {
                                    $html .= '<div style="margin-bottom:24px;padding:12px 16px;background:rgba(148,163,184,0.08);border-radius:8px;font-size:13px;">'
                                        . '<div style="opacity:0.5;text-transform:uppercase;font-size:11px;font-weight:600;letter-spacing:0.05em;margin-bottom:8px;">Eveniment & Decont</div>';

                                    if ($invEvent) {
                                        $rawTitle = $invEvent->title;
                                        if (is_array($rawTitle)) {
                                            $evTitle = $rawTitle['ro'] ?? $rawTitle['en'] ?? (reset($rawTitle) ?: 'Eveniment');
                                        } else {
                                            $evTitle = $rawTitle ?: 'Eveniment';
                                        }
                                        $evUrl = \App\Filament\Marketplace\Resources\EventResource::getUrl('edit', ['record' => $invEvent->id]);
                                        $html .= '<div style="margin-bottom:6px;"><span style="opacity:0.6;">Eveniment:</span> '
                                            . '<a href="' . e($evUrl) . '" style="color:#6366f1;font-weight:600;text-decoration:none;">' . e($evTitle) . '</a></div>';
                                    }

                                    // Toate deconturile evenimentului; îl marchez pe cel al acestei facturi.
                                    $deconturi = $invEvent
                                        ? \App\Models\MarketplacePayout::where('event_id', $invEvent->id)
                                            ->orderBy('id')
                                            ->get(['id', 'reference', 'decont_series', 'issuing_company', 'period_start', 'period_end'])
                                        : ($invPayout ? collect([$invPayout]) : collect());

                                    if ($deconturi->isNotEmpty()) {
                                        $links = [];
                                        foreach ($deconturi as $d) {
                                            $dUrl = \App\Filament\Marketplace\Resources\PayoutResource::getUrl('view', ['record' => $d->id]);
                                            $dLabel = $d->decont_series ?: ($d->reference ?: ('#' . $d->id));
                                            $isThis = $invPayout && (int) $d->id === (int) $invPayout->id;
                                            $links[] = '<a href="' . e($dUrl) . '" style="color:#6366f1;font-weight:600;text-decoration:none;">' . e($dLabel) . '</a>'
                                                . ($isThis ? ' <span style="opacity:0.5;">(această factură)</span>' : '');
                                        }
                                        $html .= '<div><span style="opacity:0.6;">' . (count($links) > 1 ? 'Deconturi:' : 'Decont:') . '</span> '
                                            . implode(' &middot; ', $links) . '</div>';
                                    }

                                    $html .= '</div>';
                                }

                                // ── EMITENT ──
                                $html .= '<h4 style="font-weight:700;font-size:13px;text-transform:uppercase;opacity:0.5;margin:0 0 8px;letter-spacing:0.05em;">Emitent (din factură)</h4>';
                                $html .= '<table style="width:100%;">';
                                // Fallback to current marketplace settings for any field missing on the invoice meta
                                $effName = $issuer['name'] ?? ($marketplace?->company_name ?? $marketplace?->name ?? '');
                                $effCui = $issuer['cui'] ?? ($marketplace?->cui ?? '');
                                $effRegCom = $issuer['reg_com'] ?? ($marketplace?->reg_com ?? '');
                                $effAddress = $issuer['address'] ?? trim(implode(', ', array_filter([$marketplace?->address, $marketplace?->city, $marketplace?->state])));
                                $effBank = $issuer['bank_name'] ?? ($marketplace?->bank_name ?? '');
                                $effIban = $issuer['iban'] ?? ($marketplace?->bank_account ?? '');
                                $effVatPayer = $issuer['vat_payer'] ?? ($marketplace?->vat_payer ?? false);

                                $html .= $row('Nume', $warn($effName, 'Nume'));
                                $html .= $row('CUI', $warn($effCui, 'CUI'));
                                $html .= $row('Reg. Com.', e($effRegCom ?: '-'));
                                $html .= $row('Adresă', e($effAddress ?: '-'));
                                $html .= $row('Bancă', e($effBank ?: '-'));
                                $html .= $row('IBAN', e($effIban ?: '-'));
                                $html .= $row('Plătitor TVA', $effVatPayer ? 'Da' : 'Nu');
                                $html .= '</table>';

                                // ── SEPARATOR ──
                                $html .= '<hr style="border:none;border-top:1px solid currentColor;opacity:0.15;margin:20px 0;">';

                                // ── CLIENT ──
                                $isOrderCompany = ($record->meta['recipient_type'] ?? null) === \App\Services\Invoicing\CompanyInvoiceService::RECIPIENT_TYPE;
                                $isGeneralClient = ($record->meta['recipient_type'] ?? null) === 'general_client' || $isOrderCompany;
                                $clientHeading = $isOrderCompany ? 'Client (firmă, comanda ' . e($record->meta['order_number'] ?? '') . ')' : ($isGeneralClient ? 'Client (general)' : 'Client (organizator)');
                                $html .= '<h4 style="font-weight:700;font-size:13px;text-transform:uppercase;opacity:0.5;margin:0 0 8px;letter-spacing:0.05em;">' . $clientHeading . '</h4>';
                                $html .= '<table style="width:100%;">';
                                $html .= $row('Nume', $warn($client['name'] ?? '', 'Nume'));

                                if ($isGeneralClient) {
                                    // For general client, show only the static data — no organizer profile fallback
                                    $html .= $row('CUI', e($client['cui'] ?? '') ?: '<span style="opacity:0.5;">—</span>');
                                    $html .= $row('Adresă', e($client['address'] ?? '') ?: '<span style="opacity:0.5;">—</span>');
                                } else {
                                    $html .= $row('CUI (factură)', $warn($client['cui'] ?? '', 'CUI'));
                                    if ($org) {
                                        $orgCui = $org->company_tax_id ?? '';
                                        if ($orgCui && empty($client['cui'])) {
                                            $html .= $row('CUI (profil)', '<span style="color:#22c55e;">' . e($orgCui) . ' — va fi completat automat la trimitere</span>');
                                        } elseif ($orgCui) {
                                            $html .= $row('CUI (profil)', e($orgCui));
                                        } else {
                                            $html .= $row('CUI (profil)', $warn('', 'CUI profil'));
                                        }
                                        $html .= $row('Reg. Com. (factură)', e($client['reg_com'] ?? '-'));
                                        $html .= $row('Reg. Com. (profil)', e($org->company_registration ?? '-'));
                                        $html .= $row('Adresă (factură)', e($client['address'] ?? '-'));
                                        $orgAddr = implode(', ', array_filter([$org->company_address, $org->company_city, $org->company_county]));
                                        $html .= $row('Adresă (profil)', e($orgAddr ?: '-'));
                                        $html .= $row('Email', e($org->billing_email ?? $org->email ?? '-'));
                                    } else {
                                        $html .= $row('Organizator', '<span style="color:#ef4444;">Organizator negăsit</span>');
                                    }
                                }
                                $html .= '</table>';

                                // ── SEPARATOR ──
                                $html .= '<hr style="border:none;border-top:1px solid currentColor;opacity:0.15;margin:20px 0;">';

                                // ── ARTICOLE ──
                                $html .= '<h4 style="font-weight:700;font-size:13px;text-transform:uppercase;opacity:0.5;margin:0 0 8px;letter-spacing:0.05em;">Articole factură</h4>';

                                if (empty($items)) {
                                    $html .= '<p style="opacity:0.5;">Nu sunt articole în această factură.</p>';
                                } else {
                                    $html .= '<table style="width:100%;border-collapse:collapse;">';
                                    $html .= '<thead><tr style="border-bottom:2px solid currentColor;opacity:0.9;">';
                                    $html .= '<th style="padding:8px 8px 8px 0;text-align:left;font-size:12px;text-transform:uppercase;opacity:0.6;">Articol</th>';
                                    $html .= '<th style="padding:8px;text-align:center;font-size:12px;text-transform:uppercase;opacity:0.6;">Cant.</th>';
                                    $html .= '<th style="padding:8px;text-align:right;font-size:12px;text-transform:uppercase;opacity:0.6;">Preț unitar</th>';
                                    $html .= '<th style="padding:8px;text-align:right;font-size:12px;text-transform:uppercase;opacity:0.6;">Fără TVA</th>';
                                    $html .= '<th style="padding:8px;text-align:right;font-size:12px;text-transform:uppercase;opacity:0.6;">TVA</th>';
                                    $html .= '<th style="padding:8px 0 8px 8px;text-align:right;font-size:12px;text-transform:uppercase;opacity:0.6;">Total</th>';
                                    $html .= '</tr></thead><tbody>';

                                    $totalNet = 0;
                                    $totalVat = 0;
                                    $totalGross = 0;

                                    foreach ($items as $item) {
                                        $qty = (float) ($item['quantity'] ?? 1);
                                        $price = (float) ($item['price'] ?? $item['unit_price'] ?? 0);
                                        $lineTotal = (float) ($item['total'] ?? $item['amount'] ?? ($qty * $price));
                                        // Lines split by VAT start date carry their own rate
                                        // (a 0% line next to a 21% one); older items use the invoice rate.
                                        $lineVat = isset($item['vat_amount'])
                                            ? (float) $item['vat_amount']
                                            : round($lineTotal * (float) ($item['vat_rate'] ?? $vatRate) / 100, 2);
                                        $lineGross = $lineTotal + $lineVat;

                                        $totalNet += $lineTotal;
                                        $totalVat += $lineVat;
                                        $totalGross += $lineGross;

                                        $html .= '<tr style="border-bottom:1px solid currentColor;border-bottom-color:inherit;opacity:0.9;">';
                                        $html .= '<td style="padding:8px 8px 8px 0;border-bottom:1px solid rgba(128,128,128,0.2);">' . e($item['description'] ?? '-') . '</td>';
                                        $html .= '<td style="padding:8px;text-align:center;border-bottom:1px solid rgba(128,128,128,0.2);">' . $qty . '</td>';
                                        $html .= '<td style="padding:8px;text-align:right;border-bottom:1px solid rgba(128,128,128,0.2);">' . number_format($price, 2) . ' ' . $currency . '</td>';
                                        $html .= '<td style="padding:8px;text-align:right;border-bottom:1px solid rgba(128,128,128,0.2);">' . number_format($lineTotal, 2) . ' ' . $currency . '</td>';
                                        $html .= '<td style="padding:8px;text-align:right;border-bottom:1px solid rgba(128,128,128,0.2);">' . number_format($lineVat, 2) . ' ' . $currency . '</td>';
                                        $html .= '<td style="padding:8px 0 8px 8px;text-align:right;font-weight:600;border-bottom:1px solid rgba(128,128,128,0.2);">' . number_format($lineGross, 2) . ' ' . $currency . '</td>';
                                        $html .= '</tr>';
                                    }

                                    // Totals
                                    $html .= '<tr style="font-weight:700;border-top:2px solid rgba(128,128,128,0.3);">';
                                    $html .= '<td style="padding:10px 8px 10px 0;" colspan="3">TOTAL</td>';
                                    $html .= '<td style="padding:10px 8px;text-align:right;">' . number_format($totalNet, 2) . ' ' . $currency . '</td>';
                                    $html .= '<td style="padding:10px 8px;text-align:right;">' . number_format($totalVat, 2) . ' ' . $currency . '</td>';
                                    $html .= '<td style="padding:10px 0 10px 8px;text-align:right;">' . number_format($totalGross, 2) . ' ' . $currency . '</td>';
                                    $html .= '</tr>';
                                    $html .= '</tbody></table>';

                                    // Check totals match
                                    $invoiceSubtotal = (float) $record->subtotal;
                                    $invoiceTotal = (float) $record->amount;
                                    if (abs($totalNet - $invoiceSubtotal) > 0.01 || abs($totalGross - $invoiceTotal) > 0.01) {
                                        $html .= '<p style="color:#ef4444;font-size:13px;margin-top:8px;">⚠ Totalurile articolelor nu corespund cu totalurile facturii (subtotal: ' . number_format($invoiceSubtotal, 2) . ', total: ' . number_format($invoiceTotal, 2) . ')</p>';
                                    }
                                }

                                $html .= '</div>';
                                return new HtmlString($html);
                            })
                            ->columnSpanFull(),
                    ])
                    ->collapsible(),
            ]);
    }

    /** Invoice kinds: key => [label, colour]. */
    public const INVOICE_KINDS = [
        'organizer' => ['Organizator (comision)', 'info'],
        'general_client' => ['Client general (comision)', 'primary'],
        'order_company' => ['Cerută de client', 'warning'],
        'service' => ['Servicii', 'success'],
        'monthly' => ['Comision lunar', 'gray'],
        'other' => ['Altă factură', 'gray'],
    ];

    /**
     * Decont invoices carry meta.recipient_type organizer|general_client, invoices a
     * buyer's company asked for carry order_company, service orders carry
     * meta.service_order_id; monthly commission invoices have neither payout nor those.
     */
    public static function invoiceKind(Invoice $record): string
    {
        $meta = $record->meta ?? [];
        $recipient = $meta['recipient_type'] ?? null;
        if ($recipient === \App\Services\Invoicing\CompanyInvoiceService::RECIPIENT_TYPE) return 'order_company';
        if (! empty($meta['service_order_id'])) return 'service';
        if ($recipient === 'general_client') return 'general_client';
        if ($record->marketplace_payout_id || $recipient === 'organizer') return 'organizer';
        if ($record->period_start && $record->period_end) return 'monthly';

        return 'other';
    }

    /** Same rules as invoiceKind(), in SQL, for the filter. */
    public static function scopeInvoiceKind(Builder $q, string $kind): Builder
    {
        $noService = fn (Builder $w) => $w->whereNull('meta->service_order_id');
        $notCompany = fn (Builder $w) => $w->where(fn (Builder $x) => $x->whereNull('meta->recipient_type')->orWhere('meta->recipient_type', '!=', \App\Services\Invoicing\CompanyInvoiceService::RECIPIENT_TYPE));

        return match ($kind) {
            'order_company' => $q->where('meta->recipient_type', \App\Services\Invoicing\CompanyInvoiceService::RECIPIENT_TYPE),
            'service' => $notCompany($q)->whereNotNull('meta->service_order_id'),
            'general_client' => $noService($notCompany($q))->where('meta->recipient_type', 'general_client'),
            'organizer' => $noService($notCompany($q))
                ->where(fn (Builder $w) => $w->whereNull('meta->recipient_type')->orWhere('meta->recipient_type', '!=', 'general_client'))
                ->where(fn (Builder $w) => $w->whereNotNull('marketplace_payout_id')->orWhere('meta->recipient_type', 'organizer')),
            'monthly' => $noService($notCompany($q))->whereNull('marketplace_payout_id')
                ->where(fn (Builder $w) => $w->whereNull('meta->recipient_type')->orWhereNotIn('meta->recipient_type', ['organizer', 'general_client']))
                ->whereNotNull('period_start')->whereNotNull('period_end'),
            default => $noService($notCompany($q))->whereNull('marketplace_payout_id')
                ->where(fn (Builder $w) => $w->whereNull('meta->recipient_type')->orWhereNotIn('meta->recipient_type', ['organizer', 'general_client']))
                ->where(fn (Builder $w) => $w->whereNull('period_start')->orWhereNull('period_end')),
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                // Oblio series/number sits under the invoice number (own column stays in "Coloane").
                Tables\Columns\TextColumn::make('number')
                    ->label(__('Număr'))
                    ->description(fn ($record): ?string => ($record->meta['accounting']['invoice_number'] ?? $record->meta['accounting_proforma']['invoice_number'] ?? null))
                    ->searchable()
                    ->sortable(),

                // What the invoice is for, from how it was created (see invoiceKind()).
                Tables\Columns\TextColumn::make('invoice_kind')
                    ->label(__('Tip factură'))
                    ->badge()
                    ->state(fn (Invoice $record): string => static::invoiceKind($record))
                    ->formatStateUsing(fn (string $state): string => static::INVOICE_KINDS[$state][0] ?? $state)
                    ->color(fn (string $state): string => static::INVOICE_KINDS[$state][1] ?? 'gray'),

                Tables\Columns\TextColumn::make('organizer.name')
                    ->label(__('Organizator / Eveniment / Perioadă'))
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        // Original organizer-name search + the two lookups
                        // that used to live on the standalone Eveniment/Decont
                        // column (payout.reference and event.title). Merged
                        // here after event_decont + period_start collapsed
                        // into a single cell to fit the table without
                        // horizontal scroll.
                        $like = '%' . $search . '%';
                        // Facturile pe firmă (comenzi) n-au organizator: caut și
                        // în firma din meta (nume, CUI) și în numărul comenzii.
                        $jsonCond = $query->getConnection()->getDriverName() === 'pgsql'
                            ? "((meta->'client'->>'name') ilike ? or (meta->'client'->>'cui') ilike ? or (meta->>'order_number') ilike ?)"
                            : "(json_extract(meta, '$.client.name') like ? or json_extract(meta, '$.client.cui') like ? or json_extract(meta, '$.order_number') like ?)";
                        return $query
                            ->orWhereRaw($jsonCond, [$like, $like, $like])
                            ->orWhereHas('organizer', fn ($q) => $q->where('name', 'ilike', $like))
                            ->orWhereHas('payout', fn ($q) => $q->where('reference', 'ilike', $like))
                            ->orWhereHas('payout.event', function ($q) use ($like) {
                                $driver = $q->getQuery()->getConnection()->getDriverName();
                                if ($driver === 'pgsql') {
                                    $q->whereRaw("title::text ilike ?", [$like]);
                                } else {
                                    $q->where('title', 'ilike', $like);
                                }
                            });
                    })
                    ->sortable()
                    ->wrap()
                    // Fără organizator (factură pe firmă) starea era null și
                    // Filament nu mai apela formatStateUsing: celula ieșea goală.
                    ->getStateUsing(fn (Invoice $record) => $record->organizer?->name
                        ?? (($record->meta['client']['name'] ?? '') ?: '—'))
                    ->formatStateUsing(function ($state, $record) {
                        // Resolve organizer / general-client name for the
                        // main line — same logic as before the merge.
                        $meta = $record->meta ?? [];
                        $isCompany = ($meta['recipient_type'] ?? null) === \App\Services\Invoicing\CompanyInvoiceService::RECIPIENT_TYPE;
                        $name = in_array($meta['recipient_type'] ?? null, ['general_client', \App\Services\Invoicing\CompanyInvoiceService::RECIPIENT_TYPE], true)
                            ? (($meta['client']['name'] ?? '') ?: 'Client general')
                            : ($state ?? '—');
                        $companyLine = implode(' · ', array_filter([
                            $isCompany && !empty($meta['client']['cui']) ? 'CUI ' . $meta['client']['cui'] : null,
                            !empty($meta['order_number']) ? 'comanda ' . $meta['order_number'] : null,
                        ]));

                        // Event · decont-reference on the second line (from
                        // the removed Eveniment/Decont column).
                        $payout = $record->payout;
                        $eventTitle = null;
                        if ($payout?->event) {
                            $raw = $payout->event->title;
                            $eventTitle = is_array($raw)
                                ? ($raw['ro'] ?? $raw['en'] ?? array_values($raw)[0] ?? null)
                                : $raw;
                        }
                        $reference = $payout?->reference;
                        $eventLine = '';
                        if ($eventTitle && $reference) {
                            $eventLine = $eventTitle . ' · ' . $reference;
                        } elseif ($eventTitle) {
                            $eventLine = $eventTitle;
                        } elseif ($reference) {
                            $eventLine = $reference;
                        }

                        // Period on the third line (from the removed Perioadă
                        // column). Only shown when both bounds exist.
                        $periodLine = '';
                        if ($record->period_start && $record->period_end) {
                            $periodLine = $record->period_start->format('d.m.Y')
                                . ' – ' . $record->period_end->format('d.m.Y');
                        }

                        $html = '<div>'
                            . '<div style="font-weight:500;">' . e($name) . '</div>';
                        if ($companyLine !== '') {
                            $html .= '<div style="font-size:11px; color:#6b7280; line-height:1.3;">'
                                . e($companyLine) . '</div>';
                        }
                        if ($eventLine !== '') {
                            $html .= '<div style="font-size:11px; color:#6b7280; line-height:1.3;">'
                                . e($eventLine) . '</div>';
                        }
                        if ($periodLine !== '') {
                            $html .= '<div style="font-size:11px; color:#6b7280; line-height:1.3;">'
                                . e($periodLine) . '</div>';
                        }
                        $html .= '</div>';

                        return new \Illuminate\Support\HtmlString($html);
                    })
                    ->html(),

                // "Tip" reflects the accounting-provider (Oblio) state, not
                // the local DB `type` — the local type is really "the intended
                // shape at creation", not what's been submitted. We show:
                //   - nevalidata: nothing sent to Oblio yet
                //   - proforma:   sent as proforma (no fiscala yet)
                //   - fiscala:    sent as fiscala (regardless of prior proforma)
                Tables\Columns\TextColumn::make('accounting_state')
                    ->label(__('Tip'))
                    ->badge()
                    ->state(function ($record): string {
                        $meta = $record->meta ?? [];
                        if (!empty($meta['accounting']['external_ref'])) return 'fiscala';
                        if (!empty($meta['accounting_proforma']['external_ref'])) return 'proforma';
                        return 'nevalidata';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'fiscala' => 'info',
                        'proforma' => 'warning',
                        'nevalidata' => 'gray',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'fiscala' => 'Fiscală',
                        'proforma' => 'Proforma',
                        'nevalidata' => 'Nevalidată',
                        default => $state,
                    })
                    // Shown as a pill in the Stare cell.
                    ->toggleable(isToggledHiddenByDefault: true),

                // Oblio-returned series + number for the most recent doc
                // issued (fiscal wins over proforma when both exist). Pulled
                // from meta.accounting.invoice_number so operators can spot-
                // check without opening the invoice.
                Tables\Columns\TextColumn::make('oblio_number')
                    ->label(__('Nr. Oblio'))
                    ->state(function ($record): ?string {
                        $meta = $record->meta ?? [];
                        return $meta['accounting']['invoice_number']
                            ?? $meta['accounting_proforma']['invoice_number']
                            ?? null;
                    })
                    ->placeholder('—')
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),

                // Voided-in-Oblio badge — mirrors the invoice edit page
                // header pill. Renders nothing when the invoice is live
                // at the provider (or was never sent), so operators can
                // scan the list and immediately spot invoices that need
                // regenerating + resending. Sub-state comes from the
                // model helpers so this column and the edit page can
                // never disagree.
                // Starea se verifică la Oblio când se deschide factura (sau din
                // butonul „Verifică status Oblio”), nu prin cron. Facturile
                // nedeschise de la emitere apar „Neverificată”.
                Tables\Columns\TextColumn::make('oblio_void_state')
                    ->label(__('Stare Oblio'))
                    ->badge()
                    ->state(function (Invoice $record): ?string {
                        if ($record->isStornoedInOblio()) return 'stornoed';
                        if ($record->isCanceledInOblio()) return 'canceled';
                        if ($record->isDeletedInOblio())  return 'deleted';
                        $acc = $record->meta['accounting'] ?? [];
                        if (empty($acc['external_ref'])) return null;
                        return !empty($acc['status_check_at']) ? 'live' : 'unchecked';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'live' => 'success',
                        'unchecked' => 'gray',
                        default => 'danger',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'stornoed' => 'Storno-tă',
                        'canceled' => 'Anulată',
                        'deleted'  => 'Ștearsă',
                        'live' => 'Activă',
                        'unchecked' => 'Neverificată',
                        default    => $state,
                    })
                    ->tooltip(function (Invoice $record): ?string {
                        $meta = $record->meta ?? [];
                        $when = $meta['accounting']['stornoed_at']
                            ?? $meta['accounting']['canceled_at']
                            ?? $meta['accounting']['deleted_at']
                            ?? null;
                        if ($when) {
                            return 'Detectat la ' . \Carbon\Carbon::parse($when)->format('d.m.Y H:i');
                        }
                        if (!empty($meta['accounting']['status_check_at'])) {
                            return 'Verificat la ' . \Carbon\Carbon::parse($meta['accounting']['status_check_at'])->format('d.m.Y H:i');
                        }
                        return !empty($meta['accounting']['external_ref']) ? 'Se verifică la deschiderea facturii' : null;
                    })
                    ->placeholder('—')
                    // Shown as a pill in the Stare cell.
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('issue_date')
                    ->label(__('Data emiterii'))
                    ->date('d.m.Y')
                    ->sortable(),

                // Period column collapsed into the Organizator cell above
                // (line 3) to reduce horizontal scroll on the invoices list.

                Tables\Columns\TextColumn::make('subtotal')
                    ->label(__('Subtotal'))
                    ->money(fn (Invoice $record) => $record->currency ?? 'RON')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('vat_amount')
                    ->label(__('TVA'))
                    ->money(fn (Invoice $record) => $record->currency ?? 'RON')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('amount')
                    ->label(__('Total'))
                    ->money(fn (Invoice $record) => $record->currency ?? 'RON')
                    ->sortable()
                    ->weight('bold')
                    ->description(fn (Invoice $record): string => number_format((float) $record->subtotal, 2, ',', '.') . ' + ' . __('TVA') . ' ' . number_format((float) $record->vat_amount, 2, ',', '.')),

                // Payment state + accounting type (fiscală / proforma / nevalidată) + Oblio state as pills.
                Tables\Columns\TextColumn::make('status')
                    ->label(__('Stare'))
                    ->html()
                    ->state(function (Invoice $record): \Illuminate\Support\HtmlString {
                        $meta = $record->meta ?? [];
                        $pill = fn (string $tone, string $label, ?string $tip = null, bool $dot = false): string => '<span class="ep-pill ep-pill--' . $tone . '"'
                            . ($tip ? ' title="' . e($tip) . '"' : '') . '>' . ($dot ? '<span class="ep-dot"></span>' : '') . e($label) . '</span>';

                        $html = match ($record->status) {
                            'paid' => $pill('ok', __('Achitată'), null, true),
                            'outstanding' => $pill('warn', __('Neachitată'), null, true),
                            default => $pill('mute', (string) $record->status, null, true),
                        };

                        // Same logic as the (now hidden) Tip column.
                        if (! empty($meta['accounting']['external_ref'])) {
                            $html .= ' ' . $pill('mute', __('Fiscală'));
                        } elseif (! empty($meta['accounting_proforma']['external_ref'])) {
                            $html .= ' ' . $pill('warn', __('Proforma'));
                        } else {
                            $html .= ' ' . $pill('mute', __('Nevalidată'));
                        }

                        // Same logic as the (now hidden) Stare Oblio column.
                        $oblio = null;
                        if ($record->isStornoedInOblio()) {
                            $oblio = 'stornoed';
                        } elseif ($record->isCanceledInOblio()) {
                            $oblio = 'canceled';
                        } elseif ($record->isDeletedInOblio()) {
                            $oblio = 'deleted';
                        } elseif (! empty($meta['accounting']['external_ref'])) {
                            $oblio = ! empty($meta['accounting']['status_check_at']) ? 'live' : 'unchecked';
                        }
                        if ($oblio) {
                            $when = $meta['accounting']['stornoed_at'] ?? $meta['accounting']['canceled_at'] ?? $meta['accounting']['deleted_at'] ?? null;
                            $tip = $when
                                ? __('Detectat la') . ' ' . \Carbon\Carbon::parse($when)->format('d.m.Y H:i')
                                : (! empty($meta['accounting']['status_check_at'])
                                    ? __('Verificat la') . ' ' . \Carbon\Carbon::parse($meta['accounting']['status_check_at'])->format('d.m.Y H:i')
                                    : __('Se verifică la deschiderea facturii'));
                            [$tone, $label] = match ($oblio) {
                                'stornoed' => ['bad', __('Oblio: stornată')],
                                'canceled' => ['bad', __('Oblio: anulată')],
                                'deleted' => ['bad', __('Oblio: ștearsă')],
                                'live' => ['ok', __('Oblio: activă')],
                                default => ['mute', __('Oblio: neverificată')],
                            };
                            $html .= ' ' . $pill($tone, $label, $tip);
                        }

                        return new \Illuminate\Support\HtmlString('<div class="ep-stare">' . $html . '</div>');
                    }),
            ])
            ->defaultSort('issue_date', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('invoice_kind')
                    ->label(__('Tip factură'))
                    ->options(fn () => collect(static::INVOICE_KINDS)->map(fn ($k) => __($k[0]))->all())
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? static::scopeInvoiceKind($query, $data['value']) : $query),
                Tables\Filters\SelectFilter::make('marketplace_organizer_id')
                    ->label(__('Organizator'))
                    ->relationship('organizer', 'name')
                    ->searchable()
                    ->preload(),

                Tables\Filters\SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options([
                        'outstanding' => __('Neachitată'),
                        'paid' => __('Achitată'),
                    ]),

                Tables\Filters\SelectFilter::make('accounting_state')
                    ->label(__('Tip'))
                    ->options([
                        'nevalidata' => __('Nevalidată'),
                        'proforma' => __('Proforma'),
                        'fiscala' => __('Fiscală'),
                    ])
                    ->query(function (\Illuminate\Database\Eloquent\Builder $query, array $data) {
                        $value = $data['value'] ?? null;
                        if (!$value) return;
                        // meta is JSON in DB; use whereJsonContains-style keys.
                        // We match by presence/absence of accounting external_ref
                        // and accounting_proforma external_ref inside meta.
                        if ($value === 'fiscala') {
                            $query->whereNotNull('meta->accounting->external_ref');
                        } elseif ($value === 'proforma') {
                            $query->whereNull('meta->accounting->external_ref')
                              ->whereNotNull('meta->accounting_proforma->external_ref');
                        } elseif ($value === 'nevalidata') {
                            $query->whereNull('meta->accounting->external_ref')
                              ->whereNull('meta->accounting_proforma->external_ref');
                        }
                    }),
            ])
            ->actions([
                Action::make('preview')
                    ->label(__('Previzualizare'))
                    ->icon('heroicon-o-eye')
                    ->iconButton()
                    ->tooltip(__('Previzualizare'))
                    ->modalHeading(fn (Invoice $record) => "Factură #{$record->number}")
                    ->modalContent(function (Invoice $record) {
                        return new HtmlString(static::renderInvoiceHtml($record));
                    })
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('Închide')),
                // Edit and delete in one menu; the row opens the invoice.
                \Filament\Actions\ActionGroup::make([
                EditAction::make(),
                DeleteAction::make()
                    ->before(function (DeleteAction $action, Invoice $record) {
                        $blocker = $record->deletionBlocker();

                        if ($blocker) {
                            Notification::make()->title(__('Factura nu poate fi ștearsă'))->body($blocker)->danger()->send();
                            $action->cancel();
                        }
                    }),
                ])
                    ->label(__('Mai multe'))
                    ->icon('heroicon-m-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label(__('Șterge selectate'))
                        ->requiresConfirmation()
                        ->modalHeading(__('Șterge facturile selectate'))
                        ->modalDescription(__('Facturile achitate sau emise în contabilitate rămân. Celelalte se șterg definitiv.'))
                        ->modalSubmitActionLabel(__('Șterge'))
                        ->action(fn (Collection $records) => SafeBulkDelete::run(
                            $records,
                            fn (Invoice $invoice) => "#{$invoice->number}"
                        )),
                ]),
            ]);
    }

    /**
     * Render invoice as HTML for preview modal.
     * Priority: 1) Provider PDF (if use_provider_template enabled), 2) Tax template, 3) Built-in fallback.
     */
    public static function renderInvoiceHtml(Invoice $record): string
    {
        // Check if accounting connector has use_provider_template enabled
        $meta = $record->meta ?? [];
        $pdfUrl = $meta['accounting']['pdf_url'] ?? null;

        if ($pdfUrl && static::isProviderTemplateEnabled($record->marketplace_client_id)) {
            $provider = ucfirst($meta['accounting']['provider'] ?? 'contabilitate');
            $accNumber = e($meta['accounting']['invoice_number'] ?? $record->number);
            // Prin ruta noastră, ca PDF-ul să aibă numele AmBilet la salvare.
            $pdfUrl = e(url('/marketplace/organizer-invoices/' . $record->id . '/pdf?inline=1'));

            return <<<HTML
            <div style="font-family:Arial,sans-serif;max-width:700px;margin:0 auto;text-align:center;padding:40px 20px;">
                <div style="margin-bottom:24px;">
                    <svg style="width:64px;height:64px;margin:0 auto;color:#2563eb;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/>
                    </svg>
                </div>
                <h3 style="font-size:18px;font-weight:600;color:#1f2937;margin-bottom:8px;">Factură #{$accNumber}</h3>
                <p style="color:#6b7280;margin-bottom:24px;">Factura a fost generată de {$provider}.</p>
                <a href="{$pdfUrl}" target="_blank" style="display:inline-block;background:#2563eb;color:#fff;padding:12px 32px;border-radius:8px;text-decoration:none;font-weight:600;font-size:15px;">
                    Vizualizează / Descarcă PDF
                </a>
                <p style="color:#9ca3af;font-size:12px;margin-top:16px;">PDF generat de {$provider}</p>
            </div>
            HTML;
        }

        // Try to use a tax template
        $template = \App\Models\MarketplaceTaxTemplate::where('marketplace_client_id', $record->marketplace_client_id)
            ->where('type', 'invoice')
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->first();

        if ($template) {
            $variables = \App\Models\MarketplaceTaxTemplate::getInvoiceVariables($record);

            // Add date/time variables
            $now = now();
            $variables['current_day'] = $now->format('d');
            $variables['current_month'] = $now->format('m');
            $variables['current_month_name'] = $now->translatedFormat('F');
            $variables['current_year'] = $now->format('Y');
            $variables['current_date'] = $now->format('d.m.Y');
            $variables['current_datetime'] = $now->format('d.m.Y H:i');

            return $template->processTemplate($variables);
        }

        // Fallback: built-in simple layout
        return static::renderInvoiceHtmlFallback($record);
    }

    /**
     * Check if the marketplace's accounting connector has use_provider_template enabled.
     */
    protected static function isProviderTemplateEnabled(?int $marketplaceClientId): bool
    {
        if (!$marketplaceClientId) return false;

        $connector = \Illuminate\Support\Facades\DB::table('acc_connectors')
            ->where('marketplace_client_id', $marketplaceClientId)
            ->where('status', 'connected')
            ->first();

        if (!$connector) return false;

        $settings = json_decode($connector->settings ?? '{}', true) ?: [];
        return (bool) ($settings['use_provider_template'] ?? false);
    }

    /**
     * Fallback invoice HTML when no tax template exists.
     */
    protected static function renderInvoiceHtmlFallback(Invoice $record): string
    {
        $meta = $record->meta ?? [];
        $issuer = $meta['issuer'] ?? [];
        $client = $meta['client'] ?? [];
        $items = $meta['items'] ?? [];
        $currency = $record->currency ?? 'RON';

        $issuerHtml = '<div>';
        $issuerHtml .= '<h4 style="font-weight:600;text-transform:uppercase;font-size:12px;color:#6b7280;margin-bottom:8px;">Emitent</h4>';
        $issuerHtml .= '<p style="font-weight:600;">' . e($issuer['name'] ?? '-') . '</p>';
        if (!empty($issuer['cui'])) $issuerHtml .= '<p style="color:#6b7280;font-size:14px;">CUI: ' . e($issuer['cui']) . '</p>';
        if (!empty($issuer['reg_com'])) $issuerHtml .= '<p style="color:#6b7280;font-size:14px;">Reg. Com.: ' . e($issuer['reg_com']) . '</p>';
        if (!empty($issuer['address'])) $issuerHtml .= '<p style="color:#6b7280;font-size:14px;">' . e($issuer['address']) . '</p>';
        if (!empty($issuer['bank_name']) && !empty($issuer['iban'])) {
            $issuerHtml .= '<p style="color:#6b7280;font-size:14px;">' . e($issuer['bank_name']) . ': ' . e($issuer['iban']) . '</p>';
        }
        $issuerHtml .= '</div>';

        $clientHtml = '<div>';
        $clientHtml .= '<h4 style="font-weight:600;text-transform:uppercase;font-size:12px;color:#6b7280;margin-bottom:8px;">Client</h4>';
        $clientHtml .= '<p style="font-weight:600;">' . e($client['name'] ?? '-') . '</p>';
        if (!empty($client['cui'])) $clientHtml .= '<p style="color:#6b7280;font-size:14px;">CUI: ' . e($client['cui']) . '</p>';
        if (!empty($client['address'])) $clientHtml .= '<p style="color:#6b7280;font-size:14px;">' . e($client['address']) . '</p>';
        $clientHtml .= '</div>';

        $itemsHtml = '';
        foreach ($items as $item) {
            $qty = (float) ($item['quantity'] ?? 1);
            $price = (float) ($item['price'] ?? $item['unit_price'] ?? 0);
            $total = (float) ($item['total'] ?? $item['amount'] ?? ($qty * $price));
            $itemsHtml .= '<tr>';
            $itemsHtml .= '<td style="padding:8px;border-bottom:1px solid #e5e7eb;">' . e($item['description'] ?? '') . '</td>';
            $itemsHtml .= '<td style="padding:8px;border-bottom:1px solid #e5e7eb;text-align:right;">' . $qty . '</td>';
            $itemsHtml .= '<td style="padding:8px;border-bottom:1px solid #e5e7eb;text-align:right;">' . number_format($price, 2) . ' ' . $currency . '</td>';
            $itemsHtml .= '<td style="padding:8px;border-bottom:1px solid #e5e7eb;text-align:right;font-weight:600;">' . number_format($total, 2) . ' ' . $currency . '</td>';
            $itemsHtml .= '</tr>';
        }

        $statusLabel = $record->status === 'paid' ? 'Achitată' : 'Neachitată';
        $statusColor = $record->status === 'paid' ? '#059669' : '#d97706';

        return <<<HTML
        <div style="font-family:Arial,sans-serif;max-width:700px;margin:0 auto;">
            <div style="display:flex;gap:24px;margin-bottom:24px;">
                {$issuerHtml}
                {$clientHtml}
            </div>
            <table style="width:100%;border-collapse:collapse;margin-top:16px;">
                <thead>
                    <tr style="background:#f9fafb;">
                        <th style="padding:8px;text-align:left;font-size:12px;text-transform:uppercase;color:#6b7280;">Descriere</th>
                        <th style="padding:8px;text-align:right;font-size:12px;text-transform:uppercase;color:#6b7280;">Cantitate</th>
                        <th style="padding:8px;text-align:right;font-size:12px;text-transform:uppercase;color:#6b7280;">Preț</th>
                        <th style="padding:8px;text-align:right;font-size:12px;text-transform:uppercase;color:#6b7280;">Total</th>
                    </tr>
                </thead>
                <tbody>{$itemsHtml}</tbody>
            </table>
            <div style="margin-top:16px;text-align:right;">
                <p>Subtotal: <strong>{$record->subtotal} {$currency}</strong></p>
                <p>TVA ({$record->vat_rate}%): <strong>{$record->vat_amount} {$currency}</strong></p>
                <p style="font-size:18px;margin-top:8px;">Total: <strong>{$record->amount} {$currency}</strong></p>
            </div>
            <div style="margin-top:16px;display:flex;justify-content:space-between;align-items:center;border-top:1px solid #e5e7eb;padding-top:16px;">
                <span style="background:{$statusColor};color:#fff;padding:4px 12px;border-radius:12px;font-size:13px;">{$statusLabel}</span>
                <span style="color:#6b7280;font-size:14px;">Emisă: {$record->issue_date?->format('d.m.Y')} | Scadentă: {$record->due_date?->format('d.m.Y')}</span>
            </div>
        </div>
        HTML;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrganizerInvoices::route('/'),
            'edit' => Pages\EditOrganizerInvoice::route('/{record}/edit'),
        ];
    }
}
