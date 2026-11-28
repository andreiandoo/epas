@php
    /** @var \App\Models\SupportTicket $ticket */
    $ticket = $this->record;
    $messages = $this->getThreadMessages();
    $opener = $this->getOpener();
    $events = $this->getActiveEvents();
    $context = $this->getRequestContext();
    $tzf = fn ($dt, $fmt = 'd.m.Y H:i') => \App\Support\MarketplaceTz::fmt($dt, $fmt, fallback: '');
@endphp

<x-filament-panels::page>
    @include('filament.marketplace.support-tickets.styles')

    <div class="ep-st">
        <div class="ep-st-cols">

            {{-- ========== Main column ========== --}}
            <div class="ep-st-main">

                @php
                    $metaItems = collect($ticket->meta ?? [])->filter(fn ($v) => $v !== null && $v !== '');
                @endphp
                @if ($metaItems->isNotEmpty())
                    <section class="ep-st-card">
                        <div class="ep-st-card-b ep-st-meta">
                            @foreach ($metaItems as $key => $value)
                                @php
                                    $label = match ($key) {
                                        'url' => __('URL pagină'),
                                        'invoice_series' => __('Seria decont'),
                                        'invoice_number' => __('Număr decont'),
                                        'event_id' => __('Eveniment'),
                                        'module_name' => __('Modul afectat'),
                                        default => $key,
                                    };
                                @endphp
                                <div>
                                    <div class="k">{{ $label }}</div>
                                    <div class="v">
                                        @if ($key === 'url' && preg_match('#^https?://#', (string) $value))
                                            <a href="{{ $value }}" target="_blank" rel="noopener" class="ep-st-link">{{ $value }}</a>
                                        @elseif ($key === 'event_id')
                                            @php
                                                $eventEditUrl = null;
                                                if (class_exists(\App\Filament\Marketplace\Resources\EventResource::class)) {
                                                    try { $eventEditUrl = \App\Filament\Marketplace\Resources\EventResource::getUrl('edit', ['record' => (int) $value]); } catch (\Throwable) {}
                                                }
                                            @endphp
                                            @if ($eventEditUrl)
                                                <a href="{{ $eventEditUrl }}" class="ep-st-link">{{ __('Eveniment') }} #{{ $value }}</a>
                                            @else
                                                <span>{{ __('Eveniment') }} #{{ $value }}</span>
                                            @endif
                                        @else
                                            <span>{{ is_scalar($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE) }}</span>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- Conversation --}}
                <section class="ep-st-card">
                    <div class="ep-st-card-h"><h2>{{ __('Conversație') }}</h2></div>
                    <div class="ep-st-card-b">
                        @if ($messages->isEmpty())
                            <div class="ep-st-empty">{{ __('Nu există mesaje încă.') }}</div>
                        @else
                            <div class="ep-st-thread">
                                @foreach ($messages as $message)
                                    @php
                                        $isStaff = $message->author_type === 'staff';
                                        $isInternal = $message->is_internal_note;
                                        $isEvent = !empty($message->event_type);
                                        $authorName = $message->author->name ?? $message->author->public_name ?? $message->author->email ?? '—';
                                        $eventIcon = match ($message->event_type) {
                                            'resolved' => 'M5 13l4 4L19 7',
                                            'closed' => 'M6 18L18 6M6 6l12 12',
                                            'reopened' => 'M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15',
                                            'department_changed' => 'M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4',
                                            'assigned' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7zM21 12h-6m3-3v6',
                                            default => 'M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
                                        };
                                    @endphp
                                    @if ($isEvent)
                                        <div class="ep-st-event">
                                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $eventIcon }}"/></svg>
                                            <strong>{{ $message->body }}</strong>
                                            <span>{{ __('de') }} {{ $authorName }} · {{ $tzf($message->created_at) }}</span>
                                        </div>
                                        @continue
                                    @endif
                                    <div class="ep-st-msg {{ $isStaff ? 'is-staff' : 'is-opener' }} {{ $isInternal ? 'is-note' : '' }}">
                                        <div class="ep-st-bubble">
                                            <div class="ep-st-who">
                                                @if ($isInternal)<strong>{{ __('Notă internă') }}</strong> · @endif{{ $authorName }} · {{ $tzf($message->created_at) }}
                                            </div>
                                            <div class="ep-st-body">{{ $message->body }}</div>
                                            @if (!empty($message->attachments))
                                                <div class="ep-st-files">
                                                    @foreach ($message->attachments as $a)
                                                        @php
                                                            $url = isset($a['path']) ? \Illuminate\Support\Facades\Storage::disk($a['disk'] ?? 'public')->url($a['path']) : null;
                                                        @endphp
                                                        @if ($url)
                                                            <a href="{{ $url }}" target="_blank" rel="noopener" class="ep-st-file">
                                                                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                                                                <span>{{ $a['original_name'] ?? 'fișier' }}</span>
                                                            </a>
                                                        @endif
                                                    @endforeach
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    {{-- Opens the same "Răspunde" modal as the header action. --}}
                    @unless ($ticket->status === \App\Models\SupportTicket::STATUS_CLOSED)
                        <div class="ep-st-bar">
                            <button type="button" class="ep-st-input" wire:click="mountAction('reply')">{{ __('Scrie un răspuns…') }}</button>
                            <x-filament::button wire:click="mountAction('reply')" size="sm">{{ __('Răspunde') }}</x-filament::button>
                        </div>
                    @endunless
                </section>
            </div>

            {{-- ========== Sidebar ========== --}}
            <div class="ep-st-side">

                <section class="ep-st-card">
                    <div class="ep-st-card-h"><h2>{{ __('Asignare') }}</h2></div>
                    <div class="ep-st-card-b">
                        @if ($ticket->assignee)
                            <div class="ep-st-assignee">
                                <div class="ep-st-avatar">{{ strtoupper(mb_substr($ticket->assignee->name ?? '?', 0, 1)) }}</div>
                                <div style="min-width:0">
                                    <div style="font-weight:500; overflow-wrap:anywhere">{{ $ticket->assignee->name }}</div>
                                    <div class="ep-st-hint" style="overflow-wrap:anywhere">{{ $ticket->assignee->email }}</div>
                                </div>
                            </div>
                        @else
                            <span class="ep-st-hint">{{ __('— nealocat —') }}</span>
                        @endif
                    </div>
                </section>

                <section class="ep-st-card">
                    <div class="ep-st-card-h"><h2>{{ $opener['type'] === 'organizer' ? __('Organizator') : ucfirst((string) $opener['type']) }}</h2></div>
                    <div class="ep-st-card-b ep-st-tight">
                        <div class="ep-st-row"><span>{{ __('Nume') }}</span><span>{{ $opener['name'] ?? '—' }}</span></div>
                        @if (!empty($opener['company']))
                            <div class="ep-st-row"><span>{{ __('Societate') }}</span>
                                @if (!empty($opener['company_url']))
                                    <a href="{{ $opener['company_url'] }}" class="ep-st-link">{{ $opener['company'] }}</a>
                                @else
                                    <span>{{ $opener['company'] }}</span>
                                @endif
                            </div>
                        @endif
                        @if (!empty($opener['email']))
                            <div class="ep-st-row"><span>{{ __('Email') }}</span><a href="mailto:{{ $opener['email'] }}" class="ep-st-link">{{ $opener['email'] }}</a></div>
                        @endif
                        @if (!empty($opener['phone']))
                            <div class="ep-st-row"><span>{{ __('Telefon') }}</span><a href="tel:{{ $opener['phone'] }}" class="ep-st-link">{{ $opener['phone'] }}</a></div>
                        @endif
                        <div class="ep-st-row"><span>{{ __('Tichete anterioare') }}</span><span>{{ $opener['past_tickets_count'] }}</span></div>
                    </div>
                </section>

                @if (!empty($events))
                    <section class="ep-st-card">
                        <div class="ep-st-card-h"><h2>{{ __('Evenimente active') }}</h2><span class="ep-st-hint">{{ count($events) }}</span></div>
                        <div class="ep-st-card-b ep-st-tight">
                            @foreach ($events as $ev)
                                <div class="ep-st-row is-ev">
                                    @if (!empty($ev['url']))
                                        <a href="{{ $ev['url'] }}" class="ep-st-link">{{ $ev['title'] }}</a>
                                    @else
                                        <span>{{ $ev['title'] }}</span>
                                    @endif
                                    <span class="ep-st-hint">
                                        @if ($ev['starts_at']){{ \Carbon\Carbon::parse($ev['starts_at'])->format('d.m.Y') }} · @endif{{ $ev['tickets_sold'] }} {{ __('bilete vândute') }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                @if (!empty($context))
                    <details class="ep-st-card ep-st-fold">
                        <summary class="ep-st-card-h"><h2>{{ __('Context cerere') }}</h2></summary>
                        <div class="ep-st-card-b">
                            <dl class="ep-st-ctx">
                                @if (!empty($context['ip']))
                                    <div><dt>{{ __('IP') }}</dt><dd class="ep-st-mono">{{ $context['ip'] }}</dd></div>
                                @endif
                                @if (!empty($context['browser']))
                                    <div><dt>{{ __('Browser') }}</dt><dd>{{ $context['browser'] }} {{ $context['browser_version'] ?? '' }}</dd></div>
                                @endif
                                @if (!empty($context['os']))
                                    <div><dt>{{ __('Sistem') }}</dt><dd>{{ $context['os'] }} {{ $context['os_version'] ?? '' }}</dd></div>
                                @endif
                                @if (!empty($context['device_type']))
                                    <div><dt>{{ __('Tip device') }}</dt><dd style="text-transform:capitalize">{{ $context['device_type'] }}</dd></div>
                                @endif
                                @if (!empty($context['source_url']))
                                    <div>
                                        <dt>{{ __('Pagina de unde a deschis') }}</dt>
                                        <dd><a href="{{ $context['source_url'] }}" target="_blank" rel="noopener" class="ep-st-link">{{ $context['source_url'] }}</a></dd>
                                    </div>
                                @endif
                                @if (!empty($context['referer']) && (empty($context['source_url']) || $context['referer'] !== $context['source_url']))
                                    <div><dt>{{ __('Referrer') }}</dt><dd>{{ $context['referer'] }}</dd></div>
                                @endif
                                @if (!empty($context['screen_resolution']))
                                    <div><dt>{{ __('Ecran') }}</dt><dd>{{ $context['screen_resolution'] }}@if (!empty($context['viewport'])) (viewport {{ $context['viewport'] }})@endif</dd></div>
                                @endif
                                @if (!empty($context['language']))
                                    <div><dt>{{ __('Limbă') }}</dt><dd>{{ $context['language'] }}</dd></div>
                                @endif
                                @if (!empty($context['captured_at']))
                                    <div><dt>{{ __('Capturat la') }}</dt><dd>{{ \App\Support\MarketplaceTz::fmt($context['captured_at'], 'd M Y, H:i:s', fallback: '') }}</dd></div>
                                @endif
                            </dl>
                        </div>
                    </details>
                @endif
            </div>
        </div>
    </div>
</x-filament-panels::page>
