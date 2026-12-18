<?php

namespace App\Filament\Marketplace\Resources\SoldPassResource;

use App\Filament\Marketplace\Resources\EventResource;
use App\Filament\Marketplace\Resources\MarketplaceCustomerResource;
use App\Filament\Marketplace\Resources\OrderResource;
use App\Filament\Marketplace\Resources\OrganizerResource;
use App\Filament\Marketplace\Resources\PassProductResource;
use App\Models\Event;
use App\Models\MarketplaceOrganizer;
use App\Models\MarketplacePass;
use App\Models\MarketplacePassRedemption;
use App\Models\Order;
use App\Models\Ticket;
use App\Services\Passes\PassReservations;
use App\Support\MarketplaceTz;
use Illuminate\Support\HtmlString;

/**
 * Blocurile paginii unui abonament vândut, în stilul paginii de decont:
 * grupuri cu etichetă mică, rânduri etichetă / valoare, chip-uri de stare.
 */
class SoldPassView
{
    public const STATUS = [
        'pending'   => ['Neplătit', '#d97706'],
        'active'    => ['Activ', '#059669'],
        'cancelled' => ['Anulat', '#6b7280'],
    ];

    // ---------------------------------------------------------------- blocuri

    public static function overview(MarketplacePass $pass): HtmlString
    {
        $product = $pass->product;
        $order = $pass->order;
        $customer = $pass->customer;

        $productLink = $product
            ? self::link(e($product->name), PassProductResource::getUrl('edit', ['record' => $product->id]))
            : e($pass->name);

        $abonament = self::row('Cod', "<span style='font-family:ui-monospace,monospace;font-weight:600;'>" . e($pass->code) . '</span>' . self::copy($pass->code)
                . ' &nbsp;' . self::status($pass->status) . (!empty($pass->meta['test']) ? ' ' . self::chip('Probă', '#d97706') : ''))
            . self::row('Tip', $productLink)
            . self::row('Categorie', e($pass->category))
            . self::row('Vândut de', self::organizerLink($pass->organizer))
            . self::row('Valabil până', e($pass->valid_until?->format('d.m.Y') ?? '—') . self::muted(self::validityHint($pass)))
            . self::row('Cumpărat', e(self::date($pass->created_at)))
            . ($pass->activated_at ? self::row('Activat', e(self::date($pass->activated_at))) : '');

        $name = $order?->customer_name ?: trim(($customer?->first_name ?? '') . ' ' . ($customer?->last_name ?? ''));
        $email = $customer?->email ?: $order?->customer_email;
        $phone = $customer?->phone ?: $order?->customer_phone;
        $client = self::row('Nume', $customer
                ? self::link(e($name ?: 'Client'), MarketplaceCustomerResource::getUrl('view', ['record' => $customer->id]))
                : e($name ?: '—'))
            . self::row('Email', $email ? e($email) . self::copy($email) : '—')
            . self::row('Telefon', $phone ? e($phone) : '—');

        $comanda = '';
        if ($order) {
            $passesInOrder = MarketplacePass::where('order_id', $order->id)->count();
            $comanda = self::row('Comandă', self::link(e($order->order_number), OrderResource::getUrl('view', ['record' => $order->id])))
                . self::row('Total plătit', self::money($order->total, $order->currency)
                    . ($passesInOrder > 1 ? self::muted($passesInOrder . ' abonamente în comandă') : ''))
                . self::row('Plată', e(self::paymentLabel($order)));
        }

        return self::grid(
            self::group('Abonament', $abonament)
            . self::group('Client', $client . ($comanda !== '' ? "<div style='height:10px'></div>" . $comanda : ''))
        );
    }

