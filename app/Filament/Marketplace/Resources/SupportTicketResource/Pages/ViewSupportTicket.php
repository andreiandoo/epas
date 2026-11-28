<?php

namespace App\Filament\Marketplace\Resources\SupportTicketResource\Pages;

use App\Filament\Marketplace\Resources\SupportTicketResource;
use App\Models\Event;
use App\Models\MarketplaceAdmin;
use App\Models\SupportDepartment;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ViewSupportTicket extends Page
{
    // Not together with TranslatesPageLabels (both define getTitle()). The page is a
    // custom Page, so the heading, meta line and breadcrumbs are overridden below.
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    use InteractsWithRecord;

    protected static string $resource = SupportTicketResource::class;
    protected string $view = 'filament.marketplace.support-tickets.view-ticket';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        $admin = Auth::guard('marketplace_admin')->user();
        if (!$admin || $this->record->marketplace_client_id !== $admin->marketplace_client_id) {
            abort(403, 'Tichet inaccesibil.');
        }
    }

    public function getTitle(): string
    {
        return $this->record->ticket_number ?: ('#' . $this->record->id);
    }

    protected function recordChromeTitle(): string
    {
        return (string) $this->record->subject;
    }

    /** Status (staff perspective) and priority as pills next to the subject. */
    protected function recordChromePills(): array
    {
        return [$this->statusPill(), $this->priorityPill()];
    }

    /** @return array{0: string, 1: string} [label, tone] */
    public function statusPill(): array
    {
        // Same labels as the list column and filter.
        return SupportTicketResource::statusPill((string) $this->record->status);
    }

    /** @return array{0: string, 1: string} [label, tone] */
    public function priorityPill(): array
    {
        return match ($this->record->priority) {
            'low' => [__('Scăzută'), 'info'],
            'high' => [__('Ridicată'), 'warn'],
            'urgent' => [__('Urgentă'), 'bad'],
            default => [__('Normală'), 'mute'],
        };
    }

    /** number | department · problem type | opened | first response */
    protected function recordChromeMeta(): array
    {
        $t = $this->record;
        $dept = $t->department?->getTranslation('name', 'ro') ?? '—';
        if ($t->problemType) {
            $dept .= ' · ' . $t->problemType->getTranslation('name', 'ro');
        }

        return [
            $this->recordChromeCode($t->ticket_number ?: ('#' . $t->id)),
            $dept,
            __('deschis') . ' ' . \App\Support\MarketplaceTz::fmt($t->opened_at, 'd.m.Y H:i', fallback: '—'),
            __('primul răspuns') . ': ' . ($t->first_response_at
                ? $t->first_response_at->diffForHumans($t->opened_at, ['parts' => 2, 'short' => true])
                : '—'),
        ];
    }

    public function getBreadcrumbs(): array
    {
        return [
            SupportTicketResource::getUrl('index') => __('Tichete suport'),
            $this->record->ticket_number ?: ('#' . $this->record->id),
        ];
    }

    /**
     * Load thread messages (including internal notes — staff sees everything).
     *
     * NOTE: deliberately NOT named getMessages() — Livewire's
     * HandlesValidation trait inspects $this->getMessages() (or the
     * $messages property) to pull custom validation messages, and a
     * collision here causes Validator::make to receive an Eloquent
     * Collection where it expects an array, blowing up on every action
     * submit (Reply, Assign, etc.).
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, SupportTicketMessage>
     */
    public function getThreadMessages()
    {
        return $this->record->messages()
            ->with('author')
            ->orderBy('created_at')
            ->get();
    }

    /**
     * Polymorphic opener (organizer/customer) detail block for the sidebar.
     */
    public function getOpener(): array
    {
        $opener = $this->record->opener;
        if (!$opener) {
            return [
                'type' => $this->record->opener_type,
                'id' => $this->record->opener_id,
                'name' => null,
                'email' => null,
                'phone' => null,
                'company' => null,
                'company_url' => null,
                'past_tickets_count' => 0,
            ];
        }
        $companyUrl = null;
        if ($this->record->opener_type === 'organizer') {
            // Best-effort link into the OrganizerResource if it exists.
            if (class_exists(\App\Filament\Marketplace\Resources\OrganizerResource::class)) {
                try {
                    $companyUrl = \App\Filament\Marketplace\Resources\OrganizerResource::getUrl('view', ['record' => $opener->id]);
                } catch (\Throwable) {
                    $companyUrl = null;
                }
            }
        }

        $past = SupportTicket::query()
            ->where('opener_type', $this->record->opener_type)
            ->where('opener_id', $this->record->opener_id)
            ->where('id', '!=', $this->record->id)
            ->count();

        return [
            'type' => $this->record->opener_type,
            'id' => $this->record->opener_id,
            'name' => $opener->name ?? $opener->public_name ?? null,
            'email' => $opener->email ?? null,
            'phone' => $opener->phone ?? null,
            'company' => $opener->legal_name ?? $opener->company_name ?? null,
            'company_url' => $companyUrl,
            'past_tickets_count' => $past,
        ];
    }

    /**
     * Active events (published and not yet ended) of this organizer,
     * with a link to their event-edit page when EventResource exists.
     */
    public function getActiveEvents(): array
    {
        if ($this->record->opener_type !== 'organizer') {
            return [];
        }

        $events = Event::query()
            ->where('marketplace_client_id', $this->record->marketplace_client_id)
            ->where('marketplace_organizer_id', $this->record->opener_id)
            ->where('is_published', true)
            ->where(function ($q) {
                $q->whereNull('event_date')
                  ->orWhere('event_date', '>=', now()->startOfDay())
                  ->orWhereNull('range_end_date')
                  ->orWhere('range_end_date', '>=', now()->startOfDay());
            })
            ->orderBy('event_date')
            ->limit(20)
            ->get();

        return $events->map(function (Event $e) {
            $url = null;
            if (class_exists(\App\Filament\Marketplace\Resources\EventResource::class)) {
                try {
                    $url = \App\Filament\Marketplace\Resources\EventResource::getUrl('edit', ['record' => $e->id]);
                } catch (\Throwable) {
                    $url = null;
                }
            }
            $title = $e->getTranslation('title', 'ro') ?: ($e->getTranslation('title', 'en') ?: (__('Eveniment') . ' #' . $e->id));
            return [
                'id' => $e->id,
                'title' => $title,
                'starts_at' => $e->event_date ?? $e->range_start_date,
                'tickets_sold' => (int) ($e->total_tickets_sold ?? 0),
                'url' => $url,
            ];
        })->all();
    }

    public function getRequestContext(): array
    {
        return (array) ($this->record->context ?? []);
    }

    // ============================================================
    // Header actions: reply + resolve visible, the rest under "Mai multe"
    // ============================================================

    protected function getHeaderActions(): array
    {
        $isClosed = $this->record->status === SupportTicket::STATUS_CLOSED;
        $isResolved = $this->record->status === SupportTicket::STATUS_RESOLVED;

        $actions = [
            Action::make('reply')
                ->label(__('Răspunde'))
                ->icon('heroicon-o-paper-airplane')
                ->color('primary')
                ->visible(fn () => !$isClosed)
                ->modalHeading(__('Răspunde la tichet'))
                ->modalSubmitActionLabel(__('Trimite'))
                ->form([
                    Forms\Components\Textarea::make('body')
                        ->label(__('Mesaj'))
                        ->required()
                        ->rows(5)
                        ->maxLength(10000),
                    Forms\Components\Toggle::make('is_internal_note')
                        ->label(__('Notă internă (vizibil doar staff)'))
                        ->default(false)
                        ->helperText(__('Organizatorul nu va vedea acest mesaj.')),
                    Forms\Components\FileUpload::make('attachments')
                        ->label(__('Atașamente (jpg/png/pdf, max 3 MB)'))
                        ->multiple()
                        ->maxFiles((int) config('support.attachments.max_per_message', 5))
                        ->maxSize((int) config('support.attachments.max_size_kb', 3072))
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'application/pdf'])
                        ->directory('support-tickets/' . $this->record->id)
                        ->disk(config('support.attachments.storage_disk', 'public'))
                        ->visibility('public')
                        ->preserveFilenames(),
                ])
                ->action(fn (array $data) => $this->postReply($data)),

            (! $isClosed && ! $isResolved)
                ? Action::make('resolve')
                    ->label(__('Marchează rezolvat'))
                    ->icon('heroicon-o-check-circle')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->action(fn () => $this->resolve())
                : null,
        ];

        // Everything else sits under "Mai multe" (same modals and handlers).
        $more = array_filter([
            Action::make('assign')
                ->label($this->record->assigned_to_marketplace_admin_id ? __('Reasignează') : __('Asignează'))
                ->icon('heroicon-o-user-plus')
                ->color('gray')
                ->modalHeading(__('Asignează tichetul'))
                ->form([
                    Forms\Components\Select::make('assigned_to_marketplace_admin_id')
                        ->label(__('Asignat'))
                        ->helperText(__('Lista include doar membrii echipei alocați departamentului curent. Pentru a adăuga alți utilizatori, editează departamentul.'))
                        ->options(function () {
                            $deptAdmins = $this->record->department?->admins()
                                ->orderBy('name')
                                ->get() ?? collect();

                            // Fallback: if the department has no admins
                            // configured yet, allow picking from any admin
                            // on the marketplace so the ticket isn't stuck.
                            if ($deptAdmins->isEmpty()) {
                                $deptAdmins = MarketplaceAdmin::query()
                                    ->where('marketplace_client_id', $this->record->marketplace_client_id)
                                    ->orderBy('name')
                                    ->get();
                            }

                            return $deptAdmins
                                ->mapWithKeys(fn ($u) => [$u->id => $u->name . ' — ' . $u->email])
                                ->all();
                        })
                        ->searchable()
                        ->nullable()
                        ->default($this->record->assigned_to_marketplace_admin_id),
                ])
                ->action(fn (array $data) => $this->assignTo($data)),

            Action::make('priority')
                ->label(__('Prioritate') . ': ' . $this->priorityLabel($this->record->priority))
                ->icon('heroicon-o-flag')
                ->color($this->priorityColor($this->record->priority))
                ->modalHeading(__('Setează prioritate'))
                ->form([
                    Forms\Components\Select::make('priority')
                        ->options([
                            'low' => __('Scăzută'),
                            'normal' => __('Normală'),
                            'high' => __('Ridicată'),
                            'urgent' => __('Urgentă'),
                        ])
                        ->required()
                        ->default($this->record->priority),
                ])
                ->action(fn (array $data) => $this->setPriority($data)),

            Action::make('moveDepartment')
                ->label(__('Mută la alt departament'))
                ->icon('heroicon-o-arrow-right-circle')
                ->color('gray')
                ->modalHeading(__('Mută tichetul'))
                ->form([
                    Forms\Components\Select::make('support_department_id')
                        ->label(__('Departament'))
                        ->options(fn () => SupportDepartment::query()
                            ->where('marketplace_client_id', $this->record->marketplace_client_id)
                            ->orderBy('sort_order')
                            ->get()
                            ->mapWithKeys(fn ($d) => [$d->id => $d->getTranslation('name', 'ro') ?: $d->slug])
                            ->all())
                        ->required()
                        ->default($this->record->support_department_id),
                    Forms\Components\Textarea::make('reason')
                        ->label(__('Motiv (opțional, va apărea ca notă internă)'))
                        ->rows(2),
                ])
                ->action(fn (array $data) => $this->moveDepartment($data)),

            $isResolved
                ? Action::make('close')
                    ->label(__('Închide definitiv'))
                    ->icon('heroicon-o-archive-box-x-mark')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->action(fn () => $this->close())
                : null,

            $isClosed
                ? Action::make('reopen')
                    ->label(__('Redeschide'))
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->action(fn () => $this->reopen())
                : null,
                ]);

        return array_values(array_filter([
            ...$actions,
            $more ? ActionGroup::make($more)
                ->label(__('Mai multe'))
                ->icon('heroicon-m-chevron-down')
                ->iconPosition(\Filament\Support\Enums\IconPosition::After)
                ->color('gray')
                ->button() : null,
        ]));
    }

    // ============================================================
    // Action handlers
    // ============================================================

    protected function postReply(array $data): void
    {
        $admin = Auth::guard('marketplace_admin')->user();
        $isInternal = (bool) ($data['is_internal_note'] ?? false);

        $attachments = $this->normalizeAttachments($data['attachments'] ?? []);

        $msg = SupportTicketMessage::create([
            'marketplace_client_id' => $this->record->marketplace_client_id,
            'support_ticket_id' => $this->record->id,
            'author_type' => 'staff',
            'author_id' => $admin->id,
            'body' => $data['body'],
            'is_internal_note' => $isInternal,
            'attachments' => $attachments ?: null,
        ]);

        $this->record->last_activity_at = now();
        if (!$isInternal) {
            // Public reply — flip to awaiting_organizer + record first response.
            if (!$this->record->first_response_at) {
                $this->record->first_response_at = now();
            }
            if ($this->record->status === SupportTicket::STATUS_OPEN
                || $this->record->status === SupportTicket::STATUS_IN_PROGRESS) {
                $this->record->status = SupportTicket::STATUS_AWAITING_ORGANIZER;
            }
        } elseif ($this->record->status === SupportTicket::STATUS_OPEN) {
            // Internal note doesn't notify the opener but still moves the
            // ticket out of "untriaged".
            $this->record->status = SupportTicket::STATUS_IN_PROGRESS;
        }
        // Auto-claim on first staff message if nobody else owns it yet.
        if (!$this->record->assigned_to_marketplace_admin_id) {
            $this->record->assigned_to_marketplace_admin_id = $admin->id;
        }
        $this->record->save();

        Notification::make()
            ->title($isInternal ? __('Notă internă salvată') : __('Răspuns trimis'))
            ->success()
            ->send();
    }

    protected function moveDepartment(array $data): void
    {
        $oldDeptId = $this->record->support_department_id;
        $newDeptId = (int) $data['support_department_id'];
        if ($oldDeptId === $newDeptId && empty($data['reason'])) {
            return;
        }

        $this->record->support_department_id = $newDeptId;
        $this->record->last_activity_at = now();
        $this->record->save();

        if (!empty($data['reason']) || $oldDeptId !== $newDeptId) {
            $oldName = SupportDepartment::find($oldDeptId)?->getTranslation('name', 'ro') ?? '—';
            $newName = SupportDepartment::find($newDeptId)?->getTranslation('name', 'ro') ?? '—';
            $body = "Departament: {$oldName} → {$newName}";
            if (!empty($data['reason'])) {
                $body .= ' (' . $data['reason'] . ')';
            }
            SupportTicketMessage::create([
                'marketplace_client_id' => $this->record->marketplace_client_id,
                'support_ticket_id' => $this->record->id,
                'author_type' => 'staff',
                'author_id' => Auth::guard('marketplace_admin')->id(),
                'body' => $body,
                'event_type' => SupportTicketMessage::EVENT_DEPARTMENT_CHANGED,
                'is_internal_note' => false,
            ]);
        }

        Notification::make()->title(__('Tichet mutat'))->success()->send();
    }

    protected function assignTo(array $data): void
    {
        $oldAssigneeId = $this->record->assigned_to_marketplace_admin_id;
        $newAssigneeId = $data['assigned_to_marketplace_admin_id'] ? (int) $data['assigned_to_marketplace_admin_id'] : null;

        if ($oldAssigneeId === $newAssigneeId) {
            return;
        }

        $this->record->assigned_to_marketplace_admin_id = $newAssigneeId;
        $this->record->last_activity_at = now();
        $this->record->save();

        $newAssigneeName = $newAssigneeId
            ? (MarketplaceAdmin::find($newAssigneeId)?->name ?? '—')
            : null;
        $body = $newAssigneeName ? "Asignat la: {$newAssigneeName}" : 'Asignare scoasă';
        SupportTicketMessage::create([
            'marketplace_client_id' => $this->record->marketplace_client_id,
            'support_ticket_id' => $this->record->id,
            'author_type' => 'staff',
            'author_id' => Auth::guard('marketplace_admin')->id(),
            'body' => $body,
            'event_type' => SupportTicketMessage::EVENT_ASSIGNED,
            'is_internal_note' => false,
        ]);

        Notification::make()->title(__('Asignare actualizată'))->success()->send();
    }

    protected function setPriority(array $data): void
    {
        $this->record->priority = $data['priority'];
        $this->record->last_activity_at = now();
        $this->record->save();
        Notification::make()->title(__('Prioritate actualizată'))->success()->send();
    }

    protected function resolve(): void
    {
        $this->record->status = SupportTicket::STATUS_RESOLVED;
        $this->record->resolved_at = now();
        $this->record->last_activity_at = now();
        $this->record->save();
        $this->logTimelineEvent(SupportTicketMessage::EVENT_RESOLVED, 'Tichet marcat ca rezolvat');
        Notification::make()->title(__('Tichet marcat ca rezolvat'))->success()->send();
    }

    protected function close(): void
    {
        $this->record->status = SupportTicket::STATUS_CLOSED;
        $this->record->closed_at = now();
        $this->record->last_activity_at = now();
        $this->record->save();
        $this->logTimelineEvent(SupportTicketMessage::EVENT_CLOSED, 'Tichet închis definitiv');
        Notification::make()->title(__('Tichet închis'))->success()->send();
    }

    protected function reopen(): void
    {
        $this->record->status = SupportTicket::STATUS_OPEN;
        $this->record->resolved_at = null;
        $this->record->closed_at = null;
        $this->record->last_activity_at = now();
        $this->record->save();
        $this->logTimelineEvent(SupportTicketMessage::EVENT_REOPENED, 'Tichet redeschis');
        Notification::make()->title(__('Tichet redeschis'))->success()->send();
    }

    /**
     * Persist a status-change event as a public message in the conversation
     * thread. Authored by the acting staff member so the timeline answers
     * "who did this" in addition to "when".
     */
    protected function logTimelineEvent(string $eventType, string $body): void
    {
        SupportTicketMessage::create([
            'marketplace_client_id' => $this->record->marketplace_client_id,
            'support_ticket_id' => $this->record->id,
            'author_type' => 'staff',
            'author_id' => Auth::guard('marketplace_admin')->id(),
            'body' => $body,
            'event_type' => $eventType,
            'is_internal_note' => false,
        ]);
    }

    // ============================================================
    // Helpers
    // ============================================================

    /**
     * Filament's FileUpload returns a list of stored paths (strings).
     * Convert each into the metadata shape the rest of the system expects:
     * { path, original_name, mime, size, disk }.
     */
    protected function normalizeAttachments(array $paths): array
    {
        $disk = (string) config('support.attachments.storage_disk', 'public');
        $out = [];
        foreach ($paths as $p) {
            if (!is_string($p) || $p === '') continue;
            $abs = Storage::disk($disk)->path($p);
            $out[] = [
                'path' => $p,
                'original_name' => basename($p),
                'mime' => function_exists('mime_content_type') && file_exists($abs) ? mime_content_type($abs) : null,
                'size' => file_exists($abs) ? filesize($abs) : null,
                'disk' => $disk,
            ];
        }
        return $out;
    }

    protected function priorityLabel(?string $p): string
    {
        return match ($p) {
            'low' => __('Scăzută'),
            'high' => __('Ridicată'),
            'urgent' => __('Urgentă'),
            default => __('Normală'),
        };
    }

    protected function priorityColor(?string $p): string
    {
        return match ($p) {
            'urgent' => 'danger',
            'high' => 'warning',
            'low' => 'info',
            default => 'gray',
        };
    }
}
