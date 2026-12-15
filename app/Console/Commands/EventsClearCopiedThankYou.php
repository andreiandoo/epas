<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Mesajul de mulțumire copiat la „Duplică evenimentul” (până la 3beeef130):
 * copia afișa pe pagina de mulțumire data/locul evenimentului sursă.
 * În DB nu rămâne nicio urmă a duplicării, așa că se caută evenimentele care au
 * EXACT același mesaj ca un eveniment mai vechi din același marketplace.
 * Cel mai vechi din grup rămâne neatins; celelalte sunt copii.
 *
 * Implicit doar arată; scrie doar cu --apply și salvează lotul pentru --revert.
 */
class EventsClearCopiedThankYou extends Command
{
    protected $signature = 'events:clear-copied-thank-you
        {--client= : Doar acest marketplace}
        {--ids= : Doar aceste evenimente (copii), separate prin virgulă}
        {--all : Și evenimentele trecute (implicit doar cele care nu s-au terminat)}
        {--apply : Golește mesajul pe copii}
        {--revert= : Anulează un lot (calea fișierului JSON salvat la --apply)}';

    protected $description = 'Golește mesajul de mulțumire pe evenimentele care îl au identic cu un eveniment mai vechi (copiat la duplicare).';

    public function handle(): int
    {
        if ($file = $this->option('revert')) {
            return $this->revert($file);
        }

        $onlyIds = array_filter(array_map('intval', explode(',', (string) $this->option('ids'))));
        $today = now()->toDateString();

        $rows = DB::table('events')
            ->whereNotNull('thank_you_message')
            ->when($this->option('client'), fn ($q, $c) => $q->where('marketplace_client_id', (int) $c))
            ->orderBy('id')
            ->get(['id', 'marketplace_client_id', 'marketplace_organizer_id', 'title', 'thank_you_message',
                'event_date', 'range_end_date', 'multi_slots']);

        $groups = [];
        foreach ($rows as $row) {
            $msg = json_decode((string) $row->thank_you_message, true);
            if (!is_array($msg)) {
                continue;
            }
            $msg = array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : $v, $msg), fn ($v) => $v !== '' && $v !== null);
            if (!$msg || trim(strip_tags(implode(' ', array_filter($msg, 'is_string')))) === '') {
                continue;
            }
            ksort($msg);
            $key = $row->marketplace_client_id . '|' . md5(json_encode($msg, JSON_UNESCAPED_UNICODE));
            $groups[$key][] = $row;
        }

        $toClear = [];
        foreach ($groups as $group) {
            if (count($group) < 2) {
                continue;
            }
            $source = array_shift($group); // cel mai vechi (id mic) = originalul
            $copies = array_values(array_filter($group, function ($e) use ($onlyIds, $today) {
                if ($onlyIds && !in_array((int) $e->id, $onlyIds, true)) {
                    return false;
                }
                return $this->option('all') || $this->lastDate($e) === null || $this->lastDate($e) >= $today;
            }));
            if (!$copies) {
                continue;
            }

            $msg = json_decode($source->thank_you_message, true);
            $text = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($msg['ro'] ?? reset($msg)))));
            $this->line('');
            $this->info('Mesaj: ' . mb_substr($text, 0, 140));
            $this->line('  sursa  #' . $source->id . ' ' . $this->title($source) . ' (org ' . ($source->marketplace_organizer_id ?? '-') . ')');
            foreach ($copies as $c) {
                $this->line('  copie  #' . $c->id . ' ' . $this->title($c) . ' (org ' . ($c->marketplace_organizer_id ?? '-') . ', ' . ($this->lastDate($c) ?? 'fără dată') . ')');
                $toClear[] = $c;
            }
        }

        $this->line('');
        if (!$toClear) {
            $this->info('Nicio copie găsită.');
            return self::SUCCESS;
        }

        $this->info(count($toClear) . ' evenimente cu mesajul copiat.');
        if (!$this->option('apply')) {
            $this->comment('Doar previzualizare. Rulează cu --apply (eventual --ids=...) ca să golești mesajul pe copii.');
            return self::SUCCESS;
        }

        $batch = array_map(fn ($e) => ['id' => (int) $e->id, 'thank_you_message' => $e->thank_you_message], $toClear);
        $path = 'maintenance/clear-copied-thank-you-' . now()->format('Ymd-His') . '.json';
        Storage::disk('local')->put($path, json_encode($batch, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        DB::table('events')->whereIn('id', array_column($batch, 'id'))->update(['thank_you_message' => null]);

        $this->info('Golit pe ' . count($batch) . ' evenimente. Lot salvat: ' . Storage::disk('local')->path($path));
        $this->comment('Anulare: php artisan events:clear-copied-thank-you --revert=' . Storage::disk('local')->path($path));

        return self::SUCCESS;
    }

    private function revert(string $file): int
    {
        if (!is_file($file)) {
            $this->error('Fișier inexistent: ' . $file);
            return self::FAILURE;
        }
        $batch = json_decode((string) file_get_contents($file), true) ?: [];
        foreach ($batch as $row) {
            DB::table('events')->where('id', (int) $row['id'])->update(['thank_you_message' => $row['thank_you_message']]);
        }
        $this->info('Mesaj restaurat pe ' . count($batch) . ' evenimente.');

        return self::SUCCESS;
    }

    private function title(object $e): string
    {
        $t = json_decode((string) $e->title, true);
        $t = is_array($t) ? ($t['ro'] ?? reset($t)) : $e->title;

        return mb_substr(trim((string) $t), 0, 70);
    }

    /** Ultima zi a evenimentului (Y-m-d) sau null dacă nu are dată. */
    private function lastDate(object $e): ?string
    {
        $dates = array_filter([$e->event_date, $e->range_end_date]);
        $slots = json_decode((string) $e->multi_slots, true);
        if (is_array($slots)) {
            foreach ($slots as $s) {
                if (!empty($s['date'])) {
                    $dates[] = $s['date'];
                }
            }
        }
        if (!$dates) {
            return null;
        }

        return substr((string) max(array_map(fn ($d) => substr((string) $d, 0, 10), $dates)), 0, 10);
    }
}