    public static function balance(MarketplacePass $pass): HtmlString
    {
        $total = (int) $pass->entries_total;
        $used = (int) $pass->entries_used;
        $left = $pass->entriesRemaining();
        $paidEntries = (int) ($pass->meta['entries_paid'] ?? $total);
        $bonus = (int) ($pass->meta['entries_bonus'] ?? 0);
        $pct = $total > 0 ? min(100, round($used / $total * 100)) : 0;

        $paid = (float) $pass->amount_paid;
        $remaining = (float) $pass->amount_remaining;
        $consumed = max(0, $paid - $remaining);

        $stat = fn (string $label, string $value, string $sub = '') => "<div style='min-width:0;'>"
            . "<div style='font-size:12px;color:#9ca3af;'>{$label}</div>"
            . "<div style='font-size:22px;font-weight:700;font-variant-numeric:tabular-nums;line-height:1.3;'>{$value}</div>"
            . ($sub !== '' ? "<div style='font-size:12px;color:#9ca3af;'>{$sub}</div>" : '') . '</div>';

        $bar = "<div style='height:8px;border-radius:999px;background:rgba(127,127,127,.18);overflow:hidden;margin:14px 0 4px;'>"
            . "<div style='height:100%;width:{$pct}%;background:#059669;border-radius:999px;'></div></div>"
            . "<div style='font-size:12px;color:#9ca3af;'>{$used} din {$total} intrări folosite sau rezervate ({$pct}%)</div>";

        $entries = "<div style='display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;'>"
            . $stat('Total', (string) $total, $paidEntries . ' plătite' . ($bonus ? ' + ' . $bonus . ' cadou' : ''))
            . $stat('Folosite', (string) $used)
            . $stat('Rămase', (string) $left)
            . '</div>' . $bar;

        $money = self::row('Preț abonament', self::money($paid, $pass->currency))
            . self::row('Consumat', self::money($consumed, $pass->currency) . self::muted('decontat organizatorilor la fiecare intrare'))
            . self::row('Rămas', self::money($remaining, $pass->currency))
            . self::row('Comision', self::money($pass->commission_amount, $pass->currency))
            . self::row('Pe intrare', self::money($total > 0 ? $paid / $total : $paid, $pass->currency) . self::muted('preț / intrări'));

        return self::grid(self::group('Intrări', $entries) . self::group('Bani', $money));
    }

    /** Fiecare rezervare sau intrare la ușă din abonament. */
    public static function usage(MarketplacePass $pass): HtmlString
    {
        $rows = MarketplacePassRedemption::where('pass_id', $pass->id)
            ->with(['event.venue', 'event.marketplaceOrganizer', 'order'])
            ->orderByDesc('created_at')
            ->get();

        if ($rows->isEmpty()) {
            return new HtmlString("<div style='font-size:13px;color:#9ca3af;padding:4px 0;'>Abonamentul nu a fost folosit încă.</div>");
        }

        $checked = Ticket::whereIn('order_id', $rows->pluck('order_id')->filter())
            ->whereNotNull('checked_in_at')
            ->selectRaw('order_id, COUNT(*) as n')->groupBy('order_id')->pluck('n', 'order_id');

        $th = fn (string $t, string $align = 'left') => "<th style='text-align:{$align};font-size:11px;font-weight:600;color:#9ca3af;text-transform:uppercase;letter-spacing:.4px;padding:8px 12px;white-space:nowrap;'>{$t}</th>";
        $td = fn (string $t, string $align = 'left') => "<td style='text-align:{$align};padding:9px 12px;font-size:13px;vertical-align:top;border-top:1px solid rgba(127,127,127,.15);'>{$t}</td>";

        $body = '';
        $active = 0;
        $value = 0.0;
        foreach ($rows as $r) {
            $event = $r->event;
            $start = $event ? PassReservations::startsAt($event) : null;
            $in = (int) ($checked[$r->order_id] ?? 0);
            $walkIn = !empty($r->order?->meta['walk_in']);

            if ($r->cancelled_at) {
                $state = self::chip('Anulată', '#6b7280') . self::muted('intrări întoarse ' . self::date($r->cancelled_at));
            } elseif ($in > 0) {
                $state = self::chip($in >= $r->quantity ? 'A participat' : "A intrat {$in} din {$r->quantity}", '#059669');
            } elseif ($start && $start->isPast()) {
                $state = self::chip('Neprezentat', '#d97706');
            } else {
                $state = self::chip('Rezervat', '#2563eb');
            }
            if (!$r->cancelled_at) {
                $active += $r->quantity;
                $value += (float) $r->value;
            }

            $eventCell = $event
                ? self::link(e(self::title($event)), EventResource::getUrl('edit', ['record' => $event->id]))
                    . self::muted(trim(($start ? $start->format('d.m.Y H:i') : '') . ($event->venue?->city ? ' · ' . $event->venue->city : '')))
                : '<span style="color:#9ca3af;">eveniment șters</span>';

            $body .= '<tr>'
                . $td($eventCell)
                . $td(self::organizerLink($event?->marketplaceOrganizer))
                . $td((string) $r->quantity, 'right')
                . $td(self::money($r->value, $pass->currency), 'right')
                . $td(($r->order ? self::link(e($r->order->order_number), OrderResource::getUrl('view', ['record' => $r->order->id])) : '—')
                    . self::muted(($walkIn ? 'la ușă · ' : '') . self::date($r->created_at)))
                . $td($state)
                . '</tr>';
        }

        $foot = "<tr><td colspan='2' style='padding:9px 12px;font-size:13px;font-weight:600;border-top:1px solid rgba(127,127,127,.3);'>Total folosit</td>"
            . "<td style='padding:9px 12px;font-size:13px;font-weight:600;text-align:right;border-top:1px solid rgba(127,127,127,.3);'>{$active}</td>"
            . "<td style='padding:9px 12px;font-size:13px;font-weight:600;text-align:right;white-space:nowrap;border-top:1px solid rgba(127,127,127,.3);'>" . self::money($value, $pass->currency) . '</td>'
            . "<td colspan='2' style='border-top:1px solid rgba(127,127,127,.3);'></td></tr>";

        return new HtmlString("<div style='overflow-x:auto;margin:-4px -12px;'><table style='width:100%;border-collapse:collapse;'>"
            . '<thead><tr>' . $th('Spectacol') . $th('Organizator') . $th('Intrări', 'right') . $th('Valoare', 'right') . $th('Comandă') . $th('Stare') . '</tr></thead>'
            . '<tbody>' . $body . $foot . '</tbody></table></div>');
    }

