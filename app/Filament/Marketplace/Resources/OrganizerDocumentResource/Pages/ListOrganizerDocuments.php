<?php

namespace App\Filament\Marketplace\Resources\OrganizerDocumentResource\Pages;

use App\Filament\Marketplace\Resources\OrganizerDocumentResource;
use App\Models\Event;
use App\Models\MarketplaceOrganizer;
use App\Models\MarketplaceTaxTemplate;
use App\Models\OrganizerDocument;
use App\Services\OrganizerDocuments\TaxDocumentRenderer;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Filament\Schemas\Components\Utilities\Get as SGet;
use Filament\Schemas\Components\Utilities\Set as SSet;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

class ListOrganizerDocuments extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = OrganizerDocumentResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|\Illuminate\Contracts\Support\Htmlable
    {
        return $this->listHeading(__('Documente organizatori'));
    }

    /** Vederi rapide pe tip de document; aceleasi tipuri ca filtrul din tabel. */
    public function getTabs(): array
    {
        $group = fn (array $types) => [
            fn (Builder $query) => $query->whereIn('document_type', $types),
            fn () => number_format(static::getResource()::getEloquentQuery()->whereIn('document_type', $types)->count(), 0, ',', '.'),
        ];
        $tab = function (string $label, array $types) use ($group) {
            [$modify, $badge] = $group($types);

            return Tab::make($label)->modifyQueryUsing($modify)->badge($badge);
        };

        return [
            'all' => Tab::make(__('Toate'))
                ->badge(fn () => number_format(static::getResource()::getEloquentQuery()->count(), 0, ',', '.')),
            'decont' => $tab('Deconturi', ['decont', 'decont_ontop', 'decont_inclus']),
            'avizare' => $tab('Cereri avizare', ['cerere_avizare', 'cerere_avizare_inregistrat']),
            'impozit' => $tab('Impozit spectacole', ['declaratie_impozite', 'declaratie_impozite_inregistrat']),
            'contract' => $tab('Contracte', ['organizer_contract']),
            'pv' => $tab('PV distrugere', ['pv_distrugere', 'pv_distrugere_inregistrat']),
        ];
    }

    protected function getHeaderActions(): array
    {
        $marketplace = OrganizerDocumentResource::getMarketplaceClient();

        return [
            Actions\Action::make('create_document')
                ->label(__('Adaugă document'))
                ->icon('heroicon-o-plus')
                ->color('primary')
                ->form([
                    Forms\Components\Select::make('tax_template_id')
                        ->label(__('Tip document (template)'))
                        ->options(function () use ($marketplace) {
                            return MarketplaceTaxTemplate::where('marketplace_client_id', $marketplace?->id)
                                ->where('is_active', true)
                                ->pluck('name', 'id');
                        })
                        ->required()
                        ->live()
                        ->afterStateUpdated(function ($state, SSet $set) {
                            $set('organizer_id', null);
                            $set('event_ids', []);
                        }),

                    Forms\Components\Select::make('organizer_id')
                        ->label(__('Organizator'))
                        ->options(function () use ($marketplace) {
                            return MarketplaceOrganizer::where('marketplace_client_id', $marketplace?->id)
                                ->orderBy('company_name')
                                ->get()
                                ->mapWithKeys(fn ($org) => [
                                    $org->id => ($org->company_name ?: $org->name) . ' (' . ($org->company_tax_id ?: 'N/A') . ')',
                                ]);
                        })
                        ->searchable()
                        ->required()
                        ->live()
                        ->afterStateUpdated(function ($state, SSet $set) {
                            $set('event_ids', []);
                        }),

                    Forms\Components\Select::make('event_ids')
                        ->label(__('Evenimente'))
                        ->multiple()
                        ->options(function (SGet $get) {
                            $organizerId = $get('organizer_id');
                            if (!$organizerId) {
                                return [];
                            }

                            return Event::where('marketplace_organizer_id', $organizerId)
                                ->where('is_published', true)
                                ->where(function ($q) {
                                    $q->where('is_cancelled', false)->orWhereNull('is_cancelled');
                                })
                                ->orderBy('event_date', 'desc')
                                ->get()
                                ->mapWithKeys(function ($event) {
                                    $title = is_array($event->title)
                                        ? ($event->title['ro'] ?? $event->title['en'] ?? reset($event->title) ?: 'N/A')
                                        : ($event->title ?? 'N/A');
                                    $date = $event->event_date ? $event->event_date->format('d.m.Y') : '';
                                    return [$event->id => $title . ($date ? " ({$date})" : '')];
                                });
                        })
                        ->searchable()
                        ->required()
                        ->visible(fn (SGet $get) => $get('organizer_id'))
                        ->helperText(__('Selectează unul sau mai multe evenimente')),
                ])
                ->modalHeading(__('Generare document nou'))
                ->modalSubmitActionLabel(__('Generează'))
                ->modalWidth('lg')
                ->action(function (array $data) use ($marketplace) {
                    $template = MarketplaceTaxTemplate::find($data['tax_template_id']);
                    if (!$template) {
                        Notification::make()->title(__('Eroare'))->body(__('Template-ul nu a fost găsit.'))->danger()->send();
                        return;
                    }

                    $organizer = MarketplaceOrganizer::find($data['organizer_id']);
                    if (!$organizer) {
                        Notification::make()->title(__('Eroare'))->body(__('Organizatorul nu a fost găsit.'))->danger()->send();
                        return;
                    }

                    $events = Event::with(['ticketTypes', 'venue'])
                        ->whereIn('id', $data['event_ids'])
                        ->get();

                    if ($events->isEmpty()) {
                        Notification::make()->title(__('Eroare'))->body(__('Nu s-au găsit evenimentele selectate.'))->danger()->send();
                        return;
                    }

                    // Validate: all events belong to same organizer
                    $differentOrganizers = $events->pluck('marketplace_organizer_id')->unique();
                    if ($differentOrganizers->count() > 1 || $differentOrganizers->first() != $data['organizer_id']) {
                        Notification::make()->title(__('Eroare'))->body(__('Toate evenimentele trebuie să aparțină aceluiași organizator.'))->danger()->send();
                        return;
                    }

                    // Validate: all events have same venue/location (if multiple events)
                    if ($events->count() > 1) {
                        $venueNames = $events->map(function ($e) {
                            if ($e->venue) {
                                $name = $e->venue->name;
                                return is_array($name) ? ($name['ro'] ?? $name['en'] ?? reset($name)) : $name;
                            }
                            return $e->suggested_venue_name ?? $e->venue_name ?? '';
                        })->unique();

                        if ($venueNames->count() > 1) {
                            Notification::make()
                                ->title(__('Eroare'))
                                ->body('Toate evenimentele trebuie să aibă aceeași locație. Locații găsite: ' . $venueNames->implode(', '))
                                ->danger()
                                ->send();
                            return;
                        }
                    }

                    // Check if template requires proxy and organizer has one assigned
                    if ($template->by_proxy && !$organizer->proxy_admin_id) {
                        $editUrl = \App\Filament\Marketplace\Resources\OrganizerResource::getUrl('edit', ['record' => $organizer->id]) . '?tab=date-legale';
                        Notification::make()
                            ->title(__('Împuternicit nesetat'))
                            ->body(new HtmlString(
                                'Acest template se generează prin împuternicit, dar organizatorul <strong>' . e($organizer->name ?? $organizer->company_name) . '</strong> nu are unul setat. '
                                . '<a href="' . $editUrl . '" target="_blank" style="text-decoration:underline;font-weight:bold;">Setează împuternicit →</a>'
                            ))
                            ->danger()
                            ->persistent()
                            ->send();
                        return;
                    }

                    // Same builder as "Regenerează" on the document page
                    $renderer = app(TaxDocumentRenderer::class);
                    $firstEvent = $events->first();
                    $variables = $renderer->variables($template, $marketplace, $organizer, $events, $template->type === 'organizer_contract');
                    $finalHtml = $renderer->html($template, $variables);
                    $pdfContent = $renderer->pdf($template, $finalHtml);

                    $eventName = mb_substr(preg_replace('/[^\w\s\-]/u', '', $renderer->eventTitle($firstEvent) ?: 'event'), 0, 50);
                    $fileName = $renderer->fileName($template->type, $organizer->id, $firstEvent->id);
                    $filePath = sprintf('organizer-documents/%d/%s', $organizer->id, $fileName);

                    // Save PDF
                    Storage::disk('public')->put($filePath, $pdfContent);

                    // Create document record
                    $document = OrganizerDocument::create([
                        'marketplace_client_id' => $marketplace->id,
                        'marketplace_organizer_id' => $organizer->id,
                        'event_id' => $firstEvent->id,
                        'tax_template_id' => $template->id,
                        'title' => $template->name . ' - ' . $eventName,
                        'document_type' => $template->type,
                        'file_path' => $filePath,
                        'file_name' => $fileName,
                        'file_size' => strlen($pdfContent),
                        'html_content' => $finalHtml,
                        'document_data' => $renderer->documentData($template, $organizer, $events, $variables),
                        'issued_at' => now(),
                    ]);

                    Notification::make()
                        ->title(__('Document generat'))
                        ->body("Documentul \"{$template->name}\" a fost generat cu succes.")
                        ->success()
                        ->send();

                    $this->redirect(OrganizerDocumentResource::getUrl('view', ['record' => $document]));
                }),
        ];
    }
}
