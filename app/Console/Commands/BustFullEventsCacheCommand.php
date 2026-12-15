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
 * sau o recapătă (rambursare). Altfel pagina arăta biletele disponibile până
 * la ~2,5 ore. quota_sold crește pe multe căi, prin update direct, așa că
 * comparăm starea o dată pe minut în loc să ascultăm vânzările.
 */
class BustFullEventsCacheCommand extends Command
{
    protected $signature = 'events:bust-full-cache {--dry-run : Arată ce s-ar goli, fără să trimită nimic}';

    protected $description = 'Golește cache-ul AmBilet pentru evenimentele care tocmai și-au atins (sau recăpătat) capacitatea generală';

    private const STATE_KEY = 'events:general_quota_full_ids';

    public function handle(AmbiletCacheBuster $buster): int
    {
        $poolSold = DB::table('ticket_types')
            ->select('event_id', DB::raw('SUM(COALESCE(quota_sold, 0)) AS sold'))
            ->where('is_independent_stock', false)
            ->groupBy('event_id');

        // Doar evenimente publicate, viitoare (sau fără dată fixă).
        $fullIds = DB::table('events')
            ->joinSub($poolSold, 'pool', 'pool.event_id', '=', 'events.id')
            ->whereNotNull('events.general_quota')
            ->where('events.is_published', true)
            ->whereColumn('pool.sold', '>=', 'events.general_quota')
            ->where(function ($q) {
                $q->whereRaw('COALESCE(events.range_end_date, events.event_date) >= CURRENT_DATE')
                    ->orWhereRaw('COALESCE(events.range_end_date, events.event_date) IS NULL');
            })
            ->pluck('events.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $previous = Cache::get(self::STATE_KEY);
        $previous = is_array($previous) ? $previous : [];

        // Tocmai umplute + tocmai eliberate (rambursare, mărire capacitate).
        $changed = array_values(array_unique(array_merge(
            array_diff($fullIds, $previous),
            array_diff($previous, $fullIds)
        )));

        if ($this->option('dry-run')) {
            $this->info('Pline acum: ' . count($fullIds) . '; de golit: ' . (implode(', ', $changed) ?: '-'));

            return self::SUCCESS;
        }

        foreach (Event::whereIn('id', $changed)->get() as $event) {
            $buster->bustEvent($event);
        }

        Cache::forever(self::STATE_KEY, $fullIds);

        if ($changed) {
            Log::info('events:bust-full-cache golit cache AmBilet', ['event_ids' => $changed]);
        }

        return self::SUCCESS;
    }
}