    public static function gift(MarketplacePass $pass): HtmlString
    {
        $giftId = (int) ($pass->meta['gift_order_id'] ?? 0);
        $error = $pass->meta['gift_error'] ?? null;

        if (!$giftId) {
            return new HtmlString("<div style='font-size:13px;'>" . ($error ? "<span style='color:#dc2626;'>Nu s-au emis: " . e($error) . '</span>' : "<span style='color:#9ca3af;'>—</span>") . '</div>');
        }

        $order = Order::with('event')->find($giftId);
        if (!$order) {
            return new HtmlString("<div style='font-size:13px;color:#9ca3af;'>Comanda cadou nu mai există.</div>");
        }
        $tickets = Ticket::where('order_id', $order->id)->get();
        $valid = $tickets->where('status', 'valid')->count();
        $in = $tickets->whereNotNull('checked_in_at')->count();

        $state = $order->status === 'cancelled'
            ? self::chip('Anulate', '#6b7280')
            : ($in > 0 ? self::chip("Folosite {$in} din {$tickets->count()}", '#059669') : self::chip('Emise', '#2563eb'));

        return new HtmlString(
            self::row('Eveniment', $order->event ? self::link(e(self::title($order->event)), EventResource::getUrl('edit', ['record' => $order->event_id])) : '—')
            . self::row('Bilete', $tickets->count() . ($valid !== $tickets->count() ? self::muted($valid . ' valabile') : '') . ' &nbsp;' . $state)
            . self::row('Comandă', self::link(e($order->order_number), OrderResource::getUrl('view', ['record' => $order->id])))
        );
    }

    /** Unde se poate folosi: organizatori, evenimente, reguli. */
    public static function validity(MarketplacePass $pass): HtmlString
    {
        $product = $pass->product;
        if (!$product) {
            return new HtmlString("<div style='font-size:13px;color:#9ca3af;'>Tipul de abonament a fost șters.</div>");
        }

        $organizers = MarketplaceOrganizer::whereIn('id', $product->organizerIds())->get()->keyBy('id');
        $orgList = collect($product->organizerIds())
            ->map(fn ($id) => $organizers->get($id))->filter()
            ->map(fn ($o) => "<div style='padding:2px 0;'>" . self::organizerLink($o) . '</div>')->implode('');

        $listed = $product->events()->with('venue')->orderBy('event_date')->get();
        $eventList = fn ($events) => $events->map(fn (Event $e) => "<div style='padding:3px 0;font-size:13px;'>"
            . self::link(e(self::title($e)), EventResource::getUrl('edit', ['record' => $e->id]))
            . self::muted(($e->event_date?->format('d.m.Y') ?? '') . ($e->venue?->city ? ' · ' . $e->venue->city : '')) . '</div>')->implode('');

        $rule = match ($product->eligibility) {
            'selected' => 'Doar evenimentele alese',
            'except'   => 'Toate evenimentele organizatorilor, mai puțin cele excluse',
            default    => 'Toate evenimentele viitoare ale organizatorilor',
        };

        $upcoming = self::upcomingEvents($pass);
        $next = $upcoming->take(5);

        $html = self::group('Organizatori', $orgList ?: '—')
            . "<div style='height:14px'></div>"
            . self::group('Spectacole', "<div style='font-size:13px;padding:2px 0 4px;'>" . e($rule) . '</div>'
                . ($product->eligibility === 'selected' ? $eventList($listed) : '')
                . ($product->eligibility === 'except' && $listed->isNotEmpty()
                    ? "<div style='font-size:12px;color:#9ca3af;margin-top:4px;'>Excluse</div>" . $eventList($listed) : '')
                . (!empty($product->excluded_titles)
                    ? "<div style='font-size:13px;padding-top:4px;'>Fără spectacolele cu titlul: " . e(implode(', ', (array) $product->excluded_titles)) . '</div>' : ''))
            . "<div style='height:14px'></div>"
            . self::group('Următoarele spectacole valabile', $upcoming->isEmpty()
                ? "<div style='font-size:13px;color:#9ca3af;'>niciunul programat</div>"
                : $eventList($next) . ($upcoming->count() > 5 ? self::muted('și încă ' . ($upcoming->count() - 5)) : ''));

        return new HtmlString($html);
    }

