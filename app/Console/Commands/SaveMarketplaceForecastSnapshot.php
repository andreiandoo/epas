<?php

namespace App\Console\Commands;

use App\Models\MarketplaceClient;
use App\Models\MarketplaceForecastSnapshot;
use App\Services\Marketplace\SalesForecastService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Saves the month forecast as it stood at the end of a day, for every model in
 * SalesForecastService::SNAPSHOT_MODELS. Scheduled every night for yesterday;
 * --from/--to fills past days from today's data (flagged backfilled).
 */
class SaveMarketplaceForecastSnapshot extends Command
{
    protected $signature = 'marketplace:forecast-snapshot
                            {--date= : Ziua închisă (Y-m-d), implicit ieri}
                            {--from= : Început interval (Y-m-d), pentru completare retroactivă}
                            {--to= : Sfârșit interval (Y-m-d), implicit ieri}
                            {--marketplace= : Doar acest marketplace client id}
                            {--force : Rescrie snapshot-urile existente}';

    protected $description = 'Salvează predicția lunii la finalul zilei (ce a prezis modelul atunci).';

    public function handle(SalesForecastService $forecast): int
    {
        $tz = SalesForecastService::TZ;
        $yesterday = Carbon::now($tz)->subDay()->startOfDay();

        try {
            if ($this->option('from')) {
                $from = Carbon::createFromFormat('!Y-m-d', $this->option('from'), $tz);
                $to = $this->option('to') ? Carbon::createFromFormat('!Y-m-d', $this->option('to'), $tz) : $yesterday->copy();
            } else {
                $from = $this->option('date') ? Carbon::createFromFormat('!Y-m-d', $this->option('date'), $tz) : $yesterday->copy();
                $to = $from->copy();
            }
        } catch (\Throwable $e) {
            $this->error('Dată invalidă, folosește Y-m-d.');

            return self::FAILURE;
        }

        if ($to->gt($yesterday)) {
            $this->error('Se pot salva doar zile închise (cel târziu ieri).');

            return self::FAILURE;
        }
        if ($from->gt($to)) {
            $this->error('--from e după --to.');

            return self::FAILURE;
        }

        $clients = MarketplaceClient::query()
            ->when($this->option('marketplace'), fn ($q, $id) => $q->whereKey($id))
            ->get();

        $saved = 0;
        $skipped = 0;
        foreach ($clients as $client) {
            $series = [];
            for ($date = $from->copy(); $date->lte($to); $date->addDay()) {
                $ym = $date->format('Y-m');
                $monthStart = $date->copy()->startOfMonth();
                $day = (int) $date->day;

                foreach (SalesForecastService::SNAPSHOT_MODELS as $model) {
                    $exists = MarketplaceForecastSnapshot::where('marketplace_client_id', $client->id)
                        ->where('as_of_date', $date->toDateString())
                        ->where('model', $model)
                        ->exists();
                    if ($exists && !$this->option('force')) {
                        $skipped++;

                        continue;
                    }

                    if (!isset($series[$ym])) {
                        $prevStart = $monthStart->copy()->subYear();
                        $series[$ym] = [
                            'sales' => $forecast->dailySales($client->id, $monthStart),
                            'tickets' => $forecast->dailyTickets($client->id, $monthStart),
                            'prev_sales' => $forecast->dailySales($client->id, $prevStart, excludeLegacy: false),
                            'prev_tickets' => $forecast->dailyTickets($client->id, $prevStart, excludeLegacy: false),
                            'hist_sales' => $forecast->history($client->id, $monthStart),
                            'hist_tickets' => $forecast->history($client->id, $monthStart, tickets: true),
                        ];
                    }
                    $s = $series[$ym];

                    $mtdSales = array_sum(array_slice($s['sales'], 0, $day));
                    $mtdTickets = array_sum(array_slice($s['tickets'], 0, $day));
                    // Nothing sold now or last year: no forecast worth keeping.
                    if ($mtdSales <= 0 && array_sum($s['prev_sales']) <= 0) {
                        continue;
                    }

                    $salesSeries = $forecast->seriesAsOf($model, $s['sales'], $s['prev_sales'], $monthStart, $day, $s['hist_sales']);
                    $ticketsSeries = $forecast->seriesAsOf($model, $s['tickets'], $s['prev_tickets'], $monthStart, $day, $s['hist_tickets']);

                    MarketplaceForecastSnapshot::updateOrCreate(
                        [
                            'marketplace_client_id' => $client->id,
                            'as_of_date' => $date->toDateString(),
                            'model' => $model,
                        ],
                        [
                            'month' => $ym,
                            'as_of_day' => $day,
                            'predicted_sales' => round(array_sum($salesSeries), 2),
                            'predicted_tickets' => (int) round(array_sum($ticketsSeries)),
                            'mtd_sales' => round($mtdSales, 2),
                            'mtd_tickets' => (int) $mtdTickets,
                            'sales_series' => array_map(fn ($v) => round((float) $v, 2), $salesSeries),
                            'tickets_series' => array_map(fn ($v) => (int) round((float) $v), $ticketsSeries),
                            'backfilled' => $date->lt($yesterday),
                        ]
                    );
                    $saved++;
                }
            }
        }

        $this->info("Salvate: {$saved}, existente sărite: {$skipped}.");

        return self::SUCCESS;
    }
}
