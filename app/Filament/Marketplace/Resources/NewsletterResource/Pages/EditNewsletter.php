<?php

namespace App\Filament\Marketplace\Resources\NewsletterResource\Pages;

use App\Filament\Marketplace\Resources\NewsletterResource;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Models\MarketplaceNewsletterLinkEvent;
use App\Services\NewsletterRenderer;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\HtmlString;

class EditNewsletter extends EditRecord
{
    // Fara TranslatesPageLabels: ambele trait-uri definesc getTitle().
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    use HasMarketplaceContext;

    protected static string $resource = NewsletterResource::class;

    public function boot(): void
    {
        \Filament\Support\Facades\FilamentView::registerRenderHook(
            \Filament\View\PanelsRenderHook::PAGE_START,
            fn (): string => view('filament.marketplace.comms.newsletter-edit-styles')->render(),
            scopes: static::class,
        );
    }

    protected function recordChromeTitle(): string
    {
        $name = trim((string) ($this->record->name ?? ''));

        return $name !== '' ? $name : __('Newsletter');
    }

    protected function recordChromePills(): array
    {
        $status = (string) $this->record->status;
        $tone = match ($status) {
            'sent' => 'ok',
            'scheduled' => 'warn',
            'sending' => 'info',
            'cancelled' => 'bad',
            default => 'mute',
        };

        return [[NewsletterResource::statusOptions()[$status] ?? $status, $tone]];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;
        $at = fn ($date) => $date ? $date->copy()->setTimezone(\App\Support\MarketplaceTz::tz())->format('d.m.Y H:i') : null;

        return [
            match ((string) $r->status) {
                'scheduled' => $r->scheduled_at ? __('Programat pentru :date', ['date' => $at($r->scheduled_at)]) : null,
                'sending' => __('În trimitere: :sent din :total', ['sent' => (int) $r->sent_count, 'total' => (int) $r->total_recipients]),
                'sent' => ($done = $at($r->completed_at ?? $r->started_at)) ? __('Trimis la :date', ['date' => $done]) : null,
                default => $r->created_at ? __('Creat la :date', ['date' => $at($r->created_at)]) : null,
            },
            filled($r->subject) ? __('Subiect') . ': ' . \Illuminate\Support\Str::limit((string) $r->subject, 80) : null,
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [];
    }

    protected function getFormSchema(): array
    {
        return parent::getFormSchema();
    }

    /** Meta line, then the campaign results once something was sent. */
    public function getSubheading(): \Illuminate\Contracts\Support\Htmlable|string|null
    {
        $meta = $this->recordChromeSubheading();
        $kpis = $this->resultTiles();

        if ($meta === null && $kpis === null) {
            return null;
        }

        return new HtmlString(($meta?->toHtml() ?? '') . ($kpis?->toHtml() ?? ''));
    }

    protected function recordChromeSubheading(): ?HtmlString
    {
        $parts = [];
        foreach ($this->recordChromeMeta() as $part) {
            if ($part !== null && $part !== '') {
                $parts[] = e($part);
            }
        }

        return $parts ? new HtmlString('<span class="ep-rec-meta">' . implode(' <span class="ep-rec-sep">|</span> ', $parts) . '</span>') : null;
    }

    protected function resultTiles(): ?HtmlString
    {
        $r = $this->record;
        if (!$r) return null;

        $sent = (int) ($r->sent_count ?? 0);
        // Raw aggregate counters incremented on every pixel/click hit. These
        // OVERCOUNT relative to humans — Gmail/Yahoo image proxies prefetch
        // the pixel on delivery, mail clients refetch on scroll-back, multi-
        // device opens stack. We keep them as "total hits" for transparency
        // but headline the unique numbers below.
        $openHits = (int) ($r->opened_count ?? 0);
        $clickHits = (int) ($r->clicked_count ?? 0);
        $purchases = (int) ($r->purchase_count ?? 0);
        $revenueCents = (int) ($r->purchase_amount_cents ?? 0);

        // Split the cached aggregate by attribution_method so we can show
        // strict (URL flow) vs loose (post-purchase email match) cohorts
        // separately. NULL is treated as strict for legacy orders that
        // predate the column. Reads orders directly so the breakdown
        // reflects current DB truth, not the cached counters (which lump
        // both methods together).
        $strictAgg = \App\Models\Order::where('newsletter_attribution_id', $r->id)
            ->whereIn('status', ['paid', 'confirmed', 'completed', 'partially_refunded'])
            ->where(function ($q) {
                $q->where('attribution_method', 'url_param')->orWhereNull('attribution_method');
            })
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(total), 0) as t')
            ->first();
        $looseAgg = \App\Models\Order::where('newsletter_attribution_id', $r->id)
            ->whereIn('status', ['paid', 'confirmed', 'completed', 'partially_refunded'])
            ->where('attribution_method', 'email_match')
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(total), 0) as t')
            ->first();
        $strictCount = (int) ($strictAgg->c ?? 0);
        $strictRevenue = (float) ($strictAgg->t ?? 0);
        $looseCount = (int) ($looseAgg->c ?? 0);
        $looseRevenue = (float) ($looseAgg->t ?? 0);

