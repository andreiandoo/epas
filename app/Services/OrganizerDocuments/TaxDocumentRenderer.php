<?php

namespace App\Services\OrganizerDocuments;

use App\Models\MarketplaceClient;
use App\Models\MarketplaceOrganizer;
use App\Models\MarketplaceTaxRegistry;
use App\Models\MarketplaceTaxTemplate;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;

/**
 * Builds an organizer document (fiscal template → HTML → PDF) for one or more events.
 * Used by "Generează" in the documents list and by "Regenerează" on a document,
 * so both produce the same file (page 2, several events, UTF-8 fixes).
 */
class TaxDocumentRenderer
{
    public const DECONT_TYPES = ['decont', 'decont_ontop', 'decont_inclus'];

    /**
     * Template variables for the events; the first event is the base, the others are aggregated.
     * $incrementContractNumber only on a new organizer contract, never on regeneration.
     */
    public function variables(
        MarketplaceTaxTemplate $template,
        MarketplaceClient $marketplace,
        MarketplaceOrganizer $organizer,
        Collection $events,
        bool $incrementContractNumber = false
    ): array {
        $first = $events->first();

        $taxRegistry = null;
        if ($first && $first->marketplace_tax_registry_id) {
            $taxRegistry = MarketplaceTaxRegistry::find($first->marketplace_tax_registry_id);
        }
        if (! $taxRegistry) {
            $taxRegistry = MarketplaceTaxRegistry::where('marketplace_client_id', $marketplace->id)
                ->where('is_active', true)
                ->first();
        }

        $variables = MarketplaceTaxTemplate::getVariablesForContext(
            $taxRegistry,
            $marketplace,
            $organizer,
            $first,
            null,
            $incrementContractNumber,
            null,
            null,
            $template,
        );

        if ($events->count() > 1) {
            $variables['event_date'] = $events->map(function ($event) {
                if ($event->duration_mode === 'range') {
                    $start = $event->range_start_date ? $event->range_start_date->format('d.m.Y') : '';
                    $end = $event->range_end_date ? $event->range_end_date->format('d.m.Y') : '';

                    return $start && $end ? "{$start} - {$end}" : ($start ?: $end);
                }

                return $event->start_date
                    ? $event->start_date->format('d.m.Y H:i')
                    : ($event->event_date ? $event->event_date->format('d.m.Y') : '');
            })->filter()->unique()->values()->implode(', ');

            $variables['event_name'] = $events->map(fn ($event) => $this->eventTitle($event))->filter()->values()->implode(', ');

            $this->aggregateTicketTypeVariables($variables, $events);
        }

        return $variables;
    }

    /** Final HTML: page 1, page 2 when it has real content, UTF-8 and DomPDF fixes. */
    public function html(MarketplaceTaxTemplate $template, array $variables): string
    {
        $html = $this->ensureUtf8Html($template->processTemplate($variables));

        if (MarketplaceTaxTemplate::hasMeaningfulContent($template->html_content_page_2)) {
            $page2 = (new MarketplaceTaxTemplate(['html_content' => $template->html_content_page_2]))->processTemplate($variables);
            $html .= '<div style="page-break-after: always;"></div>' . $this->ensureUtf8Html($page2);
        }

        return $html;
    }

    public function pdf(MarketplaceTaxTemplate $template, string $html): string
    {
        return Pdf::loadHTML($html)
            ->setPaper('A4', $template->page_orientation === 'landscape' ? 'landscape' : 'portrait')
            ->output();
    }

    /** Data saved on the document, so a later regeneration knows every event. */
    public function documentData(MarketplaceTaxTemplate $template, MarketplaceOrganizer $organizer, Collection $events, array $variables): array
    {
        return [
            'event_ids' => $events->pluck('id')->values()->all(),
            'event_names' => $events->map(fn ($e) => $this->eventTitle($e))->values()->all(),
            'event_name' => $variables['event_name'] ?? '',
            'event_date' => $variables['event_date'] ?? '',
            'organizer_name' => $organizer->company_name ?? $organizer->name,
            'template_name' => $template->name,
            'variables' => $variables,
        ];
    }

    public function fileName(string $type, int $organizerId, int $eventId): string
    {
        return sprintf('%s_%s_%s_%s.pdf', $type, $organizerId, $eventId, now()->format('YmdHis'));
    }

