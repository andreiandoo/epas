<?php

namespace App\Console\Commands;

use App\Services\Marketplace\SalesForecastService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Replays the month forecast for every day of past months and compares it to
 * what the month really made. Read-only.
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
                            {--tickets : Testează biletele în loc de vânzări}';

    protected $description = 'Backtest pentru predicția lunii: cât a greșit modelul în fiecare zi a lunilor trecute.';

    /** Days of the month shown in the per-month table. */
    private const CHECKPOINTS = [1, 2, 3, 5, 7, 8, 10, 14, 21, 25];

    /** Buckets for the summary, by "as of" day. */
    private const BUCKETS = ['1-3' => [1, 3], '4-7' => [4, 7], '8-10' => [8, 10], '11-14' => [11, 14], '15-21' => [15, 21], '22+' => [22, 31]];

    public function handle(SalesForecastService $forecast): int
    {
        $tz = SalesForecastService::TZ;
        if (!$this->option('marketplace')) {
            $this->table(['id', 'nume'], \App\Models\MarketplaceClient::query()->orderBy('id')->get()->map(fn ($c) => [$c->id, $c->name])->all());
            $this->line('Rulează din nou cu --marketplace=<id>.');

            return self::SUCCESS;
        }
        $mpId = (int) $this->option('marketplace');
        $tickets = (bool) $this->option('tickets');
        $months = max(1, (int) $this->option('months'));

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

        $load = fn (Carbon $m, bool $excl) => $tickets
            ? $forecast->dailyTickets($mpId, $m, $excl)
            : $forecast->dailySales($mpId, $m, $excl);

        $rows = [];
        $bucketErr = [];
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
            $isLegacy = $legacyShare > 0.1;
            if ($isLegacy) {
                $skippedLegacy[] = $label . ' (' . round($legacyShare * 100) . '% legacy)';
            }

            $days = (int) $monthStart->daysInMonth;
            $totals = [];
            for ($d = 1; $d < $days; $d++) {
                $totals[$d] = array_sum($forecast->predictAsOf($current, $prev, $monthStart, $d));
                if (!$isLegacy) {
                    foreach (self::BUCKETS as $name => [$lo, $hi]) {
                        if ($d >= $lo && $d <= $hi) {
                            $bucketErr[$name][] = ($totals[$d] - $actual) / $actual;
                        }
                    }
                }
            }

            $firstWeek = array_slice($totals, 0, 8);
            $row = [
                $label . ($isLegacy ? '*' : ''),
                $this->fmt($actual),
                $this->fmt(array_sum($prev)),
            ];
            foreach (self::CHECKPOINTS as $d) {
                $row[] = isset($totals[$d]) ? $this->pct(($totals[$d] - $actual) / $actual) : '';
            }
            $row[] = round((max($firstWeek) - min($firstWeek)) / $actual * 100) . '%';
            $rows[] = $row;
        }

        $what = $tickets ? 'bilete' : 'vânzări (RON)';
        $this->newLine();
        $this->info("Marketplace {$mpId}, model " . SalesForecastService::MODEL . ", {$what}. Eroarea totalului prezis față de real, la final de zi:");
        $this->table(
            array_merge(['Luna', 'Real', 'An trecut'], array_map(fn ($d) => "z{$d}", self::CHECKPOINTS), ['Salt z1-8']),
            $rows
        );
        $this->line('Salt z1-8 = diferența dintre cea mai mare și cea mai mică predicție din primele 8 zile, raportată la real.');
        if ($skippedLegacy) {
            $this->line('* lună încă vândută mult pe platforma veche, scoasă din sumar: ' . implode(', ', $skippedLegacy));
        }

        $summary = [];
        foreach (self::BUCKETS as $name => $_) {
            $errs = $bucketErr[$name] ?? [];
            if (!$errs) {
                continue;
            }
            $abs = array_map('abs', $errs);
            sort($abs);
            $summary[] = [
                "ziua {$name}",
                count($errs),
                round(array_sum($abs) / count($abs) * 100, 1) . '%',
                $this->pct(array_sum($errs) / count($errs)),
                round($abs[(int) floor(0.9 * (count($abs) - 1))] * 100, 1) . '%',
            ];
        }
        $this->newLine();
        $this->info('Sumar pe zile ale lunii:');
        $this->table(['Predicție la final de', 'Observații', 'Eroare medie (abs)', 'Deviere medie (+ peste / − sub)', 'Eroare P90'], $summary);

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
