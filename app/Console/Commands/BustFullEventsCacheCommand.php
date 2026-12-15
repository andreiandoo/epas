<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Services\Cache\AmbiletCacheBuster;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Golește cache-ul AmBilet când un eveniment își atinge capacitatea generală
 * sau un tip de bilet își epuizează stocul, și invers (rambursare). Altfel pagina arăta biletele disponibile până
 * la ~2,5 ore. quota_sold crește pe multe căi, prin update direct, așa că
 * comparăm starea o dată pe minut în loc să ascultăm vânzările.
 */
class BustFullEventsCacheCommand extends Command
{
    protected $signature = 'events:bust-full-cache {--dry-run : Arată ce s-ar goli, fără să trimită nimic}';

    protected $description = 'Golește cache-ul AmBilet pentru evenimentele pline sau cu tipuri de bilete epuizate, când starea se schimbă';

    private const STATE_KEY = 'events:general_quota_full_ids';

    private const TYPES_STATE_KEY = 'events:sold_out_ticket_type_ids';

    public function handle(AmbiletCacheBuster $buster): int
    {
        $upcoming = function ($q) {
            $q->whereRaw('COALESCE(events.range_end_date, events.event_date) >= CURRENT_DATE')
                ->orWhereRaw('COALESCE(events.range_end_date, events.event_date) IS NULL');
        };

        $poolSold = DB::table('ticket_types')
            ->select('event_id', DB::raw('SUM(COALESCE(quota_sold, 0)) AS sold'))
            ->where('is_independent_stock', false)
            ->groupBy('event_id');

        // Evenimente cu capacitatea generală atinsă (publicate, viitoare sau fără dată fixă)
        $fullIds = DB::table('events')
            ->joinSub($poolSold, 'pool', 'pool.event_id', '=', 'events.id')
            ->whereNotNull('events.general_quota')
            ->where('events.is_published', true)
            ->whereColumn('pool.sold', '>=', 'events.general_quota')
            ->where($upcoming)
            ->pluck('events.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // Tipuri de bilete afișate pe site cu stocul propriu epuizat.
        // quota_total 0 (ex. invitații) și nelimitat (-1) nu intră.
        $soldOutTypes = DB::table('ticket_types')
            ->join('events', 'events.id', '=', 'ticket_types.event_id')
            ->where('events.is_published', true)
            ->where($upcoming)
            ->where('ticket_types.status', 'active')
            ->where(fn ($q) => $q->where('ticket_types.is_entry_ticket', false)->orWhereNull('ticket_types.is_entry_ticket'))
            ->where('ticket_types.quota_total', '>', 0)
            ->whereRaw('COALESCE(ticket_types.quota_sold, 0) >= ticket_types.quota_total')
            ->pluck('ticket_types.event_id', 'ticket_types.id')
            ->map(fn ($eventId) => (int) $eventId)
            ->all();

        $prevFull = $this->previous(self::STATE_KEY);
        $prevTypes = $this->previous(self::TYPES_STATE_KEY);

        // Tocmai umplute + tocmai eliberate (rambursare, capacitate/stoc mărit).
        $changed = array_merge(
            array_diff($fullIds, $prevFull),
            array_diff($prevFull, $fullIds),
            array_values(array_diff_key($soldOutTypes, $prevTypes)),
            array_values(array_diff_key($prevTypes, $soldOutTypes)),
        );
        $changed = array_values(array_unique(array_map('intval', $changed)));

        if ($this->option('dry-run')) {
            $this->info('Pline acum: ' . count($fullIds)
                . '; tipuri epuizate: ' . count($soldOutTypes)
                . '; evenimente de golit: ' . (implode(', ', $changed) ?: '-'));

            return self::SUCCESS;
        }

        if ($changed) {
            $buster->bustEvents(Event::whereIn('id', $changed)->get());
        }

        Cache::forever(self::STATE_KEY, $fullIds);
        Cache::forever(self::TYPES_STATE_KEY, $soldOutTypes);

        if ($changed) {
            Log::info('events:bust-full-cache golit cache AmBilet', ['event_ids' => $changed]);
        }

        return self::SUCCESS;
    }

    private function previous(string $key): array
    {
        $value = Cache::get($key);

        return is_array($value) ? $value : [];
    }
}
