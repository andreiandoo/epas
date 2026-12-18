<?php

namespace App\Console\Commands;

use App\Services\Passes\PassExpiryReminders;
use App\Support\MarketplaceTz;
use Carbon\Carbon;
use Illuminate\Console\Command;

/** Reamintiri pentru abonamentele care expiră cu intrări nefolosite. */
class PassesRemindCommand extends Command
{
    protected $signature = 'passes:remind
        {--apply : trimite emailurile; fără el doar arată cui ar pleca}
        {--date= : ziua de referință (Y-m-d), implicit azi}';

    protected $description = 'Reamintiri înainte de expirarea abonamentelor (30 și 7 zile)';

    public function handle(): int
    {
        $today = $this->option('date')
            ? Carbon::parse((string) $this->option('date'), MarketplaceTz::DEFAULT_TIMEZONE)
            : null;
        $apply = (bool) $this->option('apply');

        $rows = PassExpiryReminders::run($today, $apply);
        if ($rows) {
            $this->table(['Abonament', 'Zile rămase', 'Email'], array_map(fn ($r) => [$r['pass_id'], $r['days'], $r['email']], $rows));
        }
        $this->info(sprintf('%s: %d reamintiri.', $apply ? 'Trimis' : 'Previzualizare', count($rows)));

        return self::SUCCESS;
    }
}
