<?php

namespace App\Console\Commands;

use App\Services\Marketplace\ForecastVariants;
use App\Services\Marketplace\SalesForecastService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Replays the month forecast for every day of past months, for the current
 * model and the candidates in ForecastVariants, and compares each with what
 * the month really made. Read-only.
 *
 * Caveat: past days are taken from today's data, so refunds/cancellations
 * made later are already reflected in them.
 */
class MarketplaceForecastBacktest extends Command
{
    protected $signature = 'marketplace:forecast-backtest
                            {--marketplace= : Marketplace client id (fără el, listează marketplace-urile)}
                            {--months=12 : Câte luni încheiate, înapoi de la --to}
                            {--to= : Ultima lună testată (Y-m), implicit luna trecută}
                            {--models=v1,v2g,v3a,v3b,v3c : Modelele comparate, separate prin virgulă (all = toate)}
                            {--detail= : Afișează tabelul pe zile pentru acest model}
                            {--tickets : Testează biletele în loc de vânzări}';

    protected $description = 'Backtest pentru predicția lunii: cât a greșit fiecare model în fiecare zi a lunilor trecute.';

    /** Days of the month shown in the detail table. */
    private const CHECKPOINTS = [1, 2, 3, 5, 7, 8, 10, 14, 21, 25];

    /** Buckets for the summary, by "as of" day. */
    private const BUCKETS = ['1-3' => [1, 3], '4-7' => [4, 7], '8-10' => [8, 10], '11-14' => [11, 14], '15-21' => [15, 21], '22+' => [22, 31]];

    private array $memo = [];