        // Unique opens/clicks = distinct recipients that hit the pixel or a
        // tracked link. Rows with recipient_id IS NULL come from edge cases
        // (preview, forwarded mail decoded against a different APP_KEY) and
        // can't be deduped; they're omitted so this stays a true lower-bound
        // unique count instead of being inflated by an unbounded NULL bucket.
        $uniqueOpens = (int) MarketplaceNewsletterLinkEvent::where('newsletter_id', $r->id)
            ->where('event_type', MarketplaceNewsletterLinkEvent::TYPE_OPEN)
            ->whereNotNull('recipient_id')
            ->distinct('recipient_id')
            ->count('recipient_id');
        $uniqueClicks = (int) MarketplaceNewsletterLinkEvent::where('newsletter_id', $r->id)
            ->where('event_type', MarketplaceNewsletterLinkEvent::TYPE_CLICK)
            ->whereNotNull('recipient_id')
            ->distinct('recipient_id')
            ->count('recipient_id');

        if ($sent + $openHits + $clickHits + $purchases === 0) return null;

        // Rates are computed from UNIQUE actors / sent so a recipient who
        // opens 20 times doesn't push open_rate over 100%. We cap at 100 as
        // a defensive measure (forwarded mail could occasionally push it
        // above when recipient_id is populated by edge cases).
        $openRate = $sent > 0 ? min(100, round(($uniqueOpens / $sent) * 100, 1)) : 0;
        $clickRate = $sent > 0 ? min(100, round(($uniqueClicks / $sent) * 100, 1)) : 0;
        $ctor = $uniqueOpens > 0 ? min(100, round(($uniqueClicks / $uniqueOpens) * 100, 1)) : 0;
        $convRate = $uniqueClicks > 0 ? min(100, round(($purchases / $uniqueClicks) * 100, 1)) : 0;

        // Raw hits multiplier (e.g. "1242 / 487 = 2.6× hits per unique
        // opener") — quick signal for how aggressive the image proxies are.
        $hitsRatio = $uniqueOpens > 0 ? round($openHits / $uniqueOpens, 1) : null;

        $currency = $r->marketplaceClient?->currency ?? 'RON';
        $revenue = number_format($revenueCents / 100, 2, ',', '.') . ' ' . $currency;

        $cell = fn ($label, $value, $sub = null) => '<div>'
            . '<div class="ep-nl-k">' . e(__($label)) . '</div>'
            . '<div class="ep-nl-v">' . e((string) $value) . '</div>'
            . ($sub ? '<div class="ep-nl-s">' . e($sub) . '</div>' : '')
            . '</div>';

        $openSub = "{$openRate}% open rate"
            . ($openHits !== $uniqueOpens ? " · {$openHits} hit-uri totale" : '')
            . ($hitsRatio && $hitsRatio > 1 ? " ({$hitsRatio}×/persoană)" : '');
        $clickSub = "{$clickRate}% click rate"
            . ($clickHits !== $uniqueClicks ? " · {$clickHits} click-uri totale" : '');

        $purchasesSub = "{$convRate}% conv. rate";
        if ($looseCount > 0) {
            $purchasesSub .= " · {$strictCount} URL + {$looseCount} email-match";
        }
        $revenueSub = 'plătit prin newsletter';
        if ($looseRevenue > 0 && $strictRevenue > 0) {
            $strictFmt = number_format($strictRevenue, 2, ',', '.');
            $looseFmt = number_format($looseRevenue, 2, ',', '.');
            $revenueSub .= " · {$strictFmt} sigur + {$looseFmt} email-match";
        } elseif ($looseRevenue > 0) {
            $revenueSub .= ' · 100% prin email-match (URL tracking ratat)';
        }

