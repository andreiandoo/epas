<?php

namespace App\Console\Commands;

use App\Models\Sanius\SaniusContract;
use App\Models\Sanius\SaniusRental;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Sterge datele create in modul Test al circuitului Sanius (is_test = 1):
 * conturi, bilete legate, inchirieri, tractari, ture, plati la intrare,
 * contracte (cu semnaturi si PDF-uri), poze de avarie si saniile de test.
 * Datele din modul Activ si comenzile nu se ating; comenzile demo se sterg din panou.
 */
class SaniusPurgeTestData extends Command
{
    protected $signature = 'sanius:purge-test {event : ID-ul evenimentului} {--force : Sterge efectiv (altfel doar numara)}';

    protected $description = 'Sterge datele de test ale circuitului Sanius pentru un eveniment';

    public function handle(): int
    {
        $eventId = (int) $this->argument('event');
        $tabIds = DB::table('sanius_tabs')->where('event_id', $eventId)->where('is_test', true)->pluck('id');
        $shiftIds = DB::table('sanius_tow_shifts')->where('event_id', $eventId)->where('is_test', true)->pluck('id');
        $rentals = SaniusRental::where('event_id', $eventId)->where('is_test', true)->get(['id', 'damage_photo_path']);
        $contracts = SaniusContract::whereIn('tab_id', $tabIds)->get(['id', 'signature_path', 'pdf_path']);

        $counts = [
            'conturi (sanius_tabs)' => $tabIds->count(),
            'bilete legate (sanius_tab_tickets)' => DB::table('sanius_tab_tickets')->whereIn('tab_id', $tabIds)->count(),
            'inchirieri (sanius_rentals)' => $rentals->count(),
            'tractari (sanius_tows)' => DB::table('sanius_tows')->where('event_id', $eventId)->where('is_test', true)->count(),
            'ture soferi (sanius_tow_shifts)' => $shiftIds->count(),
            'plati la intrare (sanius_prepaids)' => DB::table('sanius_prepaids')->whereIn('tab_id', $tabIds)->count(),
            'contracte (sanius_contracts)' => $contracts->count(),
            'sanii de test (sanius_sleds)' => DB::table('sanius_sleds')->where('event_id', $eventId)->where('is_test', true)->count(),
        ];
        $this->table(['Ce', 'Cate'], collect($counts)->map(fn ($n, $k) => [$k, $n])->values()->all());

        if (! $this->option('force')) {
            $this->info('Nu s-a sters nimic. Ruleaza din nou cu --force.');

            return self::SUCCESS;
        }

        $files = $rentals->pluck('damage_photo_path')
            ->merge($contracts->pluck('signature_path'))
            ->merge($contracts->pluck('pdf_path'))
            ->filter()->values();

        DB::transaction(function () use ($eventId, $tabIds, $shiftIds, $rentals) {
            DB::table('sanius_tows')->where('event_id', $eventId)->where('is_test', true)->delete();
            DB::table('sanius_tows')->whereIn('shift_id', $shiftIds)->delete();
            DB::table('sanius_tows')->whereIn('rental_id', $rentals->pluck('id'))->delete();
            DB::table('sanius_rentals')->whereIn('id', $rentals->pluck('id'))->delete();
            DB::table('sanius_contracts')->whereIn('tab_id', $tabIds)->delete();
            DB::table('sanius_prepaids')->whereIn('tab_id', $tabIds)->delete();
            DB::table('sanius_tab_tickets')->whereIn('tab_id', $tabIds)->delete();
            DB::table('sanius_tabs')->whereIn('id', $tabIds)->delete();
            DB::table('sanius_tow_shifts')->whereIn('id', $shiftIds)->delete();
            DB::table('sanius_sleds')->where('event_id', $eventId)->where('is_test', true)->delete();
        });

        $deleted = 0;
        foreach ($files as $path) {
            if (Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
                $deleted++;
            }
        }

        $this->info("Date de test sterse. Fisiere sterse: {$deleted}.");

        return self::SUCCESS;
    }
}
