<?php

namespace App\Services\Recap;

use App\Models\MarketplaceCustomer;
use App\Models\Ticket;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Recap-ul anului pentru un client: din biletele lui pe comenzi plătite.
 * Întoarce date brute pentru cele patru modele de story (Povestea anului, Bonul, Afișul, Pașaportul);
 * fiecare cadru apare pe site doar dacă are date.
 */
class CustomerRecap
{
    public const PAID = ['paid', 'confirmed', 'completed'];

    private const MONTHS = ['ianuarie', 'februarie', 'martie', 'aprilie', 'mai', 'iunie', 'iulie', 'august', 'septembrie', 'octombrie', 'noiembrie', 'decembrie'];
    private const MONTHS_SHORT = ['ian', 'feb', 'mar', 'apr', 'mai', 'iun', 'iul', 'aug', 'sep', 'oct', 'nov', 'dec'];
    private const WEEKDAYS = ['duminică', 'luni', 'marți', 'miercuri', 'joi', 'vineri', 'sâmbătă'];

    // Tipurile de spectator, fără gen gramatical (decizia userului, 03.12.2026)
    public const PERSONAS = [
        'drumuri' => ['Pe drumuri', 'pentru muzică'],
        'club' => ['Suflet', 'de club'],
        'stadion' => ['Inimă', 'de stadion'],
        'primul_rand' => ['Mereu în', 'primul rând'],
        'fidel' => ['Fidelitate', 'până la bis'],
        'cortina' => ['Pasiune', 'pentru cortină'],
        'standup' => ['Râsete', 'cu bilet'],
        'curios' => ['Curiozitate', 'fără hărți'],
        'inceput' => ['Început', 'de poveste'],
        'familie' => ['Seri', 'în familie'],
    ];

