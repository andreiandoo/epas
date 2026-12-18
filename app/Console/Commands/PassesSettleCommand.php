<?php

namespace App\Console\Commands;

use App\Services\Passes\PassSettlements;
use App\Support\MarketplaceTz;
use Carbon\Carbon;
use Illuminate\Console\Command;

/** Rândurile de decontare pentru abonamente: consum la spectacolele trecute și expirări. */
class PassesSettleCommand extends Command
{
    protected $signature = 'passes:settle
        {--apply : scrie rândurile; fără el doar arată ce ar face}
        {--date= : ziua de referință (Y-m-d), implicit azi}';

    protected $description = 'Decontarea abonamentelor la consum și la expirare';

    public function handle(): int
    {
        $today = $this->option('date')
            ? Carbon::parse((string) $this->option('date'), MarketplaceTz::DEFAULT_TIMEZONE)
            : null;
        $apply = (bool) $this->option('apply');

        $res = PassSettlements::run($today, $apply);

        $rows = array_merge($res['consumption'], $res['expiry']);
        if ($rows) {
            $this->table(
                ['Tip', 'Abonament', 'Spectacol', 'Organizator', 'Intrări', 'Brut', 'Comision', 'Net'],
                array_map(fn ($r) => [
                    $r['type'] === 'expiry' ? 'expirare' : 'consum', $r['pass_id'], $r['event_id'] ?? '-',
                    $r['marketplace_organizer_id'], $r['entries'], $r['gross'], $r['commission'], $r['net'],
                ], $rows)
            );
        }
        foreach ($res['skipped'] as $line) {
            $this->warn($line);
        }

        $this->info(sprintf(
            '%s: %d consum, %d expirări.',
            $apply ? 'Scris' : 'Previzualizare',
            count($res['consumption']),
            count($res['expiry'])
        ));

        return self::SUCCESS;
    }
}
