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
        if ($this->option('customer')) {
            return $this->sendOne($year, (int) $this->option('customer'));
        }
        $q = RecapSnapshot::query()->where('year', $year)->where('marketplace_client_id', (int) $this->option('client'))
            ->whereNull('unsubscribed_at')
            ->whereHas('customer', function ($c) {
                $c->whereNotNull('email')->where(fn ($s) => $s->whereNull('email_suppressed')->orWhere('email_suppressed', false));
                if (! $this->option('toti')) {
                    $c->where('accepts_marketing', true);
                }
            });

        $q->whereNull('emailed_at');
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

    /** Test pe un singur client: trimite oricum (fără filtrul de marketing) și spune clar de ce nu, dacă nu se poate. */
    private function sendOne(int $year, int $customerId): int
    {
        $snap = RecapSnapshot::where('year', $year)->where('marketplace_customer_id', $customerId)->first();
        if (! $snap) {
            $this->warn("Clientul {$customerId} nu are recap pregătit pentru {$year}. Rulează: php artisan recap:prepare {$year} --customer={$customerId}");
            $this->line('Dacă și după asta lipsește, clientul nu are bilete plătite la evenimente deja încheiate în ' . $year . '.');

            return self::FAILURE;
        }
        $c = $snap->customer;
        if (! $c || ! $c->email) {
            $this->warn('Clientul nu are adresă de email.');

            return self::FAILURE;
        }
        $this->line("{$c->email}: {$snap->events} seri, acord marketing " . ($c->accepts_marketing ? 'da' : 'nu') . ($c->email_suppressed ? ', adresă blocată (bounce/spam)' : ''));
        if ($c->email_suppressed) {
            $this->warn('Adresa e blocată, nu trimit.');

            return self::FAILURE;
        }
        $snap->forceFill(['emailed_at' => null, 'unsubscribed_at' => null])->save();
        SendRecapEmailJob::dispatchSync($snap->id);
        $this->info('Trimis acum. Linkul: ' . rtrim((string) $snap->marketplaceClient?->domain, '/') . '/recapul-meu/' . $snap->token);

        return self::SUCCESS;
    }
}