        $html = '<div class="ep-nl-kpis">'
            . $cell('Trimise', $sent)
            . $cell('Deschideri', $uniqueOpens, $openSub)
            . $cell('Click-uri', $uniqueClicks, $clickSub)
            . $cell('CTOR', "{$ctor}%", 'click ÷ open (unic)')
            . $cell('Cumpărări', $purchases, $purchasesSub)
            . $cell('Venit atribuit', $revenue, $revenueSub)
            . '</div>';

        return new HtmlString($html);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('preview')
                ->label(__('Previzualizare'))
                ->icon('heroicon-o-eye')
                ->color('gray')
                ->modalContent(function () {
                    $newsletter = $this->record;

                    if (empty($newsletter->body_sections)) {
                        return new HtmlString('<div class="p-4 text-center text-gray-500">Adaugă secțiuni în Email Content pentru a vedea previzualizarea.</div>');
                    }

                    $renderer = new NewsletterRenderer();
                    $html = $renderer->renderPreview($newsletter);

                    return new HtmlString(
                        '<div class="p-4">' .
                            '<div class="mb-3 p-3 bg-gray-100 rounded-lg">' .
                                '<p class="text-sm text-gray-600"><strong>Subject:</strong> ' . e($newsletter->subject ?? '') . '</p>' .
                                '<p class="text-sm text-gray-600"><strong>Secțiuni:</strong> ' . count($newsletter->body_sections) . '</p>' .
                            '</div>' .
                            '<div class="border rounded-lg overflow-hidden">' .
                                '<iframe srcdoc="' . e($html) . '" class="w-full border-0" style="min-height: 500px;" sandbox="allow-same-origin"></iframe>' .
                            '</div>' .
                        '</div>'
                    );
                })
                ->modalHeading(__('Newsletter Preview'))
                ->modalSubmitAction(false)
                ->modalWidth('5xl'),

            Actions\Action::make('sendTest')
                ->label(__('Trimite test'))
                ->icon('heroicon-o-beaker')
                ->color('gray')
                ->form([
                    Forms\Components\TextInput::make('test_email')
                        ->label(__('Email de test'))
                        ->email()
                        ->required()
                        ->placeholder(__('test@example.com'))
                        ->default(fn () => auth()->user()?->email),
                ])
                ->action(function (array $data) {
                    try {
                        $renderer = new NewsletterRenderer();
                        $html = $renderer->renderPreview($this->record);

                        // Substitute the same placeholder set the real send
                        // path resolves (SendNewsletterJob::replaceVariables).
                        // Without this the test email arrives with a literal
                        // {{unsubscribe_url}} in the default footer; the
                        // recipient clicks and gets a broken relative URL.
                        // Test sends don't have a real
                        // MarketplaceNewsletterRecipient, so we generate a
                        // preview-only unsubscribe URL — same shape as the
                        // production one, but with id=0 so the endpoint
                        // displays "link expired / invalid" rather than
                        // actually unsubscribing anyone.
                        $marketplace = static::getMarketplaceClient();
                        $testEmail = $data['test_email'];
                        $previewToken = hash('sha256', '0' . $testEmail . config('app.key'));
                        $previewUnsubscribe = url("/api/marketplace-client/newsletter/unsubscribe?id=0&token={$previewToken}&preview=1");

                        $variables = [
                            'customer_name' => 'Test',
                            'customer_email' => $testEmail,
                            'marketplace_name' => $marketplace?->name ?? '',
                            'unsubscribe_url' => $previewUnsubscribe,
                        ];
                        foreach ($variables as $key => $value) {
                            $val = $value ?? '';
                            $html = str_replace('{{' . $key . '}}', $val, $html);
                            $html = str_replace('%7B%7B' . $key . '%7D%7D', $val, $html);
                            $html = str_replace('%7b%7b' . $key . '%7d%7d', $val, $html);
                        }

                        $subject = '[TEST] ' . ($this->record->subject ?: 'Newsletter');
                        \App\Http\Controllers\Api\MarketplaceClient\BaseController::sendViaMarketplace(
                            $marketplace,
                            $testEmail,
                            'Test',
                            $subject,
                            $html,
                            ['template_slug' => 'newsletter_test']
                        );
                        Notification::make()->title('Test trimis către ' . $testEmail)->success()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title(__('Trimiterea a eșuat'))->body($e->getMessage())->danger()->send();
                    }
                }),

