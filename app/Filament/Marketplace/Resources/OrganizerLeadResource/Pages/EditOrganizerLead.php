<?php

namespace App\Filament\Marketplace\Resources\OrganizerLeadResource\Pages;

use App\Filament\Marketplace\Resources\OrganizerLeadResource;
use App\Models\Marketplace\OrganizerLead;
use App\Models\Marketplace\OrganizerLeadEvent;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditOrganizerLead extends EditRecord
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
        return [DeleteAction::make()];
    }

    /**
     * If the status changed on save, log it. The form-driven path is the
     * one-click table action's slow cousin — both end up in the same
     * audit trail so dashboards can read both consistently.
     */
    protected function afterSave(): void
    {
        /** @var OrganizerLead $lead */
        $lead = $this->record;

        $originalStatus = $this->record->getOriginal('status');
        if ($originalStatus && $originalStatus !== $lead->status) {
            OrganizerLeadEvent::create([
                'lead_id'               => $lead->id,
                'marketplace_client_id' => $lead->marketplace_client_id,
                'event_type'            => OrganizerLeadEvent::TYPE_STATUS_CHANGED,
                'summary'               => "Status: {$originalStatus} → {$lead->status}",
                'payload'               => ['from' => $originalStatus, 'to' => $lead->status],
                'performed_by_user_id'  => auth()->id(),
            ]);
        }
    }
}
