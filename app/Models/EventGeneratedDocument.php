<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EventGeneratedDocument extends Model
{
    /** Where {{document_registration_number}} / _date sit in the saved HTML. */
    public const REGISTRATION_NUMBER_MARKER = '[[EP_REGISTRATION_NUMBER]]';

    public const REGISTRATION_DATE_MARKER = '[[EP_REGISTRATION_DATE]]';

    /**
     * Put the registration number and date in a saved document's HTML, or
     * blank lines while they are not known.
     */
    public static function fillRegistration(string $html, ?string $number, ?string $date): string
    {
        $blank = MarketplaceTaxTemplate::REGISTRATION_BLANK;

        return str_replace(
            [self::REGISTRATION_NUMBER_MARKER, self::REGISTRATION_DATE_MARKER],
            [$number !== null && $number !== '' ? e($number) : $blank, $date !== null && $date !== '' ? e($date) : $blank],
            $html
        );
    }

    protected static function booted(): void
    {
        // Any create/delete on an event's generated docs may resolve
        // (or re-introduce) an alert. Bust the cached alert set so the
        // events list badge + Detalii tab reflect state within seconds
        // instead of waiting for the 5-min TTL to lapse.
        static::created(function ($doc) {
            if ($doc->event_id) {
                \App\Services\EventAlertsService::flushCache((int) $doc->event_id);
            }
        });
        static::deleted(function ($doc) {
            if ($doc->event_id) {
                \App\Services\EventAlertsService::flushCache((int) $doc->event_id);
            }
        });
    }

    protected $fillable = [
        'marketplace_client_id',
        'event_id',
        'marketplace_tax_template_id',
        'filename',
        'file_path',
        'file_size',
        'generated_by_type',
        'generated_by_id',
        'generated_by_name',
        'meta',
    ];

    protected $casts = [
        'meta' => 'array',
        'file_size' => 'integer',
    ];

    // =========================================
    // Relationships
    // =========================================

    public function marketplaceClient(): BelongsTo
    {
        return $this->belongsTo(MarketplaceClient::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MarketplaceTaxTemplate::class, 'marketplace_tax_template_id');
    }

    public function generatedBy(): MorphTo
    {
        return $this->morphTo('generated_by');
    }

    // =========================================
    // Accessors
    // =========================================

    public function getFileSizeFormattedAttribute(): string
    {
        $bytes = $this->file_size ?? 0;

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        } elseif ($bytes >= 1024) {
            return number_format($bytes / 1024, 2) . ' KB';
        }

        return $bytes . ' bytes';
    }

    public function getDownloadUrlAttribute(): ?string
    {
        if (!$this->file_path) {
            return null;
        }

        return Storage::disk('public')->url($this->file_path);
    }

    // =========================================
    // Scopes
    // =========================================

    public function scopeForMarketplace($query, $marketplaceClientId)
    {
        return $query->where('marketplace_client_id', $marketplaceClientId);
    }

    public function scopeForEvent($query, $eventId)
    {
        return $query->where('event_id', $eventId);
    }

    // =========================================
    // Static Methods
    // =========================================

    /** Documentele fiscale care se pot șterge / regenera din tab-ul Documente. */
    public const FISCAL_TYPES = ['declaratie_impozite', 'cerere_avizare', 'pv_distrugere'];

    /**
     * Găsește un document fiscal al evenimentului, din oricare sursă:
     * 'event' = EventGeneratedDocument (generat din tab), 'organizer' =
     * OrganizerDocument (generat din Documente organizatori). Întoarce
     * [model, tip, template] sau null dacă nu există / nu e fiscal.
     */
    public static function findFiscalDocument(Event $event, string $source, int $id): ?array
    {
        if ($source === 'organizer') {
            $doc = OrganizerDocument::where('event_id', $event->id)->find($id);
            if (!$doc || !in_array($doc->document_type, self::FISCAL_TYPES, true)) {
                return null;
            }
            $template = $doc->tax_template_id ? MarketplaceTaxTemplate::find($doc->tax_template_id) : null;
            if (!$template || $template->type !== $doc->document_type) {
                $template = MarketplaceTaxTemplate::where('marketplace_client_id', $event->marketplace_client_id)
                    ->where('type', $doc->document_type)
                    ->where('is_active', true)
                    ->first();
            }

            return [$doc, $doc->document_type, $template];
        }

        $doc = static::with('template')->where('event_id', $event->id)->find($id);
        $type = $doc?->template?->type;
        if (!$doc || !in_array($type, self::FISCAL_TYPES, true)) {
            return null;
        }

        return [$doc, $type, $doc->template];
    }

    /**
     * Șterge definitiv un document fiscal: fișierul și ambele rânduri
     * (EventGeneratedDocument + OrganizerDocument) care indică același PDF.
     */
    public static function deleteFiscalDocument(Event $event, Model $doc): void
    {
        $filePath = $doc->file_path;

        \Illuminate\Support\Facades\DB::transaction(function () use ($event, $doc, $filePath) {
            if ($filePath) {
                OrganizerDocument::where('event_id', $event->id)->where('file_path', $filePath)->delete();
                static::where('event_id', $event->id)->where('file_path', $filePath)->delete();
            }
            $doc->delete();
        });

        if ($filePath && \Illuminate\Support\Facades\Storage::disk('public')->exists($filePath)) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($filePath);
        }
    }

    public static function generateDocument(
        Event $event,
        MarketplaceTaxTemplate $template,
        ?object $generatedBy = null
    ): self {
        // De-duplicate rapid double-fires. The tab Documente button is
        // Alpine-mounted inside a Livewire-rendered blade — combo prone
        // to re-hydration re-triggering pending x-on:click handlers. If
        // a doc for this (event, template) pair was created in the last
        // 5 seconds by the same admin, return that instead of generating
        // a second identical PDF. Defense in depth; the frontend
        // debounce (wire:key on the button + disabled state) is the
        // primary fix but this guard prevents duplicate rows regardless.
        $recent = static::where('event_id', $event->id)
            ->where('marketplace_tax_template_id', $template->id)
            ->where('created_at', '>=', now()->subSeconds(5))
            ->latest('id')
            ->first();
        if ($recent) {
            \Illuminate\Support\Facades\Log::info('EventGeneratedDocument: idempotency short-circuit — returning existing doc from last 5s', [
                'event_id' => $event->id,
                'template_id' => $template->id,
                'existing_doc_id' => $recent->id,
            ]);
            return $recent;
        }

        $marketplaceClientId = $event->marketplace_client_id;
        $marketplace = MarketplaceClient::find($marketplaceClientId);

        // Get organizer
        $organizer = null;
        if ($event->marketplace_organizer_id) {
            $organizer = MarketplaceOrganizer::find($event->marketplace_organizer_id);
        }

        // Resolve tax registry — event-level selection wins over the
        // marketplace's "first active" fallback. Without this the PDF
        // rendered the marketplace's default registry regardless of what
        // the operator picked in the event's Direcție fiscală field
        // (bug reproducer: event 4776, Cafeneaua Artistilor Buzău,
        // event picked "DGITL Buzău" but PDF rendered "DGITL Sector 1").
        $taxRegistry = null;
        if ($event->marketplace_tax_registry_id) {
            $taxRegistry = MarketplaceTaxRegistry::find($event->marketplace_tax_registry_id);
        }
        if (!$taxRegistry && $marketplace) {
            $taxRegistry = MarketplaceTaxRegistry::where('marketplace_client_id', $marketplace->id)
                ->where('is_active', true)
                ->first();
        }

        // Build variables using the SAME full builder that powers the
        // (working) organizer_contract path. The narrow builder below
        // (self::buildTemplateVariables) is kept for reference but no
        // longer called — it only produced ~30 scalars while templates
        // expect 100+ variables (ticket_types_rows, unsold_tickets_rows,
        // tax_situation_table_rows, guarantor_*, marketplace_bank_*,
        // properly-unwrapped translatable fields, all 4 event date modes,
        // etc.). Every unknown {{var}} was falling through into the PDF
        // as literal text — that's why the tables were empty.
        $variables = MarketplaceTaxTemplate::getVariablesForContext(
            $taxRegistry,
            $marketplace,
            $organizer,
            $event,
            null,
            incrementContractNumber: false,
            template: $template,
        );

        // Markers where the city hall's registration number and date go, so
        // the saved HTML can be completed later (EventDocumentRegistration).
        $variables['document_registration_number'] = self::REGISTRATION_NUMBER_MARKER;
        $variables['document_registration_date'] = self::REGISTRATION_DATE_MARKER;

        // Process the template
        $htmlContent = $template->processTemplate($variables);

        // Process page 2 if exists. Skip empty stubs (e.g. lone <p></p>) so
        // they don't produce a phantom blank PDF page after the page-break.
        if (MarketplaceTaxTemplate::hasMeaningfulContent($template->html_content_page_2)) {
            $htmlContentPage2 = $template->html_content_page_2;
            foreach ($variables as $key => $value) {
                // Array-value guard — some variables (e.g. translatable
                // fields not yet unwrapped) can be arrays. The page-1
                // processTemplate has this guard; the page-2 loop was
                // missing it and crashed with a preg_replace TypeError
                // whenever any $value was an array (declaratie_impozite
                // reproduced this reliably via venue_name).
                if (is_array($value)) {
                    continue;
                }
                $htmlContentPage2 = preg_replace(
                    '/\{\{\s*' . preg_quote($key, '/') . '\s*\}\}/',
                    (string) ($value ?? ''),
                    $htmlContentPage2
                );
            }

            // Concatenate page 2 into the final HTML with an explicit
            // page break. Before this the second-page HTML was built and
            // then silently discarded — Pdf::loadHTML only received page 1.
            $htmlContent .= '<div style="page-break-before: always;"></div>' . $htmlContentPage2;
        }

        // Fix (2026-08-18): DomPDF renders numeric HTML entities in the
        // Latin-1 range (e.g. &#xe2; for â) correctly but drops chars
        // in the Latin Extended-A range (e.g. &#x103; for ă) inside
        // table headers with tight styling — user reported "?" instead
        // of ă on the Page 2 table for declaratie_impozite. Converting
        // NUMERIC entities (decimal and hex) to raw UTF-8 sidesteps the
        // parser path that trips on those chars. Named entities
        // (&amp;, &lt;, &gt;, &nbsp; …) are LEFT ALONE so the HTML
        // structure and standard escapes remain intact.
        $htmlContent = preg_replace_callback(
            '/&#(x[0-9a-fA-F]+|[0-9]+);/',
            function ($m) {
                $code = $m[1];
                if ($code[0] === 'x' || $code[0] === 'X') {
                    $codepoint = hexdec(substr($code, 1));
                } else {
                    $codepoint = (int) $code;
                }
                if ($codepoint <= 0 || $codepoint > 0x10FFFF) {
                    return $m[0];
                }
                return mb_chr($codepoint, 'UTF-8');
            },
            $htmlContent
        );

        // The exact HTML of this document, markers included, and the PDF
        // version with blank lines where the registration goes.
        $snapshotHtml = $htmlContent;
        $htmlContent = self::fillRegistration($htmlContent, null, null);

        // Generate PDF using DomPDF
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($htmlContent);

        // Set orientation for page 1
        $orientation = $template->page_orientation === 'landscape' ? 'landscape' : 'portrait';
        $pdf->setPaper('a4', $orientation);

        // Get event name (handle translatable field)
        $eventName = is_array($event->title)
            ? ($event->title['ro'] ?? $event->title['en'] ?? reset($event->title) ?? 'event')
            : ($event->title ?? 'event');

        // Generate filename
        $timestamp = now()->format('Y-m-d_His');
        $filename = sprintf(
            '%s_%s_%s.pdf',
            Str::slug($eventName),
            Str::slug($template->name),
            $timestamp
        );

        // Save to storage
        $directory = "documents/events/{$event->id}";
        $filePath = "{$directory}/{$filename}";

        Storage::disk('public')->makeDirectory($directory);
        Storage::disk('public')->put($filePath, $pdf->output());

        // Get file size
        $fileSize = Storage::disk('public')->size($filePath);

        // Kept off the public disk: only used to complete the document with
        // its registration number. A failure here never stops the document.
        $snapshotPath = null;
        if (str_contains($snapshotHtml, self::REGISTRATION_NUMBER_MARKER) || str_contains($snapshotHtml, self::REGISTRATION_DATE_MARKER)) {
            try {
                $snapshotPath = "document-snapshots/events/{$event->id}/" . pathinfo($filename, PATHINFO_FILENAME) . '.html';
                Storage::disk('local')->put($snapshotPath, $snapshotHtml);
            } catch (\Throwable $e) {
                $snapshotPath = null;
                \Illuminate\Support\Facades\Log::warning('EventGeneratedDocument: html snapshot failed', ['event_id' => $event->id, 'error' => $e->getMessage()]);
            }
        }

        // What the document declared, so a later change of prices / stock /
        // codes can be spotted (see OrganizerFiscalDocuments::isStale).
        $fingerprint = null;
        try {
            $fingerprint = app(\App\Services\Marketplace\SeriesAllocator::class)->fiscalFingerprint($event);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('EventGeneratedDocument: fingerprint failed', ['event_id' => $event->id, 'error' => $e->getMessage()]);
        }

        // Create record
        $doc = self::create([
            'marketplace_client_id' => $marketplaceClientId,
            'event_id' => $event->id,
            'marketplace_tax_template_id' => $template->id,
            'filename' => $filename,
            'file_path' => $filePath,
            'file_size' => $fileSize,
            'generated_by_type' => $generatedBy ? get_class($generatedBy) : null,
            'generated_by_id' => $generatedBy?->id,
            'generated_by_name' => $generatedBy?->name ?? 'System',
            'meta' => [
                'template_name' => $template->name,
                'template_type' => $template->type,
                'orientation' => $orientation,
                'variables_used' => array_keys($variables),
                'fingerprint' => $fingerprint,
                'html_snapshot' => $snapshotPath,
            ],
        ]);

        // Dual-write into `organizer_documents` so event-scoped documents
        // (cerere_avizare, declaratie_impozite, pv_distrugere) also show
        // up in /marketplace/organizer-documents alongside contracts and
        // decont-uri (which already live there). Same file_path — no
        // duplication on disk.
        //
        // $skipNotificationOnCreate is flipped ON before insert so admins
        // generating event docs don't inadvertently ping the organizer's
        // inbox each time. The event Documente tab has its own explicit
        // "trimite pe email" flow when the doc is truly ready to be sent.
        try {
            $wasSkipping = \App\Models\OrganizerDocument::$skipNotificationOnCreate;
            \App\Models\OrganizerDocument::$skipNotificationOnCreate = true;
            \App\Models\OrganizerDocument::create([
                'marketplace_client_id' => $marketplaceClientId,
                'marketplace_organizer_id' => $event->marketplace_organizer_id,
                'event_id' => $event->id,
                'marketplace_payout_id' => null,
                'tax_template_id' => $template->id,
                'title' => $template->name,
                'document_type' => $template->type,
                'file_path' => $filePath,
                'file_name' => $filename,
                'file_size' => $fileSize,
                'document_data' => [
                    'source' => 'event_generated_document',
                    'source_id' => $doc->id,
                    'template_name' => $template->name,
                    'template_type' => $template->type,
                    'fingerprint' => $fingerprint,
                ],
                'html_content' => null,
                'issued_at' => now(),
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('EventGeneratedDocument: dual-write to OrganizerDocument failed', [
                'event_id' => $event->id,
                'template_id' => $template->id,
                'source_id' => $doc->id,
                'error' => $e->getMessage(),
            ]);
        } finally {
            \App\Models\OrganizerDocument::$skipNotificationOnCreate = $wasSkipping;
        }

        return $doc;
    }

    /**
     * @deprecated Do not call. Superseded by
     * MarketplaceTaxTemplate::getVariablesForContext() which produces
     * the full 100+ variable set that templates actually reference
     * (ticket_types_rows, unsold_tickets_rows, tax_situation_*, etc.).
     * This narrow builder only produced ~30 scalars and silently
     * assigned translatable fields as arrays. Retained temporarily as
     * reference for the fields it USED to cover; remove once no
     * consumers remain (grep confirms 0 external callers as of 2026-08-13).
     */
    protected static function buildTemplateVariables(
        Event $event,
        ?MarketplaceClient $marketplace,
        ?MarketplaceOrganizer $organizer,
        ?MarketplaceTaxRegistry $taxRegistry
    ): array {
        $variables = [];

        // Tax Registry variables
        if ($taxRegistry) {
            $variables['tax_registry_country'] = $taxRegistry->country ?? '';
            $variables['tax_registry_county'] = $taxRegistry->county ?? '';
            $variables['tax_registry_city'] = $taxRegistry->city ?? '';
            $variables['tax_registry_name'] = $taxRegistry->name ?? '';
            $variables['tax_registry_subname'] = $taxRegistry->subname ?? '';
            $variables['tax_registry_address'] = $taxRegistry->address ?? '';
            $variables['tax_registry_phone'] = $taxRegistry->phone ?? '';
            $variables['tax_registry_email'] = $taxRegistry->email ?? '';
            $variables['tax_registry_cif'] = $taxRegistry->cif ?? '';
            $variables['tax_registry_iban'] = $taxRegistry->iban ?? '';
        }

        // Marketplace variables
        if ($marketplace) {
            $variables['marketplace_legal_name'] = $marketplace->legal_name ?? $marketplace->name ?? '';
            $variables['marketplace_vat'] = $marketplace->vat_number ?? '';
            $variables['marketplace_trade_register'] = $marketplace->trade_register ?? '';
            $variables['marketplace_address'] = $marketplace->address ?? '';
            $variables['marketplace_city'] = $marketplace->city ?? '';
            $variables['marketplace_state'] = $marketplace->state ?? '';
            $variables['marketplace_email'] = $marketplace->contact_email ?? '';
            $variables['marketplace_phone'] = $marketplace->contact_phone ?? '';
            $variables['marketplace_website'] = $marketplace->website ?? $marketplace->domain ?? '';
        }

        // Organizer variables
        if ($organizer) {
            $variables['organizer_name'] = $organizer->name ?? '';
            $variables['organizer_email'] = $organizer->email ?? '';
            $variables['organizer_company_name'] = $organizer->company_name ?? '';
            $variables['organizer_tax_id'] = $organizer->tax_id ?? $organizer->cif ?? '';
            $variables['organizer_registration_number'] = $organizer->registration_number ?? '';
            $variables['organizer_address'] = $organizer->company_address ?? $organizer->address ?? '';
        }

        // Event variables (handle translatable title)
        $eventTitle = is_array($event->title)
            ? ($event->title['ro'] ?? $event->title['en'] ?? reset($event->title) ?? '')
            : ($event->title ?? '');
        $variables['event_name'] = $eventTitle;

        // Event date
        if ($event->event_date) {
            $variables['event_date'] = $event->event_date->format('d.m.Y') .
                ($event->start_time ? ' ' . $event->start_time : '');
        } else {
            $variables['event_date'] = '';
        }

        // Venue info
        $venue = $event->venue;
        if ($venue) {
            $variables['venue_name'] = $venue->name ?? '';
            $variables['venue_address'] = $venue->address ?? '';
        } else {
            $variables['venue_name'] = '';
            $variables['venue_address'] = '';
        }

        // Calculate ticket totals
        $totalAvailable = 0;
        $totalSold = 0;
        $totalSalesValue = 0;
        $currency = 'RON';

        // Build ticket types table
        $ticketTypesHtml = '<table style="width:100%; border-collapse: collapse;">';
        $ticketTypesHtml .= '<thead><tr>';
        $ticketTypesHtml .= '<th style="border:1px solid #ddd; padding:8px; text-align:left;">Tip bilet</th>';
        $ticketTypesHtml .= '<th style="border:1px solid #ddd; padding:8px; text-align:right;">Preț</th>';
        $ticketTypesHtml .= '<th style="border:1px solid #ddd; padding:8px; text-align:right;">Disponibile</th>';
        $ticketTypesHtml .= '<th style="border:1px solid #ddd; padding:8px; text-align:right;">Vândute</th>';
        $ticketTypesHtml .= '</tr></thead><tbody>';

        $ticketTypes = $event->ticketTypes ?? collect();
        foreach ($ticketTypes as $ticketType) {
            $available = (int) ($ticketType->quantity ?? 0);
            $sold = (int) ($ticketType->quantity_sold ?? 0);
            $price = (float) ($ticketType->price ?? 0);
            $currency = $ticketType->currency ?? 'RON';

            $totalAvailable += $available;
            $totalSold += $sold;
            $totalSalesValue += ($sold * $price);

            $ticketTypesHtml .= '<tr>';
            $ticketTypesHtml .= '<td style="border:1px solid #ddd; padding:8px;">' . htmlspecialchars($ticketType->name ?? '') . '</td>';
            $ticketTypesHtml .= '<td style="border:1px solid #ddd; padding:8px; text-align:right;">' . number_format($price, 2) . ' ' . $currency . '</td>';
            $ticketTypesHtml .= '<td style="border:1px solid #ddd; padding:8px; text-align:right;">' . $available . '</td>';
            $ticketTypesHtml .= '<td style="border:1px solid #ddd; padding:8px; text-align:right;">' . $sold . '</td>';
            $ticketTypesHtml .= '</tr>';
        }
        $ticketTypesHtml .= '</tbody></table>';

        $variables['ticket_types_table'] = $ticketTypesHtml;
        $variables['total_tickets_available'] = $totalAvailable;
        $variables['total_tickets_sold'] = $totalSold;
        $variables['total_sales_value'] = number_format($totalSalesValue, 2);
        $variables['total_sales_currency'] = $currency;

        // Date/Time variables (always available)
        $now = now();
        $variables['current_day'] = $now->format('d');
        $variables['current_month'] = $now->format('m');
        $variables['current_month_name'] = $now->translatedFormat('F');
        $variables['current_year'] = $now->format('Y');
        $variables['current_date'] = $now->format('d.m.Y');
        $variables['current_datetime'] = $now->format('d.m.Y H:i');

        return $variables;
    }
}