            // Real send — same logic as the list-view recordAction so users
            // don't have to bounce back to the index to ship a draft.
            Actions\Action::make('send')
                ->label(__('Trimite newsletter'))
                ->icon('heroicon-o-paper-airplane')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading(__('Trimite newsletter'))
                ->modalDescription(__('Sigur vrei să trimiți acum? Acțiunea nu poate fi anulată.'))
                ->modalSubmitActionLabel(__('Trimite'))
                ->visible(fn () => $this->record->status === 'draft')
                ->action(function () {
                    $this->record->createRecipients();
                    $this->record->startSending();
                    \App\Jobs\SendNewsletterJob::dispatch($this->record);
                    Notification::make()
                        ->title(__('Newsletter pornit'))
                        ->body('Destinatari: ' . (int) $this->record->total_recipients)
                        ->success()
                        ->send();
                }),

            Actions\Action::make('schedule')
                ->label(__('Programează'))
                ->icon('heroicon-o-clock')
                ->color('warning')
                ->form([
                    Forms\Components\DateTimePicker::make('scheduled_at')
                        ->label(__('Trimite la'))
                        ->required()
                        ->minDate(now()),
                ])
                ->visible(fn () => $this->record->status === 'draft')
                ->action(function (array $data) {
                    $this->record->createRecipients();
                    $this->record->schedule(new \DateTime($data['scheduled_at']));
                    Notification::make()->title(__('Programat'))->success()->send();
                }),

            // Pause: flips status away from 'sending' so the next batch
            // exits early at the status check in SendNewsletterJob::handle.
            // Pending recipients stay queued for a later resume. Uses
            // 'scheduled' as the "paused" state to reuse the existing
            // resume path. Stops the chain in at most one batch delay
            // (~10-15s with default throttle).
            Actions\Action::make('pauseSending')
                ->label(__('Pauză'))
                ->icon('heroicon-o-pause')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading(__('Pauză trimitere'))
                ->modalDescription(__('Trimiterea se va opri în maxim un batch (~10-15 secunde). Destinatarii rămași (pending) așteaptă o eventuală reluare.'))
                ->visible(fn () => $this->record->status === 'sending')
                ->action(function () {
                    $this->record->update(['status' => 'scheduled']);
                    Notification::make()->title(__('Trimitere pausată'))
                        ->body(__('Chain-ul se oprește la următorul batch.'))
                        ->success()->send();
                }),

            // Resume: only meaningful when paused (scheduled with started_at
            // set) or when an explicit pending count remains. Sets status
            // back to 'sending' and dispatches a fresh SendNewsletterJob
            // which picks up the remaining pending recipients with the
            // CURRENT marketplace throttle.
            Actions\Action::make('resumeSending')
                ->label(__('Reia'))
                ->icon('heroicon-o-play')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading(__('Reia trimitere'))
                ->modalDescription(function () {
                    $pending = \Illuminate\Support\Facades\DB::table('marketplace_newsletter_recipients')
                        ->where('newsletter_id', $this->record->id)
                        ->where('status', 'pending')
                        ->count();
                    return "Continuă trimiterea pentru {$pending} destinatari rămași, cu throttle-ul curent al marketplace-ului.";
                })
                ->visible(function () {
                    if ($this->record->status !== 'scheduled') return false;
                    // Only show resume when there's pending work — pure
                    // future-scheduled drafts get the existing "cancel
                    // programare" path.
                    return \Illuminate\Support\Facades\DB::table('marketplace_newsletter_recipients')
                        ->where('newsletter_id', $this->record->id)
                        ->where('status', 'pending')
                        ->exists();
                })
                ->action(function () {
                    $this->record->update(['status' => 'sending']);
                    \App\Jobs\SendNewsletterJob::dispatch($this->record);
                    Notification::make()->title(__('Trimitere reluată'))
                        ->body(__('Job-ul a fost re-dispatched cu throttle-ul curent.'))
                        ->success()->send();
                }),

