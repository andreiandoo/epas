<?php

namespace App\Console\Commands;

use App\Models\MarketplaceCustomer;
use App\Models\RecapSnapshot;
use App\Services\Recap\CustomerRecap;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Calculează dinainte recap-ul fiecărui client cu seri în anul dat (pentru emailul de final de an).
 *   php artisan recap:prepare 2026 --client=1            toți clienții cu bilete
 *   php artisan recap:prepare 2026 --client=1 --customer=123   doar unul (test)
 * Rulat din nou, actualizează datele dar păstrează linkul (tokenul) fiecăruia.
 */
class RecapPrepareCommand extends Command
{
    protected $signature = 'recap:prepare {year? : anul (implicit anul curent)} {--client=1 : marketplace client id} {--customer= : un singur client, pentru test}';

    protected $description = 'Calculează recap-ul anului pentru toți clienții cu bilete (pentru emailul de final de an)';

    public function handle(CustomerRecap $recap): int
    {
        $year = (int) ($this->argument('year') ?: now('Europe/Bucharest')->year);
        $client = (int) $this->option('client');

        $ids = $this->option('customer')
            ? [(int) $this->option('customer')]
            : DB::table('tickets')
                ->join('orders', 'orders.id', '=', 'tickets.order_id')
                ->where('orders.marketplace_client_id', $client)
                ->whereIn('orders.status', CustomerRecap::PAID)
                ->whereYear('orders.created_at', '>=', $year - 1)
                ->selectRaw('DISTINCT COALESCE(tickets.current_owner_customer_id, tickets.marketplace_customer_id) as id')
                ->pluck('id')->filter()->map(fn ($v) => (int) $v)->all();

        $this->info(count($ids) . ' clienți de verificat pentru ' . $year);
        $bar = $this->output->createProgressBar(count($ids));
        $made = 0;
        $empty = 0;
        foreach (array_chunk($ids, 200) as $chunk) {
            foreach (MarketplaceCustomer::whereIn('id', $chunk)->where('marketplace_client_id', $client)->get() as $customer) {
                try {
                    $data = $recap->build($customer, $year);
                } catch (\Throwable $e) {
                    report($e);
                    $bar->advance();
                    continue;
                }
                if (! empty($data['empty']) || empty($data['events'])) {
                    $empty++;
                    $bar->advance();
                    continue;
                }
                $snap = RecapSnapshot::firstOrNew(['marketplace_customer_id' => $customer->id, 'year' => $year]);
                $snap->fill([
                    'marketplace_client_id' => $client,
                    'token' => $snap->token ?: Str::lower(Str::random(24)),
                    'payload' => $data,
                    'events' => (int) $data['events'],
                ])->save();
                $made++;
                $bar->advance();
            }
        }
        $bar->finish();
        $this->newLine();
        $this->info("Gata: {$made} recap-uri pregătite, {$empty} clienți fără seri în {$year}.");

        return self::SUCCESS;
    }
}
