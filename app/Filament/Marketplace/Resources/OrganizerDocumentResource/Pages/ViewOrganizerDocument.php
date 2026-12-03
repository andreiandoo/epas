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
use App\Services\OrganizerDocuments\TaxDocumentRenderer;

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

            // Deconturile se refac din pagina decontului, cu datele plății
            Actions\Action::make('open_payout')
                ->label(__('Deschide decontul'))
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->url(fn () => \App\Filament\Marketplace\Resources\PayoutResource::getUrl('view', ['record' => $this->record->marketplace_payout_id]))
                ->visible(fn () => in_array($this->record->document_type, TaxDocumentRenderer::DECONT_TYPES, true) && $this->record->marketplace_payout_id),

            Actions\Action::make('regenerate')
                ->label(__('Regenerate'))
                ->icon('heroicon-o-arrow-path')
                ->color('warning')
                ->visible(fn () => ! in_array($this->record->document_type, TaxDocumentRenderer::DECONT_TYPES, true))
                ->requiresConfirmation()
                ->modalHeading(__('Regenerate Document'))
                ->modalDescription(__('This will regenerate the document with current data and replace the existing file. Are you sure?'))
                ->modalSubmitActionLabel(__('Yes, Regenerate'))
                ->action(function () {
                    $document = $this->record;
                    $organizer = $document->organizer;
                    $marketplace = $document->marketplaceClient;

                    // Every event the document was made for, not just the first one
                    $eventIds = array_values(array_filter((array) ($document->document_data['event_ids'] ?? [])));
                    if (! $eventIds && $document->event_id) {
                        $eventIds = [$document->event_id];
                    }
                    $events = $eventIds
                        ? \App\Models\Event::with(['ticketTypes', 'venue'])->whereIn('id', $eventIds)->get()
                            ->sortBy(fn ($e) => array_search($e->id, $eventIds))->values()
                        : collect();

                    if ($events->isEmpty() || ! $marketplace || ! $organizer) {
                        Notification::make()
                            ->title(__('Error'))
                            ->body(__('Event not found'))
                            ->danger()
                            ->send();
                        return;
                    }

                    // The document's own template when it still exists, otherwise the active one of the same type
                    $template = $document->tax_template_id
                        ? MarketplaceTaxTemplate::where('marketplace_client_id', $marketplace->id)->find($document->tax_template_id)
                        : null;
                    $template ??= MarketplaceTaxTemplate::where('marketplace_client_id', $marketplace->id)
                        ->where('type', $document->document_type)
                        ->where('is_active', true)
                        ->first();

                    if (! $template) {
                        Notification::make()
                            ->title(__('Error'))
                            ->body(__('No active template found for this document type'))
                            ->danger()
                            ->send();
                        return;
                    }

                    // Same builder as "Generează"; the contract number is not incremented again
                    $renderer = app(TaxDocumentRenderer::class);
                    $variables = $renderer->variables($template, $marketplace, $organizer, $events, false);
                    $htmlContent = $renderer->html($template, $variables);
                    $pdfContent = $renderer->pdf($template, $htmlContent);

                    if ($document->file_path && Storage::disk('public')->exists($document->file_path)) {
                        Storage::disk('public')->delete($document->file_path);
                    }

                    $fileName = $renderer->fileName($document->document_type, $organizer->id, $events->first()->id);
                    $filePath = sprintf('organizer-documents/%d/%s', $organizer->id, $fileName);
                    Storage::disk('public')->put($filePath, $pdfContent);

                    $document->update([
                        'file_path' => $filePath,
                        'file_name' => $fileName,
                        'file_size' => strlen($pdfContent),
                        'html_content' => $htmlContent,
                        'tax_template_id' => $template->id,
                        'document_data' => $renderer->documentData($template, $organizer, $events, $variables),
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