            // Stop: hard-cancel mid-flight or while paused. Marks the
            // newsletter as cancelled AND flushes remaining pending
            // recipients so they don't get sent on a stray resume.
            // Distinct from "Anulează programare" which only applies
            // to never-started scheduled drafts.
            Actions\Action::make('stopSending')
                ->label(__('Stop definitiv'))
                ->icon('heroicon-o-stop')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading(__('Oprește definitiv trimiterea'))
                ->modalDescription(function () {
                    $pending = \Illuminate\Support\Facades\DB::table('marketplace_newsletter_recipients')
                        ->where('newsletter_id', $this->record->id)
                        ->where('status', 'pending')
                        ->count();
                    return "Newsletter-ul va fi marcat ca anulat. {$pending} destinatari rămași nu se mai trimit. Acțiunea NU se poate anula.";
                })
                ->modalSubmitActionLabel(__('Oprește definitiv'))
                ->visible(function () {
                    if (!in_array($this->record->status, ['sending', 'scheduled'])) return false;
                    return \Illuminate\Support\Facades\DB::table('marketplace_newsletter_recipients')
                        ->where('newsletter_id', $this->record->id)
                        ->where('status', 'pending')
                        ->exists();
                })
                ->action(function () {
                    $now = now();
                    // Mark remaining recipients as cancelled (audit trail
                    // preserved) and the newsletter itself as cancelled.
                    \Illuminate\Support\Facades\DB::table('marketplace_newsletter_recipients')
                        ->where('newsletter_id', $this->record->id)
                        ->where('status', 'pending')
                        ->update(['status' => 'cancelled', 'updated_at' => $now]);
                    $this->record->update([
                        'status' => 'cancelled',
                        'completed_at' => $now,
                    ]);
                    Notification::make()->title(__('Trimitere oprită definitiv'))
                        ->body(__('Newsletter marcat ca anulat.'))
                        ->success()->send();
                }),

            // Rare actions under "Mai multe".
            Actions\ActionGroup::make([
                // Duplicate — clone settings only (sections, targeting, sender
                // fields). Stats / lifecycle timestamps are zeroed so the copy
                // is a clean draft. Recipients are a separate table and don't
                // get replicated.
                Actions\Action::make('duplicate')
                    ->label(__('Duplică'))
                    ->icon('heroicon-o-document-duplicate')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalHeading(__('Duplică newsletter'))
                    ->modalDescription(__('Setările (subiect, secțiuni, target, expeditor) se copiază. Statisticile nu se copiază.'))
                    ->modalSubmitActionLabel(__('Duplică'))
                    ->action(function () {
                        $new = $this->record->replicate();
                        $new->name = 'DUPLICAT - ' . $this->record->name;
                        $new->status = 'draft';
                        $new->scheduled_at = null;
                        $new->started_at = null;
                        $new->completed_at = null;
                        $new->total_recipients = 0;
                        $new->sent_count = 0;
                        $new->failed_count = 0;
                        $new->opened_count = 0;
                        $new->clicked_count = 0;
                        $new->unsubscribed_count = 0;
                        $new->purchase_count = 0;
                        $new->purchase_amount_cents = 0;
                        $new->created_by = auth()->id();
                        $new->save();

                        Notification::make()->title(__('Duplicat creat'))->success()->send();

                        return redirect(NewsletterResource::getUrl('edit', ['record' => $new]));
                    }),

                Actions\Action::make('cancel')
                    ->label(__('Anulează programare'))
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(function () {
                        // Only show for pure future-scheduled drafts that
                        // never started sending — the Stop action above
                        // handles the case where some have already been sent.
                        if ($this->record->status !== 'scheduled') return false;
                        return ! \Illuminate\Support\Facades\DB::table('marketplace_newsletter_recipients')
                            ->where('newsletter_id', $this->record->id)
                            ->where('status', 'sent')
                            ->exists();
                    })
                    ->action(function () {
                        $this->record->cancel();
                        Notification::make()->title(__('Anulat'))->success()->send();
                    }),

                Actions\DeleteAction::make()
                    ->visible(fn () => $this->record->status === 'draft'),
            ])
                ->label(__('Mai multe'))
                ->icon('heroicon-m-ellipsis-vertical')
                ->color('gray')
                ->button(),
        ];
    }

    /**
     * Add Save Draft alongside Save / Cancel — explicitly marks the record
     * as draft regardless of the current status field.
     */
    protected function getFormActions(): array
    {
        return [
            ...parent::getFormActions(),
            Actions\Action::make('saveDraft')
                ->label(__('Save draft'))
                ->color('gray')
                ->visible(fn () => !in_array($this->record->status, ['sending', 'sent']))
                ->action(function () {
                    $data = $this->form->getState();
                    $data['status'] = 'draft';
                    $this->record->update($data);
                    Notification::make()->title(__('Draft salvat'))->success()->send();
                }),
        ];
    }
}