    public function handle(SalesForecastService $forecast, ForecastVariants $variants): int
    {
        if (!$this->option('marketplace')) {
            $this->table(['id', 'nume'], \App\Models\MarketplaceClient::query()->orderBy('id')->get()->map(fn ($c) => [$c->id, $c->name])->all());
            $this->line('Rulează din nou cu --marketplace=<id>.');

            return self::SUCCESS;
        }

        $tz = SalesForecastService::TZ;
        $mpId = (int) $this->option('marketplace');
        $tickets = (bool) $this->option('tickets');
        $months = max(1, (int) $this->option('months'));

        $models = $this->option('models') && $this->option('models') !== 'all'
            ? array_values(array_intersect(array_map('trim', explode(',', $this->option('models'))), array_keys(ForecastVariants::MODELS)))
            : array_keys(ForecastVariants::MODELS);
        if (!$models) {
            $this->error('Modele cunoscute: ' . implode(', ', array_keys(ForecastVariants::MODELS)));

            return self::FAILURE;
        }
        $detail = $this->option('detail');

        try {
            $last = $this->option('to')
                ? Carbon::createFromFormat('!Y-m', $this->option('to'), $tz)
                : Carbon::now($tz)->startOfMonth()->subMonth();
        } catch (\Throwable $e) {
            $this->error('--to invalid, folosește Y-m.');

            return self::FAILURE;
        }
        if ($last->copy()->endOfMonth()->gte(Carbon::now($tz)->startOfDay())) {
            $this->error('Doar luni încheiate.');

            return self::FAILURE;
        }

        $load = function (Carbon $m, bool $excl) use ($forecast, $mpId, $tickets): array {
            $key = $m->format('Y-m') . ($excl ? 'x' : 'a');

            return $this->memo[$key] ??= $tickets
                ? $forecast->dailyTickets($mpId, $m->copy(), $excl)
                : $forecast->dailySales($mpId, $m->copy(), $excl);
        };

        // Per-event sales for the v3 models: one load for the whole period
        // (6 months before the first tested month for the curve, 3 for launches).
        if (array_intersect($models, ForecastVariants::EVENT_MODELS)) {
            $t0 = microtime(true);
            $events = \App\Services\Marketplace\EventForecastModel::load(
                $mpId,
                $last->copy()->subMonths($months - 1 + 7)->startOfMonth(),
                $last->copy()->endOfMonth(),
                $tickets
            );
            $this->line('Date pe evenimente încărcate în ' . round(microtime(true) - $t0, 1) . 's.');
        }

        $bucketErr = [];   // [model][bucket][] = signed error
        $monthRows = [];   // per month, per model: early error + swing
        $detailRows = [];
        $skippedLegacy = [];

        for ($k = $months - 1; $k >= 0; $k--) {
            $monthStart = $last->copy()->subMonths($k)->startOfMonth();
            $label = $monthStart->format('Y-m');
            $current = $load($monthStart, true);
            $prev = $load($monthStart->copy()->subYear(), false);
            $actual = array_sum($current);
            $withLegacy = array_sum($load($monthStart, false));

            if ($actual <= 0 || array_sum($prev) <= 0) {
                $this->line("{$label}: fără date (lună sau anul trecut gol), sărită.");

                continue;
            }
            // Months still sold mostly on the old platform don't count:
            // this year's series leaves legacy_import out.
            $legacyShare = $withLegacy > 0 ? 1 - $actual / $withLegacy : 0;
            if ($legacyShare > 0.1) {
                $skippedLegacy[] = $label . ' (' . round($legacyShare * 100) . '% legacy)';

                continue;
            }

            // History strictly before the month (all sources: it's customer
            // behaviour, whichever platform it was sold on).
            $hist = ['recent' => [], 'recent_ly' => []];
            for ($b = 1; $b <= 3; $b++) {
                $hm = $monthStart->copy()->subMonths($b);
                $hist['recent'][] = $load($hm, false);
                $hist['recent_ly'][] = array_sum($load($hm->copy()->subYear(), false));
            }
            $hist['events'] = $events ?? null;

            $days = (int) $monthStart->daysInMonth;
            $prior = $variants->prior($monthStart, $prev, $hist);
            $priorFlat = $variants->prior($monthStart, $prev, $hist, false);
            $row = [
                $label,
                $this->fmt($actual),
                $prior ? $this->pct(($prior - $actual) / $actual) : '-',
                $priorFlat ? $this->pct(($priorFlat - $actual) / $actual) : '-',
            ];

            foreach ($models as $model) {
                $totals = [];
                for ($d = 1; $d < $days; $d++) {
                    $totals[$d] = array_sum($variants->series($model, $current, $prev, $monthStart, $d, $hist));
                    foreach (self::BUCKETS as $name => [$lo, $hi]) {
                        if ($d >= $lo && $d <= $hi) {
                            $bucketErr[$model][$name][] = ($totals[$d] - $actual) / $actual;
                        }
                    }
                }
                $early = array_map(fn ($t) => abs($t - $actual) / $actual, array_slice($totals, 0, 10));
                $firstWeek = array_slice($totals, 0, 8);
                $row[] = round(array_sum($early) / count($early) * 100) . '% · ' . round((max($firstWeek) - min($firstWeek)) / $actual * 100) . '%';

                if ($model === $detail) {
                    $dr = [$label, $this->fmt($actual), $this->fmt(array_sum($prev))];
                    foreach (self::CHECKPOINTS as $d) {
                        $dr[] = isset($totals[$d]) ? $this->pct(($totals[$d] - $actual) / $actual) : '';
                    }
                    $detailRows[] = $dr;
                }
            }
            $monthRows[] = $row;
        }

        $what = $tickets ? 'bilete' : 'vânzări';
        $this->newLine();
        $this->info("Marketplace {$mpId}, {$what}. Modele:");
        foreach ($models as $m) {
            $this->line("  {$m}: " . ForecastVariants::MODELS[$m]);
        }
        if ($skippedLegacy) {
            $this->line('Sărite (încă vândute mult pe platforma veche): ' . implode(', ', $skippedLegacy));
        }

        $this->newLine();
        $this->info('1. Eroare medie absolută (deviere medie: + peste real / − sub real), pe zile ale lunii:');
        $summary = [];
        foreach (self::BUCKETS as $name => $_) {
            $line = ["ziua {$name}"];
            foreach ($models as $model) {
                $errs = $bucketErr[$model][$name] ?? [];
                $line[] = $errs
                    ? round(array_sum(array_map('abs', $errs)) / count($errs) * 100, 1) . '% (' . $this->pct(array_sum($errs) / count($errs)) . ')'
                    : '';
            }
            $summary[] = $line;
        }
        $this->table(array_merge(['Predicție la final de'], $models), $summary);

        $this->newLine();
        $this->info('2. Pe luni: eroarea medie în zilele 1-10 · saltul din zilele 1-8 (max − min, față de real):');
        $this->table(array_merge(['Luna', 'Real', 'Plecare', 'Plecare fără sezon'], $models), $monthRows);
        $this->line('Plecare = media ultimelor 3 luni × sezonalitatea de anul trecut (v2d/v2e); fără sezon = doar media (v2f/v2g). Ambele față de real.');

        if ($detailRows) {
            $this->newLine();
            $this->info("3. Detaliu {$detail}: eroarea totalului prezis la final de zi:");
            $this->table(array_merge(['Luna', 'Real', 'An trecut'], array_map(fn ($d) => "z{$d}", self::CHECKPOINTS)), $detailRows);
        }

        return self::SUCCESS;
    }

    private function pct(float $x): string
    {
        return ($x >= 0 ? '+' : '') . round($x * 100) . '%';
    }

    private function fmt(float $x): string
    {
        return number_format($x, 0, ',', '.');
    }
}
