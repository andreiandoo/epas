<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\MarketplaceOrganizer;
use App\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Comenzile marketplace fără organizator (importul vechi, coșurile cu mai multe
 * evenimente de dinainte de fix): dacă toate biletele sunt la evenimentele unui
 * singur organizator, comanda primește organizatorul. Așa apare în panoul lui.
 * Soldul nu se schimbă, el e calculat pe evenimente.
 *
 * Implicit doar arată; scrie doar cu --apply și salvează lotul pentru --revert.
 */
class OrdersBackfillOrganizer extends Command
{
    protected $signature = 'orders:backfill-organizer
        {--client= : Doar acest marketplace}
        {--source= : Doar această sursă (ex. legacy_import, marketplace)}
        {--with-event : Pune și event_id când comanda are un singur eveniment}
        {--apply : Scrie în DB}
        {--revert= : Anulează un lot (calea fișierului JSON salvat la --apply)}';

    protected $description = 'Completează marketplace_organizer_id pe comenzile fără organizator, din evenimentele biletelor.';

    public function handle(): int
    {
        if ($file = $this->option('revert')) {
            return $this->revert($file);
        }

        $apply = (bool) $this->option('apply');
        $withEvent = (bool) $this->option('with-event');

        $query = Order::query()
            ->whereNull('marketplace_organizer_id')
            ->whereNotNull('marketplace_client_id')
            ->when($this->option('client'), fn ($q, $c) => $q->where('marketplace_client_id', (int) $c))
            ->when($this->option('source'), fn ($q, $s) => $q->where('source', $s))
            ->with(['tickets:id,order_id,ticket_type_id,event_id,marketplace_event_id', 'tickets.ticketType:id,event_id']);

        $stats = ['fara_eveniment' => 0, 'mai_multi_organizatori' => 0, 'eveniment_fara_organizator' => 0, 'de_completat' => 0];
        $bySource = [];
        $byOrganizer = [];
        $changes = [];
        $eventOrgCache = [];

        $query->chunkById(500, function ($orders) use (&$stats, &$bySource, &$byOrganizer, &$changes, &$eventOrgCache, $withEvent) {
            $eventIds = $orders->flatMap(fn ($o) => $o->tickets->map(fn ($t) => $t->ticketType?->event_id ?? $t->event_id ?? $t->marketplace_event_id))
                ->filter()->unique()->diff(array_keys($eventOrgCache));
            if ($eventIds->isNotEmpty()) {
                Event::whereIn('id', $eventIds)->get(['id', 'marketplace_organizer_id', 'marketplace_client_id'])
                    ->each(function ($e) use (&$eventOrgCache) {
                        $eventOrgCache[$e->id] = [(int) $e->marketplace_organizer_id, (int) $e->marketplace_client_id];
                    });
            }

            foreach ($orders as $order) {
                $events = $order->tickets->map(fn ($t) => $t->ticketType?->event_id ?? $t->event_id ?? $t->marketplace_event_id)
                    ->filter()->unique()->values();
                if ($events->isEmpty()) {
                    $stats['fara_eveniment']++;
                    continue;
                }

                // organizatorul evenimentului, doar dacă e din același marketplace ca și comanda
                $orgs = $events->map(function ($id) use ($eventOrgCache, $order) {
                    [$org, $client] = $eventOrgCache[$id] ?? [0, 0];

                    return $client === (int) $order->marketplace_client_id ? $org : 0;
                })->unique()->values();

                if ($orgs->count() > 1) {
                    $stats['mai_multi_organizatori']++;
                    continue;
                }
                if ((int) $orgs->first() === 0) {
                    $stats['eveniment_fara_organizator']++;
                    continue;
                }

                $orgId = (int) $orgs->first();
                $setEvent = $withEvent && $events->count() === 1 && ! $order->event_id;
                $changes[] = [
                    'id' => $order->id,
                    'organizer_id' => $orgId,
                    'event_id' => $setEvent ? (int) $events->first() : null,
                ];
                $stats['de_completat']++;
                $src = $order->source ?? 'null';
                $bySource[$src] = ($bySource[$src] ?? 0) + 1;
                $byOrganizer[$orgId] = ($byOrganizer[$orgId] ?? 0) + 1;
            }
        });

        $this->table(['Situație', 'Comenzi'], collect($stats)->map(fn ($v, $k) => [$k, $v])->values()->all());
        $this->table(['Sursă', 'De completat'], collect($bySource)->map(fn ($v, $k) => [$k, $v])->values()->all());

        arsort($byOrganizer);
        $names = MarketplaceOrganizer::whereIn('id', array_keys($byOrganizer))->pluck('name', 'id');
        $this->table(['Organizator', 'Comenzi'], collect($byOrganizer)->take(30)
            ->map(fn ($v, $k) => ['#' . $k . ' ' . ($names[$k] ?? '?'), $v])->values()->all());
        if (count($byOrganizer) > 30) {
            $this->line('... încă ' . (count($byOrganizer) - 30) . ' organizatori');
        }

        if (! $apply) {
            $this->warn('Doar analiză. Rulează cu --apply ca să scrie.');

            return self::SUCCESS;
        }
        if (empty($changes)) {
            $this->info('Nimic de completat.');

            return self::SUCCESS;
        }

        $path = 'backfill-order-organizer/' . now()->format('Ymd-His') . '.json';
        Storage::disk('local')->put($path, json_encode($changes));

        // update direct, fără observere: nu vrem notificări de vânzare, CAPI sau
        // tranzacții pentru comenzi vechi
        DB::transaction(function () use ($changes) {
            foreach (array_chunk($changes, 500) as $chunk) {
                foreach ($chunk as $c) {
                    $data = ['marketplace_organizer_id' => $c['organizer_id']];
                    if ($c['event_id']) {
                        $data['event_id'] = $c['event_id'];
                    }
                    DB::table('orders')->where('id', $c['id'])->whereNull('marketplace_organizer_id')->update($data);
                }
            }
        });

        $this->refreshOrganizers(array_keys($byOrganizer));

        $this->info('Completate: ' . count($changes) . ' comenzi. Lot: ' . Storage::disk('local')->path($path));
        $this->line('Anulare: php artisan orders:backfill-organizer --revert=' . Storage::disk('local')->path($path));

        return self::SUCCESS;
    }

    protected function revert(string $file): int
    {
        if (! is_file($file)) {
            $this->error('Nu găsesc fișierul ' . $file);

            return self::FAILURE;
        }
        $changes = json_decode((string) file_get_contents($file), true) ?: [];

        DB::transaction(function () use ($changes) {
            foreach ($changes as $c) {
                $data = ['marketplace_organizer_id' => null];
                if (! empty($c['event_id'])) {
                    $data['event_id'] = null;
                }
                DB::table('orders')->where('id', $c['id'])->where('marketplace_organizer_id', $c['organizer_id'])->update($data);
            }
        });

        $this->refreshOrganizers(collect($changes)->pluck('organizer_id')->unique()->all());
        $this->info('Readuse: ' . count($changes) . ' comenzi.');

        return self::SUCCESS;
    }

    /** Statisticile din cache ale organizatorilor (bilete vândute, încasări). */
    protected function refreshOrganizers(array $ids): void
    {
        MarketplaceOrganizer::whereIn('id', $ids)->each(function ($org) {
            try {
                $org->updateStats();
                \App\Support\Marketplace\OrganizerStatsCache::forget($org->id);
            } catch (\Throwable $e) {
                $this->warn("Statistici #{$org->id}: " . $e->getMessage());
            }
        });
    }
}