    public function eventTitle($event): string
    {
        $title = $event->title ?? $event->name ?? '';
        if (is_array($title)) {
            $title = $title['ro'] ?? $title['en'] ?? (reset($title) ?: '');
        }

        return (string) $title;
    }

    /**
     * Ticket type variables rebuilt from all the events.
     */
    public function aggregateTicketTypeVariables(array &$variables, $events): void
    {
        $totalAvailable = 0;
        $totalSold = 0;
        $totalSalesValue = 0;
        $totalForSale = 0;
        $totalValueForSale = 0;
        $currency = 'RON';

        $ticketTypesHtml = '<table style="width:100%; border-collapse: collapse;">';
        $ticketTypesHtml .= '<thead><tr>';
        $ticketTypesHtml .= '<th style="border:1px solid #ddd; padding:8px; text-align:left;">Ticket Type</th>';
        $ticketTypesHtml .= '<th style="border:1px solid #ddd; padding:8px; text-align:right;">Price</th>';
        $ticketTypesHtml .= '<th style="border:1px solid #ddd; padding:8px; text-align:right;">Available</th>';
        $ticketTypesHtml .= '<th style="border:1px solid #ddd; padding:8px; text-align:right;">Sold</th>';
        $ticketTypesHtml .= '</tr></thead><tbody>';

        $ticketSeriesList = [];
        $ticketRowsHtml = '';

        foreach ($events as $event) {
            if (! $event->ticketTypes) {
                continue;
            }

            foreach ($event->ticketTypes as $ticketType) {
                // Skip non-declarable ticket types
                if (isset($ticketType->is_declarable) && $ticketType->is_declarable === false) {
                    continue;
                }
                // Invitatiile si Test POS nu se declara, oricum ar fi bifa
                $ttMeta = is_array($ticketType->meta ?? null) ? $ticketType->meta : [];
                if ($ticketType->name === 'Invitatie' || ($ttMeta['is_invitation'] ?? false) || $ticketType->isTestPos()) {
                    continue;
                }
                $available = (int) ($ticketType->quota_total ?? $ticketType->capacity ?? 0);
                $sold = (int) ($ticketType->quota_sold ?? 0);
                $price = (float) ($ticketType->display_price ?? $ticketType->price ?? 0);
                $currency = $ticketType->currency ?? 'RON';
                $seriesStart = $ticketType->series_start ?? '';
                $seriesEnd = $ticketType->series_end ?? '';
                $ticketName = htmlspecialchars($ticketType->name ?? '');

                $totalAvailable += $available;
                $totalSold += $sold;
                $totalSalesValue += ($sold * $price);
                $totalForSale += $available;
                $totalValueForSale += ($available * $price);

                $ticketTypesHtml .= '<tr>';
                $ticketTypesHtml .= '<td style="border:1px solid #ddd; padding:8px;">' . $ticketName . '</td>';
                $ticketTypesHtml .= '<td style="border:1px solid #ddd; padding:8px; text-align:right;">' . number_format($price, 2) . ' ' . $currency . '</td>';
                $ticketTypesHtml .= '<td style="border:1px solid #ddd; padding:8px; text-align:right;">' . $available . '</td>';
                $ticketTypesHtml .= '<td style="border:1px solid #ddd; padding:8px; text-align:right;">' . $sold . '</td>';
                $ticketTypesHtml .= '</tr>';

                if ($seriesStart || $seriesEnd) {
                    $ticketSeriesList[] = $ticketName . ': ' . $seriesStart . ' - ' . $seriesEnd;
                }

                $seriesDisplay = ($seriesStart || $seriesEnd) ? $seriesStart . ' - ' . $seriesEnd : '-';
                $ticketRowsHtml .= '<tr>';
                $ticketRowsHtml .= '<td class="left-align">' . $ticketName . '</td>';
                $ticketRowsHtml .= '<td>' . $available . '</td>';
                $ticketRowsHtml .= '<td>' . number_format($price, 2) . '</td>';
                $ticketRowsHtml .= '<td>' . number_format($available * $price, 2) . '</td>';
                $ticketRowsHtml .= '<td><span class="underline-blue">' . $seriesDisplay . '</span></td>';
                $ticketRowsHtml .= '</tr>';
            }
        }

        $ticketTypesHtml .= '</tbody></table>';

        $totalRowHtml = '<tr class="total-row">';
        $totalRowHtml .= '<td><span class="bold">TOTAL</span></td>';
        $totalRowHtml .= '<td>' . $totalForSale . '</td>';
        $totalRowHtml .= '<td>X</td>';
        $totalRowHtml .= '<td>' . number_format($totalValueForSale, 2) . '</td>';
        $totalRowHtml .= '<td>X</td>';
        $totalRowHtml .= '</tr>';

        $variables['ticket_types_table'] = $ticketTypesHtml;
        $variables['ticket_types_series'] = implode("\n", $ticketSeriesList);
        $variables['ticket_types_rows'] = $ticketRowsHtml;
        $variables['ticket_types_total_row'] = $totalRowHtml;
        $variables['total_tickets_for_sale'] = $totalForSale;
        $variables['total_value_for_sale'] = number_format($totalValueForSale, 2);
        $variables['total_tickets_available'] = $totalAvailable;
        $variables['total_tickets_sold'] = $totalSold;
        $variables['total_sales_value'] = number_format($totalSalesValue, 2);
        $variables['total_sales_currency'] = $currency;
    }