    public static function rules(MarketplacePass $pass): HtmlString
    {
        $product = $pass->product;
        $tz = MarketplaceTz::DEFAULT_TIMEZONE;
        $opens = $product?->reservations_open_at ? \Carbon\Carbon::parse($product->reservations_open_at, $tz) : null;
        $window = (int) ($product?->booking_window_days ?? 0);

        return new HtmlString(
            self::row('Pe spectacol', 'max. ' . (int) $pass->max_entries_per_event . ' ' . ((int) $pass->max_entries_per_event === 1 ? 'intrare' : 'intrări'))
            . self::row('În avans', $product && $product->max_active_events ? 'max. ' . (int) $product->max_active_events . ' spectacole rezervate' : 'fără limită')
            . self::row('Anulare', $product ? 'până la ' . (int) $product->cancel_hours . ' ore înainte' : '—')
            . ($opens ? self::row('Rezervări de la', e($opens->format('d.m.Y H:i'))) : '')
            . ($window > 0 ? self::row('Fereastră', 'cu cel mult ' . $window . ' zile înainte') : '')
        );
    }

    public static function terms(MarketplacePass $pass): HtmlString
    {
        $terms = (string) ($pass->meta['terms'] ?? '');
        $accepted = $pass->meta['terms_accepted'] ?? null;

        $body = $terms === ''
            ? "<span style='color:#9ca3af;'>—</span>"
            : ($terms === strip_tags($terms)
                ? nl2br(e($terms))
                : \Mews\Purifier\Facades\Purifier::clean($terms, [
                    'HTML.Allowed'       => 'p,br,b,strong,i,em,u,ul,ol,li,h3,h4,a[href|title]',
                    'URI.AllowedSchemes' => ['http' => true, 'https' => true, 'mailto' => true],
                ]));

        return new HtmlString(
            ($accepted ? "<div style='font-size:12px;color:#9ca3af;margin-bottom:8px;'>Acceptați la " . e(self::date(\Carbon\Carbon::parse($accepted))) . '</div>' : '')
            . "<div style='font-size:13px;line-height:1.6;max-height:260px;overflow-y:auto;'>{$body}</div>"
        );
    }

    // ---------------------------------------------------------------- date

    /** Spectacolele viitoare la care merge abonamentul (aceeași regulă ca în cont). */
    public static function upcomingEvents(MarketplacePass $pass)
    {
        $product = $pass->product;
        if (!$product || $pass->status !== 'active') {
            return collect();
        }

        $query = $product->eligibility === 'selected'
            ? Event::whereIn('id', $product->events->pluck('id'))
            : Event::where('marketplace_client_id', $pass->marketplace_client_id)
                ->whereIn('marketplace_organizer_id', $product->organizerIds() ?: [(int) $pass->marketplace_organizer_id]);

        return $query->with('venue')
            ->tap(fn ($q) => \App\Services\Passes\PassReservations::whereShowDateBetween($q, now()->toDateString(), $pass->valid_until->toDateString()))
            ->where(fn ($q) => $q->where('is_cancelled', false)->orWhereNull('is_cancelled'))
            ->orderBy('event_date')
            ->limit(200)
            ->get()
            ->filter(fn (Event $e) => $product->acceptsEvent($e))
            ->values();
    }

    // ---------------------------------------------------------------- ajutoare

    protected static function grid(string $inner): HtmlString
    {
        return new HtmlString("<div style='display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px 40px;'>{$inner}</div>");
    }

