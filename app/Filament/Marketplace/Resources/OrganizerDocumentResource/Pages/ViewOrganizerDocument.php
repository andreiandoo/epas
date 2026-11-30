<?php

namespace App\Filament\Marketplace\Resources\OrganizerDocumentResource\Pages;

use App\Filament\Marketplace\Resources\OrganizerDocumentResource;
use App\Models\MarketplaceTaxTemplate;
use App\Models\OrganizerDocument;
use App\Models\MarketplaceTaxRegistry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Actions;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Storage;
use Barryvdh\DomPDF\Facade\Pdf;

class ViewOrganizerDocument extends ViewRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = OrganizerDocumentResource::class;

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record->title ?: __('Document'));
    }

    protected function recordChromePills(): array
    {
        $type = (string) $this->record->document_type;
        $tone = match ($type) {
            'cerere_avizare', 'cerere_avizare_inregistrat', 'organizer_contract' => 'info',
            'declaratie_impozite', 'declaratie_impozite_inregistrat' => 'ok',
            'decont', 'decont_ontop', 'decont_inclus' => 'warn',
            'pv_distrugere', 'pv_distrugere_inregistrat' => 'bad',
            default => 'mute',
        };

        return [[(string) (OrganizerDocument::TYPES[$type] ?? $type), $tone]];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            $r->organizer?->company_name ?: $r->organizer?->name,
            $r->issued_at ? $r->issued_at->format('d.m.Y') : null,
            $r->file_path ? $r->formatted_file_size : null,
        ];
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'ep-doc'];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('download')
                ->label(__('Download PDF'))
                ->icon('heroicon-o-arrow-down-tray')
                ->url(fn () => $this->record->download_url)
                ->openUrlInNewTab()
                ->visible(fn () => $this->record->file_path),

            Actions\Action::make('regenerate')
                ->label(__('Regenerate'))
                ->icon('heroicon-o-arrow-path')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading(__('Regenerate Document'))
                ->modalDescription(__('This will regenerate the document with current data and replace the existing file. Are you sure?'))
                ->modalSubmitActionLabel(__('Yes, Regenerate'))
                ->action(function () {
                    $document = $this->record;
                    $organizer = $document->organizer;
                    $marketplace = $document->marketplaceClient;
                    $event = $document->event;

                    if (!$event || !$marketplace) {
                        Notification::make()
                            ->title(__('Error'))
                            ->body(__('Event not found'))
                            ->danger()
                            ->send();
                        return;
                    }

                    // Load event relationships
                    $event->load(['ticketTypes', 'venue']);

                    // Get template
                    $template = MarketplaceTaxTemplate::where('marketplace_client_id', $marketplace->id)
                        ->where('type', $document->document_type)
                        ->where('is_active', true)
                        ->first();

                    if (!$template) {
                        Notification::make()
                            ->title(__('Error'))
                            ->body(__('No active template found for this document type'))
                            ->danger()
                            ->send();
                        return;
                    }

                    // Get tax registry
                    // Prefer event-specific tax registry
                    $taxRegistry = null;
                    if ($event && $event->marketplace_tax_registry_id) {
                        $taxRegistry = MarketplaceTaxRegistry::find($event->marketplace_tax_registry_id);
                    }
                    if (!$taxRegistry) {
                        $taxRegistry = MarketplaceTaxRegistry::where('marketplace_client_id', $marketplace->id)
                            ->where('is_active', true)
                            ->first();
                    }

                    // Get template variables
                    $variables = MarketplaceTaxTemplate::getVariablesForContext(
                        $taxRegistry,
                        $marketplace,
                        $organizer,
                        $event,
                        null,
                        false,
                        null,
                        null,
                        $template,
                    );

                    // Process template
                    $htmlContent = $template->processTemplate($variables);

                    // Decode HTML entities to UTF-8 characters for DomPDF
                    $htmlContent = html_entity_decode($htmlContent, ENT_QUOTES | ENT_HTML5, 'UTF-8');

                    // Replace comma-below variants with cedilla variants for DomPDF
                    $htmlContent = str_replace(
                        ['ș', 'Ș', 'ț', 'Ț'],
                        ['ş', 'Ş', 'ţ', 'Ţ'],
                        $htmlContent
                    );

                    // Strip CSS properties not supported by DomPDF
                    $htmlContent = preg_replace('/writing-mode\s*:\s*[^;"]+;?/', '', $htmlContent);
                    $htmlContent = preg_replace('/transform\s*:\s*[^;"]+;?/', '', $htmlContent);
                    $htmlContent = preg_replace('/font-weight\s*:\s*600\b/', 'font-weight:bold', $htmlContent);

                    // Compress spacing to fit on single page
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

                    // Ensure proper UTF-8 encoding
                    if (stripos($htmlContent, '<html') === false) {
                        $htmlContent = '<!DOCTYPE html>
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
                    } else {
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
                    }

                    // Generate PDF
                    $pdf = Pdf::loadHTML($htmlContent);
                    if ($template->page_orientation === 'landscape') {
                        $pdf->setPaper('A4', 'landscape');
                    } else {
                        $pdf->setPaper('A4', 'portrait');
                    }
                    $pdfContent = $pdf->output();

                    // Delete old file if exists
                    if ($document->file_path && Storage::disk('public')->exists($document->file_path)) {
                        Storage::disk('public')->delete($document->file_path);
                    }

                    // Generate new filename. Deconturile păstrează numele după
                    // seria AmBilet; restul documentelor rămân ca înainte.
                    $decontPayout = ($document->document_type === 'decont' && $document->marketplace_payout_id)
                        ? \App\Models\MarketplacePayout::find($document->marketplace_payout_id)
                        : null;
                    if ($decontPayout) {
                        $fileName = $decontPayout->decontPdfFileName();
                        $filePath = \App\Models\MarketplacePayout::uniqueDocumentPath($organizer->id, $fileName);
                    } else {
                        $fileName = sprintf(
                            '%s_%s_%s_%s.pdf',
                            $document->document_type,
                            $organizer->id,
                            $event->id,
                            now()->format('YmdHis')
                        );
                        $filePath = sprintf(
                            'organizer-documents/%d/%s',
                            $organizer->id,
                            $fileName
                        );
                    }

                    // Save to storage
                    Storage::disk('public')->put($filePath, $pdfContent);

                    // Update document record
                    $document->update([
                        'file_path' => $filePath,
                        'file_name' => $fileName,
                        'file_size' => strlen($pdfContent),
                        'html_content' => $htmlContent,
                        'tax_template_id' => $template->id,
                        'title' => $template->name,
                        'document_data' => [
                            'event_name' => $event->name,
                            'event_date' => $event->starts_at?->format('Y-m-d H:i'),
                            'organizer_name' => $organizer->company_name ?? $organizer->name,
                            'template_name' => $template->name,
                            'variables' => $variables,
                        ],
                        'issued_at' => now(),
                    ]);

                    Notification::make()
                        ->title(__('Success'))
                        ->body(__('Document has been regenerated successfully'))
                        ->success()
                        ->send();

                    // Redirect to refresh the page
                    $this->redirect($this->getResource()::getUrl('view', ['record' => $document]));
                }),
        ];
    }
}