    /**
     * UTF-8 characters, cedilla letters and DejaVu Sans for DomPDF; tighter spacing so it fits one page.
     */
    public function ensureUtf8Html(string $htmlContent): string
    {
        $htmlContent = html_entity_decode($htmlContent, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // DomPDF fonts lack the comma-below letters
        $htmlContent = str_replace(['ș', 'Ș', 'ț', 'Ț'], ['ş', 'Ş', 'ţ', 'Ţ'], $htmlContent);

        // CSS DomPDF does not support
        $htmlContent = preg_replace('/writing-mode\s*:\s*[^;"]+;?/', '', $htmlContent);
        $htmlContent = preg_replace('/transform\s*:\s*[^;"]+;?/', '', $htmlContent);
        $htmlContent = preg_replace('/font-weight\s*:\s*600\b/', 'font-weight:bold', $htmlContent);

        // Compress spacing to fit on a single page
        $htmlContent = preg_replace('/margin-top\s*:\s*1[4-9]px/', 'margin-top:6px', $htmlContent);
        $htmlContent = preg_replace('/margin-top\s*:\s*[2-9]\dpx/', 'margin-top:6px', $htmlContent);
        $htmlContent = preg_replace('/margin-bottom\s*:\s*1[4-9]px/', 'margin-bottom:4px', $htmlContent);
        $htmlContent = preg_replace('/margin-bottom\s*:\s*[2-9]\dpx/', 'margin-bottom:4px', $htmlContent);
        $htmlContent = preg_replace('/padding\s*:\s*16px/', 'padding:8px', $htmlContent);
        $htmlContent = preg_replace('/padding\s*:\s*12px\s+20px/', 'padding:6px 12px', $htmlContent);
        $htmlContent = preg_replace('/font-size\s*:\s*15pt/', 'font-size:13pt', $htmlContent);
        $htmlContent = preg_replace('/font-size\s*:\s*11\.5pt/', 'font-size:10pt', $htmlContent);
        $htmlContent = preg_replace('/font-size\s*:\s*11pt/', 'font-size:9.5pt', $htmlContent);
        $htmlContent = preg_replace('/font-size\s*:\s*10pt/', 'font-size:9pt', $htmlContent);

        if (stripos($htmlContent, '<html') === false) {
            return '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <style>
        *, th, td, thead th, thead td { font-family: DejaVu Sans, sans-serif !important; }
    </style>
</head>
<body>' . $htmlContent . '</body>
</html>';
        }

        if (stripos($htmlContent, 'charset') === false) {
            $htmlContent = preg_replace(
                '/<head>/i',
                '<head><meta charset="UTF-8"><meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>',
                $htmlContent
            );
        }
        if (stripos($htmlContent, 'font-family') === false) {
            $htmlContent = preg_replace(
                '/<\/head>/i',
                '<style>*, th, td, thead th, thead td { font-family: DejaVu Sans, sans-serif !important; }</style></head>',
                $htmlContent
            );
        }

        return $htmlContent;
    }
}
