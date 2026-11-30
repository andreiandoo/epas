<?php

namespace App\Filament\Marketplace\Resources\OrganizerLeadResource\Pages;

use App\Filament\Marketplace\Resources\OrganizerLeadResource;
use App\Models\Marketplace\OrganizerLead;
use App\Models\Marketplace\OrganizerLeadEvent;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;

/**
 * Lead detail page. Shows the standard Filament view-record layout
 * for the form fields PLUS a custom infolist-style activity timeline
 * via getFooter().
 *
 * Quick actions on the header: change status (one click per major
 * transition), add note, log call, log email, schedule demo. Each
 * action writes the matching timeline event so the audit log stays
 * complete regardless of which path the operator takes.
 */
class ViewOrganizerLead extends ViewRecord
{
    // Fara TranslatesPageLabels: ambele trait-uri definesc getTitle().
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = OrganizerLeadResource::class;

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record->location_name ?: $this->record->contact_name);
    }

    protected function recordChromePills(): array
    {
        $r = $this->record;
        $tone = match ($r->status) {
            OrganizerLead::STATUS_NEW => 'warn',
            OrganizerLead::STATUS_CONTACTED,
            OrganizerLead::STATUS_IN_NEGOTIATION,
            OrganizerLead::STATUS_DEMO_SCHEDULED => 'info',
            OrganizerLead::STATUS_ACCEPTED => 'ok',
            OrganizerLead::STATUS_REJECTED => 'bad',
            default => 'mute',
        };

        return [[OrganizerLead::STATUSES[$r->status] ?? (string) $r->status, $tone]];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            $r->city,
            $r->contact_name,
            $r->email,
            $r->phone,
            $r->submitted_at ? $r->submitted_at->format('d.m.Y H:i') : null,
        ];
    }

    protected function getHeaderActions(): array
    {
        /** @var OrganizerLead $lead */
        $lead = $this->record;

        $statuses = collect(OrganizerLead::STATUSES)
            ->reject(fn ($_, $key) => $key === $lead->status)
            ->all();

        $campaignLink = OrganizerLeadResource::buildCampaignLink(
            $lead->category_slug,
            $lead->location_name ?: $lead->city
        );

        return [
            EditAction::make(),

            Action::make('copy_campaign_link')
                ->label(__('Link campanie'))
                ->icon('heroicon-o-link')
                ->color('warning')
                ->visible((bool) $campaignLink)
                ->modalHeading(__('Link personalizat pentru acest lead'))
                ->modalDescription(__('Trimite linkul prin email/SMS. Pagina /parteneri se personalizează automat în funcție de parametrii tip + loc.'))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel(__('Închide'))
                ->form([
                    Forms\Components\TextInput::make('url')
                        ->label(__('URL campanie'))
                        ->default($campaignLink)
                        ->readOnly()
                        ->suffixAction(
                            // copied in the browser, no round trip (Filament 4: form field actions are Filament\Actions\Action)
                            Action::make('copy')
                                ->icon('heroicon-o-clipboard')
                                ->label(__('Copiază'))
                                ->alpineClickHandler('navigator.clipboard.writeText(' . \Illuminate\Support\Js::from($campaignLink) . '); $tooltip(\'Copiat!\', { timeout: 1500 })')
                        ),
                ]),

            Action::make('change_status')
                ->label(__('Schimbă status'))
                ->icon('heroicon-o-arrow-path')
                ->color('primary')
                ->form([
                    Forms\Components\Select::make('status')
                        ->label(__('Status nou'))
                        ->options($statuses)
                        ->required(),
                    Forms\Components\Textarea::make('summary')
                        ->label(__('Notă (opțional)'))
                        ->rows(2),
                ])
                ->action(function (array $data) use ($lead) {
                    $lead->transitionTo($data['status'], $data['summary'] ?? null, auth()->id());
                    Notification::make()->success()->title(__('Status actualizat'))->send();
                    $this->refreshFormData(['status', 'contacted_at', 'accepted_at', 'rejected_at', 'ghosted_at']);
                }),

            Action::make('add_note')
                ->label(__('Adaugă notă'))
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->form([
                    Forms\Components\Textarea::make('note')->label(__('Notă'))->required()->rows(3),
                ])
                ->action(function (array $data) use ($lead) {
                    OrganizerLeadEvent::create([
                        'lead_id'               => $lead->id,
                        'marketplace_client_id' => $lead->marketplace_client_id,
                        'event_type'            => OrganizerLeadEvent::TYPE_NOTE,
                        'summary'               => $data['note'],
                        'performed_by_user_id'  => auth()->id(),
                    ]);
                    Notification::make()->success()->title(__('Notă adăugată'))->send();
                }),

            Action::make('log_email')
                ->label(__('Log email trimis'))
                ->icon('heroicon-o-envelope')
                ->color('gray')
                ->form([
                    Forms\Components\TextInput::make('subject')->label(__('Subiect'))->required()->maxLength(200),
                    Forms\Components\Textarea::make('body')->label(__('Rezumat conținut'))->rows(3),
                ])
                ->action(function (array $data) use ($lead) {
                    OrganizerLeadEvent::create([
                        'lead_id'               => $lead->id,
                        'marketplace_client_id' => $lead->marketplace_client_id,
                        'event_type'            => OrganizerLeadEvent::TYPE_EMAIL_SENT,
                        'summary'               => $data['subject'],
                        'payload'               => ['body' => $data['body'] ?? null],
                        'performed_by_user_id'  => auth()->id(),
                    ]);
                    Notification::make()->success()->title(__('Email loggat'))->send();
                }),

            Action::make('log_call')
                ->label(__('Log apel'))
                ->icon('heroicon-o-phone')
                ->color('gray')
                ->form([
                    Forms\Components\Textarea::make('note')->label(__('Rezumat apel'))->required()->rows(3),
                ])
                ->action(function (array $data) use ($lead) {
                    OrganizerLeadEvent::create([
                        'lead_id'               => $lead->id,
                        'marketplace_client_id' => $lead->marketplace_client_id,
                        'event_type'            => OrganizerLeadEvent::TYPE_CALL,
                        'summary'               => $data['note'],
                        'performed_by_user_id'  => auth()->id(),
                    ]);
                    Notification::make()->success()->title(__('Apel loggat'))->send();
                }),

            Action::make('schedule_demo')
                ->label(__('Programează demo'))
                ->icon('heroicon-o-calendar-days')
                ->color('primary')
                ->form([
                    Forms\Components\DateTimePicker::make('demo_at')->label(__('Data + ora demo'))->required(),
                    Forms\Components\Textarea::make('note')->label(__('Notă (opțional)'))->rows(2),
                ])
                ->action(function (array $data) use ($lead) {
                    $lead->update([
                        'status'         => OrganizerLead::STATUS_DEMO_SCHEDULED,
                        'next_action_at' => $data['demo_at'],
                    ]);
                    OrganizerLeadEvent::create([
                        'lead_id'               => $lead->id,
                        'marketplace_client_id' => $lead->marketplace_client_id,
                        'event_type'            => OrganizerLeadEvent::TYPE_DEMO_SCHEDULED,
                        'summary'               => 'Demo programat ' . \Carbon\Carbon::parse($data['demo_at'])->format('d M Y H:i'),
                        'payload'               => ['demo_at' => $data['demo_at'], 'note' => $data['note'] ?? null],
                        'performed_by_user_id'  => auth()->id(),
                    ]);
                    Notification::make()->success()->title(__('Demo programat'))->send();
                    $this->refreshFormData(['status', 'next_action_at']);
                }),
        ];
    }

    /**
     * Render a vertical timeline below the form. Each event row has the
     * type label, timestamp, who performed it, and the summary/payload
     * detail. Kept inline for now — if it grows we can split into a
     * Livewire component.
     */
    public function getFooter(): ?View
    {
        /** @var OrganizerLead $lead */
        $lead = $this->record;
        $events = $lead->events()->limit(200)->get();

        return view('filament.marketplace.resources.organizer-leads.timeline', [
            'lead'   => $lead,
            'events' => $events,
        ]);
    }
}