    protected static function group(string $title, string $body): string
    {
        return "<div style='min-width:0;'><div style='font-size:10px;font-weight:600;color:#9ca3af;text-transform:uppercase;letter-spacing:.5px;margin-bottom:4px;'>{$title}</div>{$body}</div>";
    }

    protected static function row(string $label, string $value): string
    {
        return "<div style='display:grid;grid-template-columns:110px 1fr;gap:12px;padding:5px 0;font-size:13px;'>"
            . "<div style='color:#9ca3af;'>{$label}</div><div style='min-width:0;overflow-wrap:anywhere;'>{$value}</div></div>";
    }

    protected static function link(string $text, ?string $url): string
    {
        return $url ? "<a href='" . e($url) . "' style='color:#2563eb;font-weight:500;'>{$text}</a>" : $text;
    }

    protected static function muted(string $text): string
    {
        return $text === '' ? '' : "<div style='font-size:11px;color:#9ca3af;margin-top:1px;'>" . e($text) . '</div>';
    }

    protected static function chip(string $label, string $color): string
    {
        return "<span style='display:inline-block;padding:1px 8px;border-radius:9999px;background:{$color};color:#fff;font-size:11px;font-weight:600;white-space:nowrap;'>" . e($label) . '</span>';
    }

    protected static function status(?string $status): string
    {
        [$label, $color] = self::STATUS[$status] ?? [(string) $status, '#6b7280'];

        return self::chip($label, $color);
    }

    protected static function money($amount, ?string $currency): string
    {
        return "<span style='font-variant-numeric:tabular-nums;white-space:nowrap;'>" . number_format((float) $amount, 2, ',', '.') . ' ' . e($currency ?: 'RON') . '</span>';
    }

    protected static function date($value): string
    {
        return $value ? MarketplaceTz::fmt($value, 'd.m.Y H:i') : '—';
    }

    protected static function title(Event $event): string
    {
        return (string) ($event->getTranslation('title', 'ro') ?: $event->getTranslation('title', 'en') ?: ('#' . $event->id));
    }

    protected static function organizerLink(?MarketplaceOrganizer $organizer): string
    {
        return $organizer ? self::link(e($organizer->name), OrganizerResource::getUrl('view', ['record' => $organizer->id])) : '—';
    }

    protected static function validityHint(MarketplacePass $pass): string
    {
        if (!$pass->valid_until) {
            return '';
        }
        $days = (int) now()->startOfDay()->diffInDays($pass->valid_until->copy()->startOfDay(), false);

        return $days < 0 ? 'expirat' : ($days === 0 ? 'expiră azi' : 'încă ' . $days . ($days === 1 ? ' zi' : ' zile'));
    }

    protected static function paymentLabel(Order $order): string
    {
        if ($order->payment_status === 'test') {
            return 'Simulată (probă)';
        }
        $method = ['card' => 'Card'][$order->meta['payment_method'] ?? ''] ?? ($order->meta['payment_method'] ?? 'Card');
        $state = ['paid' => 'plătită', 'pending' => 'în așteptare', 'failed' => 'eșuată', 'refunded' => 'rambursată'][$order->payment_status] ?? $order->payment_status;

        return trim($method . ($order->payment_processor ? ' · ' . ucfirst($order->payment_processor) : '') . ' · ' . $state . ($order->paid_at ? ' · ' . self::date($order->paid_at) : ''));
    }

    protected static function copy(string $value): string
    {
        $js = e(json_encode($value));

        return " <button type='button' title='Copiază' aria-label='Copiază'"
            . " onclick=\"navigator.clipboard.writeText({$js});this.style.opacity=.4;setTimeout(()=>this.style.opacity=1,900)\""
            . " style='display:inline-flex;vertical-align:-3px;margin-left:6px;color:#d97706;cursor:pointer;'>"
            . "<svg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke-width='1.8' stroke='currentColor' width='15' height='15'><path stroke-linecap='round' stroke-linejoin='round' d='M15.75 17.25v3.375c0 .621-.504 1.125-1.125 1.125h-9.75a1.125 1.125 0 0 1-1.125-1.125V7.875c0-.621.504-1.125 1.125-1.125H6.75a9.06 9.06 0 0 1 1.5.124m7.5 10.376h3.375c.621 0 1.125-.504 1.125-1.125V11.25c0-4.46-3.243-8.161-7.5-8.876a9.06 9.06 0 0 0-1.5-.124H9.375c-.621 0-1.125.504-1.125 1.125v3.5m7.5 10.375H9.375a1.125 1.125 0 0 1-1.125-1.125v-9.25'/></svg></button>";
    }
}
