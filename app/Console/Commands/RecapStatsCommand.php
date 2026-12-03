<?php

namespace App\Console\Commands;

use App\Models\RecapShare;
use App\Models\RecapSnapshot;
use Illuminate\Console\Command;

// Raportul campaniei de recap: pregătite, trimise, deschise, distribuite, vizualizări ale linkurilor publice
class RecapStatsCommand extends Command
{
    protected $signature = 'recap:stats {year?} {--client=1}';

    protected $description = 'Raportul recap-ului anului: emailuri trimise, deschise, distribuiri';

    public function handle(): int
    {
        $year = (int) ($this->argument('year') ?: now('Europe/Bucharest')->year);
        $client = (int) $this->option('client');
        $s = RecapSnapshot::where('year', $year)->where('marketplace_client_id', $client);
        $sh = RecapShare::where('year', $year)->where('marketplace_client_id', $client);
        $this->table(['Ce', 'Câte'], [
            ['Recap-uri pregătite', (clone $s)->count()],
            ['Emailuri trimise', (clone $s)->whereNotNull('emailed_at')->count()],
            ['Deschise (linkul din email)', (clone $s)->whereNotNull('opened_at')->count()],
            ['Dezabonări', (clone $s)->whereNotNull('unsubscribed_at')->count()],
            ['Linkuri publice create', (clone $sh)->count()],
            ['Clienți care au distribuit', (clone $sh)->distinct('marketplace_customer_id')->count('marketplace_customer_id')],
            ['Vizualizări pe linkurile publice', (int) (clone $sh)->sum('views')],
        ]);
        $this->line('Pe modele: ' . (clone $sh)->selectRaw('model, count(*) c')->groupBy('model')->pluck('c', 'model')->map(fn ($c, $m) => "$m=$c")->implode(', '));

        return self::SUCCESS;
    }
}