    public function build(MarketplaceCustomer $customer, int $year): array
    {
        $tz = 'Europe/Bucharest';
        $now = now($tz);

        $tickets = Ticket::where(function ($q) use ($customer) {
                $q->where('current_owner_customer_id', $customer->id)
                    ->orWhere(fn ($qq) => $qq->whereNull('current_owner_customer_id')
                        ->where('marketplace_customer_id', $customer->id));
            })
            ->whereHas('order', fn ($q) => $q->whereIn('status', self::PAID)->where(fn ($s) => $s->whereNull('source')->orWhere('source', '!=', 'test_order')))
            ->with(['order', 'event.venue', 'event.marketplaceEventCategory', 'event.artists', 'order.event.venue', 'order.event.marketplaceEventCategory', 'order.event.artists'])
            ->get();

        // O intrare pe eveniment
        $events = [];
        foreach ($tickets as $t) {
            if (in_array($t->status, ['cancelled', 'refunded'], true) || $t->is_cancelled) {
                continue;
            }
            $event = $t->event ?? $t->order?->event;
            if (! $event || $event->is_cancelled) {
                continue;
            }
            $start = $this->startsAt($event, $tz);
            if (! $start || $start->year !== $year || $start->greaterThan($now)) {
                continue; // doar serile din anul ales care au avut deja loc
            }
            $key = $event->id;
            if (! isset($events[$key])) {
                $venue = $event->venue;
                $headliner = $event->artists->firstWhere('pivot.is_headliner', true) ?? $event->artists->first();
                $events[$key] = [
                    'id' => $event->id,
                    'start' => $start,
                    'hours' => $this->hours($event, $start, $tz),
                    'title' => $this->eventTitle($event),
                    'artist' => $headliner?->name,
                    'artists' => $event->artists->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'slug' => $a->slug, 'spotify_id' => $a->spotify_id, 'spotify_url' => $a->spotify_url, 'headliner' => (bool) ($a->pivot->is_headliner ?? false)])->all(),
                    'venue' => $venue ? trim((string) ($venue->getTranslation('name', 'ro') ?: $venue->getTranslation('name', 'en'))) : '',
                    'city' => trim((string) ($venue?->city ?? '')),
                    'lat' => $venue?->lat !== null ? (float) $venue->lat : null,
                    'lng' => $venue?->lng !== null ? (float) $venue->lng : null,
                    'category' => $this->label($event->marketplaceEventCategory),
                    'music' => $this->isMusic($this->label($event->marketplaceEventCategory)),
                    'tickets' => 0,
                    'seats' => [],
                    'bought' => null,
                ];
            }
            $events[$key]['tickets']++;
            $bought = $t->order?->paid_at ?? $t->order?->created_at;
            if ($bought && (! $events[$key]['bought'] || $bought->lessThan($events[$key]['bought']))) {
                $events[$key]['bought'] = $bought->copy()->setTimezone($tz);
            }
            if ($t->seat_uid || $t->seat_label || ! empty($t->meta['seat_uid'])) {
                $seat = $t->getSeatDetails();
                if ($seat && ! empty($seat['row_label'])) {
                    $events[$key]['seats'][] = $seat;
                }
            }
        }

        $list = array_values($events);
        usort($list, fn ($a, $b) => $a['start'] <=> $b['start']);
        $n = count($list);

        $first = explode(' ', trim((string) ($customer->first_name ?: $customer->name ?: '')))[0] ?? '';
        $base = [
            'year' => $year,
            'name' => $first,
            'initials' => $this->initials(trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? '')) ?: (string) $customer->name),
            'since' => (int) ($customer->created_at?->year ?? $year),
            'events' => $n,
        ];
        if ($n === 0) {
            return $base + ['empty' => true];
        }

        $tickets = array_sum(array_column($list, 'tickets'));
        $hours = (int) round(array_sum(array_column($list, 'hours')));
        $months = array_fill(0, 12, 0);
        foreach ($list as $e) {
            $months[$e['start']->month - 1]++;
        }

        // Orașe și săli
        $cities = array_values(array_unique(array_filter(array_column($list, 'city'))));
        $venueCount = [];
        foreach ($list as $e) {
            if ($e['venue'] !== '') {
                $venueCount[$e['venue']] = ($venueCount[$e['venue']] ?? 0) + 1;
            }
        }
        arsort($venueCount);
        $venues = array_keys($venueCount);
        // un singur oraș (oricare): harta orașului, nu a țării
        $mode = count($cities) > 1 ? 'ro' : 'city';
        $music = count(array_filter($list, fn ($e) => $e['music'])) * 2 >= $n;

        $stops = [];
        $places = [];
        foreach ($list as $e) {
            if ($e['lat'] === null || $e['lng'] === null) {
                continue;
            }
            $label = $mode === 'city' ? $e['venue'] : ($e['city'] ?: $e['venue']);
            $last = end($stops);
            if (! $last || $last[0] !== $label) {
                $stops[] = [$label, round($e['lat'], 4), round($e['lng'], 4)];
            }
            $places[$e['venue']] = [$e['venue'], round($e['lat'], 4), round($e['lng'], 4)];
        }
        $km = 0;
        for ($i = 1; $i < count($stops); $i++) {
            $km += $this->distance($stops[$i - 1][1], $stops[$i - 1][2], $stops[$i][1], $stops[$i][2]);
        }

        // Prima și ultima seară
        $f = $list[0];
        $l = $list[$n - 1];
        $firstOut = [
            'd' => $f['start']->day, 'm' => self::MONTHS[$f['start']->month - 1], 'mi' => $f['start']->month - 1,
            'wd' => self::WEEKDAYS[$f['start']->dayOfWeek], 'artist' => $f['artist'] ?: $f['title'],
            'venue' => trim($f['venue'] . ($f['city'] ? ', ' . $f['city'] : ''), ', '),
        ];
        $lastOut = ['artist' => $l['artist'] ?: $l['title'], 'when' => $l['start']->day . ' ' . self::MONTHS[$l['start']->month - 1], 'venue' => $l['venue']];

        // Cât de devreme / cât de spontan
        $early = null;
        $spont = null;
        foreach ($list as $e) {
            if (! $e['bought']) {
                continue;
            }
            $days = (int) floor($e['bought']->diffInDays($e['start'], false));
            $hrs = (int) floor($e['bought']->diffInHours($e['start'], false));
            if ($days >= 14 && (! $early || $days > $early['days'])) {
                $early = ['artist' => $e['artist'] ?: $e['title'], 'days' => $days];
            }
            if ($hrs >= 0 && $hrs <= 24 && (! $spont || $hrs < $spont['hours'])) {
                $spont = ['artist' => $e['artist'] ?: $e['title'], 'hours' => max(1, $hrs), 'when' => $this->dayLabel($e['start'])];
            }
        }
        $lock = $spont['when'] ?? ($early ? $this->dayLabel($list[0]['start']) : null);

        // Top artiști (după câte seri)
        $artistCount = [];
        $artistInfo = [];
        $artistMusic = [];
        $artistMonth = [];
        foreach ($list as $e) {
            foreach ($e['artists'] as $a) {
                $artistCount[$a['id']] = ($artistCount[$a['id']] ?? 0) + 1;
                $artistInfo[$a['id']] = $a;
                $artistMusic[$a['id']] = ($artistMusic[$a['id']] ?? 0) + ($e['music'] ? 1 : 0);
                $artistMonth[$a['id']] ??= self::MONTHS[$e['start']->month - 1];
            }
        }
        arsort($artistCount);
        $top = [];
        foreach (array_slice($artistCount, 0, 3, true) as $id => $cnt) {
            $a = $artistInfo[$id];
            // [nume, seri, piesă, spotify, slug, e muzică?, luna primei seri]
            $top[] = [$a['name'], $cnt, null, $a['spotify_id'] ?: $this->spotifyId($a['spotify_url']), $a['slug'], $artistMusic[$id] * 2 >= $cnt, $artistMonth[$id]];
        }

        // Clasamentul printre fanii artistului de pe locul 1 (doar dacă e sub 10% și sunt măcar 20 de fani)
        $rank = null;
        if ($top) {
            $topId = array_key_first($artistCount);
            $rank = $this->fanRank($customer->id, $topId, $year, (int) $customer->marketplace_client_id);
        }

        // Locul cel mai apropiat de scenă (doar bilete cu loc)
        $seat = null;
        foreach ($list as $e) {
            foreach ($e['seats'] as $s) {
                $row = (int) preg_replace('/\D/', '', (string) $s['row_label']);
                if ($row > 0 && (! $seat || $row < $seat['row'])) {
                    $seat = ['row' => $row, 'num' => (int) preg_replace('/\D/', '', (string) $s['seat_number']) ?: null, 'artist' => $e['artist'] ?: $e['title'], 'venue' => $e['venue']];
                }
            }
        }

        // Geamănul de concert: alt client cu cele mai multe seri comune (minim 3)
        $twin = $n >= 3 ? $this->twin($customer->id, array_column($list, 'id')) : null;

        // Tipul de spectator
        $personaKey = $this->persona($list, $cities, $artistCount, $seat);
        $traits = $this->traits($list, $music);
        $persona = self::PERSONAS[$personaKey];
        if ($personaKey === 'drumuri' && ! $music) {
            $persona = ['Pe drumuri', 'după spectacole'];
        }

        // Pentru bon, bilete, afiș
        $receipt = array_map(function ($e) {
            $seat = $e['seats'][0] ?? null;
            $where = $seat ? 'R' . $seat['row_label'] . ' L' . $seat['seat_number'] : 'acces general';
            return [$e['start']->format('d.m'), $e['artist'] ?: $e['title'], trim($e['venue'] . ', ' . $where, ', ')];
        }, $list);
        $stubs = array_map(fn ($e) => [$e['artist'] ?: $e['title'], $e['start']->day . ' ' . self::MONTHS_SHORT[$e['start']->month - 1] . ($e['city'] ? ', ' . $e['city'] : '')], $list);
        $names = array_map(fn ($id) => $artistInfo[$id]['name'], array_keys($artistCount));
        foreach ($list as $e) {
            if (! $e['artists']) {
                $names[] = $e['title'];
            }
        }
        $names = array_values(array_unique($names));
        $lineup = [array_slice($names, 0, 1), array_slice($names, 1, 2), array_slice($names, 3, 4), array_slice($names, 7, 6)];

        return $base + [
            'tickets' => $tickets,
            'hours' => max(1, $hours),
            'months' => $months,
            'mode' => $mode,
            'city' => $cities[0] ?? '',
            'music' => $music,
            'km' => (int) round($km),
            'stops' => $stops,
            'places' => array_values($places),
            'cities' => $cities,
            'venues' => $venues,
            'first' => $firstOut,
            'last' => $lastOut,
            'early' => $early,
            'spont' => $spont,
            'lock' => $lock,
            'top' => $top,
            'rank' => $rank,
            'seat' => $seat,
            'persona_key' => $personaKey,
            'persona' => $persona,
            'traits' => $traits,
            'receipt' => $receipt,
            'stubs' => $stubs,
            'lineup' => $lineup,
            'taste' => null,
            'twin' => $twin,
        ];
    }

    private function startsAt($event, string $tz): ?Carbon
    {
        $date = $event->start_date;
        if (! $date) {
            return null;
        }
        $day = Carbon::parse($date)->format('Y-m-d');
        $time = match ($event->duration_mode) {
            'range' => $event->range_start_time,
            'multi_day' => $event->multi_slots[0]['start_time'] ?? null,
            default => $event->start_time,
        };

        return Carbon::parse($day . ' ' . ($time ?: '20:00'), $tz);
    }

    private function hours($event, Carbon $start, string $tz): float
    {
        $end = null;
        try {
            $end = $event->getEffectiveEndDatetime(true);
        } catch (\Throwable $e) {
        }
        if ($end && $end->greaterThan($start)) {
            $h = $start->diffInMinutes($end) / 60;
            if ($h > 0 && $h <= 10) {
                return $h;
            }
        }

        return 2.5; // durata obișnuită a unei seri, când nu avem ora de final
    }

    private function eventTitle($event): string
    {
        $t = $event->name ?? $event->title;
        if (is_array($t)) {
            $t = $t['ro'] ?? $t['en'] ?? reset($t);
        }

        return trim((string) $t);
    }

    private function label($model): string
    {
        if (! $model) {
            return '';
        }
        $v = method_exists($model, 'getTranslation') ? ($model->getTranslation('name', 'ro') ?: $model->getTranslation('name', 'en')) : $model->name;
        if (is_array($v)) {
            $v = $v['ro'] ?? $v['en'] ?? reset($v);
        }

        return trim((string) $v);
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $ini = '';
        foreach (array_slice($parts, 0, 2) as $p) {
            $ini .= mb_strtoupper(mb_substr($p, 0, 1));
        }

        return $ini ?: '?';
    }

    private function fold(string $s): string
    {
        return strtolower(\Illuminate\Support\Str::ascii($s));
    }

    private function dayLabel(Carbon $d): string
    {
        return self::WEEKDAYS[$d->dayOfWeek] . ', ' . $d->day . ' ' . self::MONTHS[$d->month - 1];
    }

    private function spotifyId(?string $url): ?string
    {
        if ($url && preg_match('~artist[/:]([A-Za-z0-9]{22})~', $url, $m)) {
            return $m[1];
        }

        return null;
    }

    private function distance(float $la1, float $lo1, float $la2, float $lo2): float
    {
        $r = 6371;
        $dLa = deg2rad($la2 - $la1);
        $dLo = deg2rad($lo2 - $lo1);
        $a = sin($dLa / 2) ** 2 + cos(deg2rad($la1)) * cos(deg2rad($la2)) * sin($dLo / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }

    /** Câte seri distincte are fiecare client la evenimentele date (bilete pe comenzi plătite). */
    private function ownersByEvents(array $eventIds, ?int $exclude = null): array
    {
        if (! $eventIds) {
            return [];
        }
        $rows = DB::table('tickets')
            ->leftJoin('ticket_types', 'ticket_types.id', '=', 'tickets.ticket_type_id')
            ->join('orders', 'orders.id', '=', 'tickets.order_id')
            ->whereIn('orders.status', self::PAID)
            ->where(fn ($q) => $q->whereNull('tickets.status')->orWhereNotIn('tickets.status', ['cancelled', 'refunded']))
            ->where(fn ($q) => $q->whereIn('tickets.event_id', $eventIds)->orWhereIn('ticket_types.event_id', $eventIds))
            // PostgreSQL does not accept a select alias in HAVING, so the null check is on the expression itself
            ->whereRaw('COALESCE(tickets.current_owner_customer_id, tickets.marketplace_customer_id) IS NOT NULL')
            ->selectRaw('COALESCE(tickets.current_owner_customer_id, tickets.marketplace_customer_id) as owner, COUNT(DISTINCT COALESCE(tickets.event_id, ticket_types.event_id)) as cnt')
            ->groupBy('owner')
            ->get();
        $out = [];
        foreach ($rows as $r) {
            if ($exclude !== null && (int) $r->owner === $exclude) {
                continue;
            }
            $out[(int) $r->owner] = (int) $r->cnt;
        }

        return $out;
    }

    private function twin(int $customerId, array $eventIds): ?array
    {
        try {
            $others = $this->ownersByEvents($eventIds, $customerId);
            $max = $others ? max($others) : 0;

            return $max >= 3 ? ['shared' => $max] : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    private function fanRank(int $customerId, int $artistId, int $year, int $clientId): ?string
    {
        try {
            $ids = DB::table('event_artist')->join('events', 'events.id', '=', 'event_artist.event_id')
                ->where('event_artist.artist_id', $artistId)
                ->when($clientId, fn ($q) => $q->where('events.marketplace_client_id', $clientId))
                ->pluck('events.id')->all();
            $all = $this->ownersByEvents($ids);
            if (count($all) < 20 || ! isset($all[$customerId])) {
                return null;
            }
            $mine = $all[$customerId];
            $better = count(array_filter($all, fn ($c) => $c > $mine));
            $pct = max(1, (int) ceil(($better + 1) / count($all) * 100));

            return $pct <= 10 ? $pct . '%' : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    private function persona(array $list, array $cities, array $artistCount, ?array $seat): string
    {
        $n = count($list);
        if ($n === 1) {
            return 'inceput';
        }
        $cat = fn (string $needle) => count(array_filter($list, fn ($e) => str_contains($this->fold($e['category']), $needle)));
        if ($cat('copii') + $cat('famil') >= max(2, $n / 2)) {
            return 'familie';
        }
        if ($cat('teatru') + $cat('opera') + $cat('balet') >= max(2, $n / 2)) {
            return 'cortina';
        }
        if ($cat('stand') + $cat('comedie') >= max(2, $n / 2)) {
            return 'standup';
        }
        if (count($cities) >= 3) {
            return 'drumuri';
        }
        if ($artistCount && max($artistCount) >= 3) {
            return 'fidel';
        }
        if ($seat && $seat['row'] <= 3) {
            return 'primul_rand';
        }
        if ($cat('festival') >= 2) {
            return 'stadion';
        }
        $cats = count(array_unique(array_filter(array_column($list, 'category'))));
        if ($cats >= 4) {
            return 'curios';
        }

        return 'club';
    }

    // Concert, festival, club: doar acolo vorbim de muzică și piese. Teatru, stand-up, copii etc. rămân „spectacol”.
    private function isMusic(string $category): bool
    {
        return (bool) preg_match('/concert|muzic|festival|club|party|petrec|rock|jazz|hip.?hop|\brap\b|metal|electron|techno|\bdj\b|folk|simfon|recital|music/', $this->fold($category));
    }

    private function traits(array $list, bool $music = true): array
    {
        $out = [];
        $cats = array_count_values(array_filter(array_map(fn ($e) => mb_strtolower($e['category']), $list)));
        arsort($cats);
        if ($cats) {
            $out[] = (string) array_key_first($cats);
        }
        $avg = array_sum(array_column($list, 'tickets')) / max(1, count($list));
        $out[] = $avg >= 1.6 ? 'mereu cu cineva drag' : ($music ? 'eu și muzica' : 'eu și scena');
        $days = array_count_values(array_map(fn ($e) => $e['start']->dayOfWeek, $list));
        arsort($days);
        $d = array_key_first($days);
        $out[] = 'mai ales ' . ['duminica', 'lunea', 'marțea', 'miercurea', 'joia', 'vinerea', 'sâmbăta'][$d];

        return array_values(array_unique(array_filter($out)));
    }
}
