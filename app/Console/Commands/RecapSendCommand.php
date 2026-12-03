<?php

namespace App\Console\Commands;

use App\Jobs\SendRecapEmailJob;
use App\Models\RecapSnapshot;
use Illuminate\Console\Command;

/**
 * Trimite emailul „Ți-am făcut un cadou: recap-ul tău”, în tranșe, pe coadă.
 *   php artisan recap:send 2026 --dry-run              doar numără
 *   php artisan recap:send 2026 --customer=123          un singur email, de test (merge și dacă a mai primit)
 *   php artisan recap:send 2026 --per-minute=200        ritmul de trimitere
 *   --toti: trimite și clienților fără acord de marketing (doar după confirmarea avocatului)
 */
class RecapSendCommand extends Command
{
    protected $signature = 'recap:send {year? : anul} {--client=1} {--customer= : un singur client, test} {--per-minute=200 : emailuri pe minut} {--limit= : maxim câte emailuri} {--toti : include și clienții fără acord de marketing} {--dry-run : doar numără}';

    protected $description = 'Trimite emailul cu recap-ul anului (pe coadă, în tranșe)';

    public function handle(): int
    {
        $year = (int) ($this->argument('year') ?: now('Europe/Bucharest')->year);
        $q = RecapSnapshot::query()->where('year', $year)->where('marketplace_client_id', (int) $this->option('client'))
            ->whereNull('unsubscribed_at')
            ->whereHas('customer', function ($c) {
                $c->whereNotNull('email')->where(fn ($s) => $s->whereNull('email_suppressed')->orWhere('email_suppressed', false));
                if (! $this->option('toti')) {
                    $c->where('accepts_marketing', true);
                }
            });

        if ($this->option('customer')) {
            $q->where('marketplace_customer_id', (int) $this->option('customer'))->update(['emailed_at' => null]);
        } else {
            $q->whereNull('emailed_at');
        }
        if ($this->option('limit')) {
            $q->limit((int) $this->option('limit'));
        }

        $ids = $q->orderBy('id')->pluck('id')->all();
        $this->info(count($ids) . ' emailuri de trimis' . ($this->option('toti') ? ' (inclusiv fără acord de marketing)' : ' (doar cu acord de marketing)'));
        if ($this->option('dry-run') || ! $ids) {
            return self::SUCCESS;
        }

        $perMinute = max(1, (int) $this->option('per-minute'));
        foreach ($ids as $i => $id) {
            SendRecapEmailJob::dispatch($id)->delay(now()->addSeconds((int) floor($i / $perMinute) * 60));
        }
        $minutes = (int) ceil(count($ids) / $perMinute);
        $this->info("Puse pe coadă; trimiterea durează în jur de {$minutes} minute.");

        return self::SUCCESS;
    }
}
