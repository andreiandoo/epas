<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\OrganizerDocumentResource\Pages;
use App\Filament\Marketplace\Resources\PayoutResource;
use App\Models\MarketplacePayout;
use App\Models\OrganizerDocument;
use App\Services\Marketplace\EventDocumentFilingService;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class OrganizerDocumentResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = OrganizerDocument::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-document-duplicate';

    protected static \UnitEnum|string|null $navigationGroup = 'Organizers';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Documente';

    protected static ?string $modelLabel = 'Document';

    protected static ?string $pluralModelLabel = 'Documente';

    protected static ?string $slug = 'organizer-documents';

    public static function getEloquentQuery(): Builder
    {
        $marketplace = static::getMarketplaceClient();
        return parent::getEloquentQuery()
            ->where('marketplace_client_id', $marketplace?->id)
            ->with(['organizer', 'event', 'taxTemplate']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                \Filament\Schemas\Components\View::make('filament.marketplace.documents.view-styles'),

                // ── Document Header ──
                Section::make(__('Informații Document'))
                    ->icon('heroicon-o-document')
                    ->schema([
                        Forms\Components\Placeholder::make('doc_header')
                            ->label('')
                            ->content(function ($record) {
                                if (!$record) return '-';

                                $type = e((string) (OrganizerDocument::TYPES[$record->document_type] ?? $record->document_type));
                                $issuedAt = $record->issued_at?->format('d.m.Y H:i') ?? '-';
                                $createdAt = \App\Support\MarketplaceTz::fmt($record->created_at, 'd.m.Y H:i', fallback: '-');
                                $fileSize = e((string) ($record->formatted_file_size ?? '-'));
                                $templateName = e($record->taxTemplate?->name ?? '-');
                                $title = e($record->title ?? '-');
                                $cell = fn (string $k, string $v) => '<div><div class="ep-doc-k">' . e(__($k)) . '</div><div class="ep-doc-v">' . $v . '</div></div>';

                                $html = '<div class="ep-doc-grid">'
                                    . $cell('Titlu', '<strong>' . $title . '</strong>')
                                    . $cell('Tip Document', $type)
                                    . $cell('Template folosit', $templateName)
                                    . $cell('Data emitere', e($issuedAt))
                                    . $cell('Creat la', e($createdAt))
                                    . $cell('Dimensiune fișier', $fileSize)
                                    . '</div>';

                                return new HtmlString($html);
                            }),
                    ]),

                // ── Filing with the city hall (fiscal documents only) ──
                Section::make(__('Depunere la primărie'))
                    ->icon('heroicon-o-paper-airplane')
                    ->visible(fn ($record) => $record?->event
                        && isset(EventDocumentFilingService::TYPE_LABELS[$record->document_type])
                        && EventDocumentFilingService::available())
                    ->schema([
                        Forms\Components\Placeholder::make('document_filing')
                            ->label('')
                            ->content(function ($record) {
                                if (!$record?->event) return '-';

                                // Never let this block take the document page down with it.
                                try {
                                    $status = app(EventDocumentFilingService::class)->documentStatus($record->event, $record->document_type);
                                } catch (\Throwable $e) {
                                    report($e);

                                    return 'Secțiunea de depunere nu a putut fi încărcată.';
                                }

                                if (!$status) {
                                    return 'Documentul nu este necesar pentru acest eveniment.';
                                }

                                return new HtmlString(
                                    view('filament.marketplace.components.organizer-document-filing', [
                                        'document' => $record,
                                        'event' => $record->event,
                                        'status' => $status,
                                    ])->render()
                                );
                            }),
                    ]),

                // ── Organizer + Event side by side ──
                Section::make(__('Organizator & Eveniment'))
                    ->icon('heroicon-o-building-office')
                    ->schema([
                        Forms\Components\Placeholder::make('org_event_info')
                            ->label('')
                            ->content(function ($record) {
                                if (!$record) return '-';

                                $row = fn (string $k, string $v) => '<dt>' . e(__($k)) . '</dt><dd>' . $v . '</dd>';

                                // Organizer
                                $org = $record->organizer;
                                $orgHtml = '<div class="ep-doc-empty">' . e(__('Organizator nesetat')) . '</div>';
                                if ($org) {
                                    // Prefer primary bank_account (source of truth) over the
                                    // legacy $org->iban / .bank_name — these fall out of sync
                                    // once an organizer touches the bank-accounts UI.
                                    $primaryBank = \DB::table('marketplace_organizer_bank_accounts')
                                        ->where('marketplace_organizer_id', $org->id)
                                        ->orderByDesc('is_primary')
                                        ->orderByDesc('id')
                                        ->first();
                                    $orgIban = e(($primaryBank->iban ?? null) ?: ($org->iban ?? '-'));
                                    $orgBank = e(($primaryBank->bank_name ?? null) ?: ($org->bank_name ?? '-'));

                                    $orgHtml = '<dl>'
                                        . $row('Companie', '<strong>' . e($org->company_name ?? '-') . '</strong>')
                                        . $row('Contact', e($org->name ?? '-'))
                                        . $row('Email', e($org->email ?? '-'))
                                        . $row('Telefon', e($org->phone ?? '-'))
                                        . $row('CUI/CIF', e($org->company_tax_id ?? '-'))
                                        . $row('Nr. înreg.', e($org->company_registration ?? '-'))
                                        . $row('Adresă', e(($org->company_address ?? '-') . ', ' . ($org->city ?? '-')))
                                        . $row('IBAN', $orgIban)
                                        . $row('Bancă', $orgBank)
                                        . '</dl>';
                                }

                                // Event
                                $event = $record->event;
                                $eventHtml = '<div class="ep-doc-empty">' . e(__('Eveniment nesetat')) . '</div>';
                                if ($event) {
                                    $eventName = is_array($event->title)
                                        ? ($event->title['ro'] ?? $event->title['en'] ?? reset($event->title) ?: '-')
                                        : ($event->title ?? '-');
                                    $eventDate = $event->event_date?->format('d.m.Y') ?? '-';
                                    if ($event->start_time) $eventDate .= ' ' . $event->start_time;

                                    $venue = $event->venue;
                                    $venueName = $venue ? ($venue->getTranslation('name', 'ro') ?? '-') : '-';

                                    $eventHtml = '<dl>'
                                        . $row('Eveniment', '<strong>' . e((string) $eventName) . '</strong>')
                                        . $row('Data', e($eventDate))
                                        . $row('Locație', e((string) $venueName))
                                        . $row('Adresă', e((string) ($venue?->address ?? '-')))
                                        . $row('Oraș', e((string) ($venue?->city ?? '-')))
                                        . '</dl>';
                                }

                                return new HtmlString(
                                    '<div class="ep-doc-two">'
                                    . '<div class="ep-doc-card"><h3>' . e(__('Organizator')) . '</h3>' . $orgHtml . '</div>'
                                    . '<div class="ep-doc-card"><h3>' . e(__('Eveniment')) . '</h3>' . $eventHtml . '</div>'
                                    . '</div>'
                                );
                            }),
                    ]),

                // ── Decont Details (only for decont type) ──
                Section::make(__('Detalii Decont'))
                    ->icon('heroicon-o-banknotes')
                    ->visible(fn ($record) => $record?->document_type === 'decont')
                    ->schema([
                        Forms\Components\Placeholder::make('decont_details')
                            ->label('')
                            ->content(function ($record) {
                                if (!$record || $record->document_type !== 'decont') return '-';

                                $payout = $record->payout;
                                if (!$payout) {
                                    return new HtmlString('<div style="color:#888;font-style:italic;">Niciun decont asociat acestui document.</div>');
                                }

                                $payout->loadMissing(['organizer', 'invoice']);
                                $org = $payout->organizer;
                                $event = $record->event;

                                // Count deconts for this event
                                $decontCount = MarketplacePayout::where('event_id', $payout->event_id)
                                    ->where('marketplace_organizer_id', $payout->marketplace_organizer_id)
                                    ->whereIn('status', ['approved', 'processing', 'completed'])
                                    ->count();
                                $thisDecontNr = MarketplacePayout::where('event_id', $payout->event_id)
                                    ->where('marketplace_organizer_id', $payout->marketplace_organizer_id)
                                    ->whereIn('status', ['approved', 'processing', 'completed'])
                                    ->where('id', '<=', $payout->id)
                                    ->count();

                                // Balance info
                                $availableBalance = number_format((float) ($org?->available_balance ?? 0), 2, '.', ',');
                                $pendingBalance = number_format((float) ($org?->pending_balance ?? 0), 2, '.', ',');

                                // Payout amounts
                                $gross = number_format((float) $payout->gross_amount, 2, '.', ',');
                                $commission = number_format((float) $payout->commission_amount, 2, '.', ',');
                                $fees = number_format((float) $payout->fees_amount, 2, '.', ',');
                                $adjustments = number_format((float) $payout->adjustments_amount, 2, '.', ',');
                                $net = number_format((float) $payout->amount, 2, '.', ',');
                                $currency = e($payout->currency ?? 'RON');
                                $status = e($payout->status ?? '-');
                                $statusColor = match ($payout->status) {
                                    'completed' => '#059669',
                                    'approved' => '#2563eb',
                                    'processing' => '#d97706',
                                    'pending' => '#6b7280',
                                    'rejected' => '#dc2626',
                                    'cancelled' => '#9ca3af',
                                    default => '#6b7280',
                                };
                                $reference = e($payout->reference ?? '-');

                                // Invoice info
                                $invoice = $payout->invoice;
                                $invoiceHtml = '<span style="color:#dc2626;font-weight:600;">' . e(__('Factură negenerată')) . '</span>';
                                if ($invoice) {
                                    $invNum = e($invoice->number ?? $invoice->invoice_number ?? '-');
                                    $invDate = $invoice->issued_at?->format('d.m.Y') ?? ($invoice->created_at?->format('d.m.Y') ?? '-');
                                    $invAmount = number_format((float) ($invoice->total ?? $invoice->amount ?? 0), 2, '.', ',');
                                    $invoiceUrl = PayoutResource::getUrl('view', ['record' => $payout]);
                                    $invoiceHtml = "<span style='color:#059669;font-weight:600;'>{$invNum}</span> — {$invDate} — {$invAmount} {$currency}";
                                }

                                // Ticket breakdown
                                $breakdownHtml = '';
                                $breakdown = $payout->ticket_breakdown;
                                if (!empty($breakdown) && is_array($breakdown)) {
                                    $rows = '';
                                    foreach ($breakdown as $item) {
                                        $ttName = e($item['name'] ?? '-');
                                        $ttQty = (int) ($item['qty'] ?? 0);
                                        $ttPrice = number_format((float) ($item['price'] ?? 0), 2, '.', ',');
                                        $ttTotal = number_format((float) ($item['total'] ?? 0), 2, '.', ',');
                                        $ttComm = number_format((float) ($item['commission'] ?? 0), 2, '.', ',');
                                        $rows .= "<tr>
                                            <td style='padding:6px 8px;border-bottom:1px solid #f0f0f0;font-size:12px;'>{$ttName}</td>
                                            <td style='padding:6px 8px;border-bottom:1px solid #f0f0f0;text-align:center;font-size:12px;'>{$ttQty}</td>
                                            <td style='padding:6px 8px;border-bottom:1px solid #f0f0f0;text-align:right;font-size:12px;'>{$ttPrice}</td>
                                            <td style='padding:6px 8px;border-bottom:1px solid #f0f0f0;text-align:right;font-size:12px;'>{$ttTotal}</td>
                                            <td style='padding:6px 8px;border-bottom:1px solid #f0f0f0;text-align:right;font-size:12px;'>{$ttComm}</td>
                                        </tr>";
                                    }
                                    $breakdownHtml = "
                                    <div style='margin-top:16px;'>
                                        <div style='font-size:11px;color:#888;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:6px;'>Detaliu bilete</div>
                                        <table style='width:100%;border-collapse:collapse;border:1px solid #e5e7eb;border-radius:6px;overflow:hidden;'>
                                            <thead>
                                                <tr style='background:#f3f4f6;'>
                                                    <th style='padding:6px 8px;text-align:left;font-size:11px;color:#555;font-weight:600;'>Tip bilet</th>
                                                    <th style='padding:6px 8px;text-align:center;font-size:11px;color:#555;font-weight:600;'>Qty</th>
                                                    <th style='padding:6px 8px;text-align:right;font-size:11px;color:#555;font-weight:600;'>Preț</th>
                                                    <th style='padding:6px 8px;text-align:right;font-size:11px;color:#555;font-weight:600;'>Total</th>
                                                    <th style='padding:6px 8px;text-align:right;font-size:11px;color:#555;font-weight:600;'>Comision</th>
                                                </tr>
                                            </thead>
                                            <tbody>{$rows}</tbody>
                                        </table>
                                    </div>";
                                }

                                return new HtmlString("
                                <div style='display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:16px;'>
                                    <div style='padding:12px;border:1px solid #e5e7eb;border-radius:8px;background:#f0fdf4;'>
                                        <div style='font-size:10px;color:#888;text-transform:uppercase;letter-spacing:1px;margin-bottom:8px;'>Referință decont</div>
                                        <div style='font-size:16px;font-weight:700;color:#1a1a1a;'>{$reference}</div>
                                        <div style='margin-top:4px;'><span style='display:inline-block;padding:2px 8px;border-radius:4px;font-size:11px;font-weight:600;color:#fff;background:{$statusColor};'>{$status}</span></div>
                                        <div style='margin-top:8px;font-size:12px;color:#555;'>Decont <strong>{$thisDecontNr}</strong> din <strong>{$decontCount}</strong> pentru acest eveniment</div>
                                    </div>
                                    <div style='padding:12px;border:1px solid #e5e7eb;border-radius:8px;background:#fefce8;'>
                                        <div style='font-size:10px;color:#888;text-transform:uppercase;letter-spacing:1px;margin-bottom:8px;'>Balanță organizator</div>
                                        <div style='font-size:12px;color:#555;line-height:1.8;'>
                                            <div><strong>Disponibil:</strong> {$availableBalance} {$currency}</div>
                                            <div><strong>În așteptare:</strong> {$pendingBalance} {$currency}</div>
                                        </div>
                                    </div>
                                </div>

                                <div style='display:grid; grid-template-columns:repeat(5, 1fr); gap:10px; margin-bottom:16px;'>
                                    <div style='padding:10px;border:1px solid #e5e7eb;border-radius:8px;text-align:center;'>
                                        <div style='font-size:10px;color:#888;text-transform:uppercase;'>Brut</div>
                                        <div style='font-size:15px;font-weight:700;'>{$gross}</div>
                                        <div style='font-size:10px;color:#888;'>{$currency}</div>
                                    </div>
                                    <div style='padding:10px;border:1px solid #e5e7eb;border-radius:8px;text-align:center;'>
                                        <div style='font-size:10px;color:#888;text-transform:uppercase;'>Comision</div>
                                        <div style='font-size:15px;font-weight:700;color:#dc2626;'>-{$commission}</div>
                                        <div style='font-size:10px;color:#888;'>{$currency}</div>
                                    </div>
                                    <div style='padding:10px;border:1px solid #e5e7eb;border-radius:8px;text-align:center;'>
                                        <div style='font-size:10px;color:#888;text-transform:uppercase;'>Taxe</div>
                                        <div style='font-size:15px;font-weight:700;color:#dc2626;'>-{$fees}</div>
                                        <div style='font-size:10px;color:#888;'>{$currency}</div>
                                    </div>
                                    <div style='padding:10px;border:1px solid #e5e7eb;border-radius:8px;text-align:center;'>
                                        <div style='font-size:10px;color:#888;text-transform:uppercase;'>Ajustări</div>
                                        <div style='font-size:15px;font-weight:700;color:#d97706;'>-{$adjustments}</div>
                                        <div style='font-size:10px;color:#888;'>{$currency}</div>
                                    </div>
                                    <div style='padding:10px;border:1px solid #059669;border-radius:8px;text-align:center;background:#f0fdf4;'>
                                        <div style='font-size:10px;color:#059669;text-transform:uppercase;font-weight:600;'>Net de plată</div>
                                        <div style='font-size:17px;font-weight:800;color:#059669;'>{$net}</div>
                                        <div style='font-size:10px;color:#059669;'>{$currency}</div>
                                    </div>
                                </div>

                                <div style='padding:10px;border:1px solid #e5e7eb;border-radius:8px;background:#fafbfc;'>
                                    <div style='font-size:10px;color:#888;text-transform:uppercase;letter-spacing:1px;margin-bottom:4px;'>Factură asociată</div>
                                    <div style='font-size:13px;'>{$invoiceHtml}</div>
                                </div>

                                {$breakdownHtml}
                                ");
                            }),
                    ]),

                // ── Document Preview ──
                Section::make(__('Previzualizare Document'))
                    ->icon('heroicon-o-eye')
                    ->schema([
                        Forms\Components\Placeholder::make('document_preview')
                            ->label('')
                            ->content(function ($record) {
                                if (!$record || !$record->html_content) {
                                    return 'Conținutul documentului nu este disponibil.';
                                }

                                $htmlContent = htmlspecialchars($record->html_content, ENT_QUOTES, 'UTF-8');

                                return new HtmlString("
                                    <div class='border border-gray-200 rounded-lg overflow-hidden bg-white'>
                                        <iframe
                                            id='document-preview-iframe'
                                            class='w-full'
                                            style='height: 800px; border: none;'
                                            sandbox=''
                                            srcdoc='{$htmlContent}'
                                        ></iframe>
                                    </div>
                                ");
                            }),
                    ])
                    ->collapsible(),
            ])
            ->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label(__('Document'))
                    ->description(function ($record) {
                        $title = $record->event?->title;
                        $name = is_array($title) ? ($title['ro'] ?? $title['en'] ?? (reset($title) ?: null)) : $title;

                        return $name ? \Illuminate\Support\Str::limit((string) $name, 60) : null;
                    })
                    ->searchable()
                    ->sortable()
                    ->wrap(),

                Tables\Columns\TextColumn::make('document_type')
                    ->label(__('Type'))
                    ->html()
                    ->state(function ($record) {
                        $tone = match ($record->document_type) {
                            'cerere_avizare', 'cerere_avizare_inregistrat' => 'info',
                            'declaratie_impozite', 'declaratie_impozite_inregistrat' => 'ok',
                            'organizer_contract' => 'info',
                            'decont', 'decont_ontop', 'decont_inclus' => 'warn',
                            'pv_distrugere', 'pv_distrugere_inregistrat' => 'bad',
                            default => 'mute',
                        };
                        $label = OrganizerDocument::TYPES[$record->document_type] ?? $record->document_type;

                        return '<span class="ep-pill ep-pill--' . $tone . '">' . e((string) $label) . '</span>';
                    }),

                Tables\Columns\TextColumn::make('organizer.company_name')
                    ->label(__('Organizer'))
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('event.title')
                    ->label(__('Event'))
                    ->formatStateUsing(function ($state) {
                        if (is_array($state)) {
                            return $state['ro'] ?? $state['en'] ?? reset($state) ?: '-';
                        }
                        return $state ?? '-';
                    })
                    ->limit(40)
                    ->tooltip(function ($record) {
                        $title = $record->event?->title;
                        if (is_array($title)) {
                            return $title['ro'] ?? $title['en'] ?? reset($title) ?: null;
                        }
                        return $title;
                    })
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('issued_at')
                    ->label(__('Issued'))
                    ->dateTime('d.m.Y', timezone: \App\Support\MarketplaceTz::tz())
                    ->sortable(),

                Tables\Columns\TextColumn::make('file_size')
                    ->label(__('Size'))
                    ->formatStateUsing(fn ($record) => $record->formatted_file_size)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('issued_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('document_type')
                    ->label(__('Type'))
                    ->options(OrganizerDocument::TYPES),

                Tables\Filters\SelectFilter::make('marketplace_organizer_id')
                    ->label(__('Organizer'))
                    ->relationship('organizer', 'company_name')
                    ->getOptionLabelFromRecordUsing(fn ($record) => $record->company_name ?? $record->name ?? 'Unknown')
                    ->searchable()
                    ->preload(),
            ])
            ->actions([
                Action::make('view')
                    ->label('')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->tooltip(__('Vezi'))
                    ->url(fn ($record) => static::getUrl('view', ['record' => $record])),
                Action::make('download')
                    ->label('')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('primary')
                    ->tooltip(__('Descarcă PDF'))
                    ->url(fn ($record) => $record->download_url)
                    ->openUrlInNewTab()
                    ->visible(fn ($record) => $record->file_path),
            ])
            ->bulkActions([
                \Filament\Actions\BulkAction::make('delete_selected')
                    ->label(__('Șterge selectate'))
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(__('Șterge documentele selectate'))
                    ->modalDescription(__('Ești sigur? Fișierele PDF vor fi șterse permanent.'))
                    ->deselectRecordsAfterCompletion()
                    ->action(function (\Illuminate\Database\Eloquent\Collection $records) {
                        foreach ($records as $doc) {
                            if ($doc->file_path) {
                                \Illuminate\Support\Facades\Storage::disk('public')->delete($doc->file_path);
                            }
                            $doc->delete();
                        }
                        \Filament\Notifications\Notification::make()
                            ->title($records->count() . ' documente șterse')
                            ->success()
                            ->send();
                    }),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrganizerDocuments::route('/'),
            'view' => Pages\ViewOrganizerDocument::route('/{record}'),
        ];
    }
}
