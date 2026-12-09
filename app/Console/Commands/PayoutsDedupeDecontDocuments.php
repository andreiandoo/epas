<?php

namespace App\Console\Commands;

use App\Models\OrganizerDocument;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Deconturi acoperite integral din avans, create din panou înainte de 97ef25055:
 * au rămas cu două PDF-uri (unul de la finalizarea automată, fără rambursări,
 * și unul generat după). Îl păstrăm pe ultimul, pe cel complet.
 * Implicit doar listează; șterge doar cu --apply.
 */
class PayoutsDedupeDecontDocuments extends Command
{
    protected $signature = 'payouts:dedupe-decont-documents
        {--payout= : Doar acest decont (id)}
        {--apply : Șterge PDF-urile vechi (rândul + fișierul)}';

    protected $description = 'Deconturi cu mai multe PDF-uri: păstrează ultimul generat, șterge restul.';

    public function handle(): int
    {
        $payoutIds = OrganizerDocument::where('document_type', 'decont')
            ->whereNotNull('marketplace_payout_id')
            ->when($this->option('payout'), fn ($q, $id) => $q->where('marketplace_payout_id', (int) $id))
            ->groupBy('marketplace_payout_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('marketplace_payout_id');

        if ($payoutIds->isEmpty()) {
            $this->info('Niciun decont cu PDF dublat.');

            return self::SUCCESS;
        }

        $apply = (bool) $this->option('apply');
        $rows = [];
        $deleted = 0;

        foreach ($payoutIds as $payoutId) {
            $docs = OrganizerDocument::where('marketplace_payout_id', $payoutId)
                ->where('document_type', 'decont')
                ->orderByDesc('id')
                ->get();

            $keep = $docs->first();

            foreach ($docs->slice(1) as $old) {
                $rows[] = [$payoutId, $old->event_id, $old->id, $old->created_at, $old->file_path, $keep->id, $keep->file_path];

                if (! $apply) {
                    continue;
                }

                if ($old->file_path && $old->file_path !== $keep->file_path) {
                    Storage::disk('public')->delete($old->file_path);
                }
                $old->delete();
                $deleted++;
            }
        }

        $this->table(['Decont', 'Eveniment', 'PDF vechi (id)', 'Creat', 'Fișier vechi', 'Păstrat (id)', 'Fișier păstrat'], $rows);

        if ($apply) {
            $this->info("Șterse: {$deleted} PDF-uri vechi.");
        } else {
            $this->warn(count($rows) . ' PDF-uri vechi de șters. Rulează cu --apply ca să le ștergi.');
        }

        return self::SUCCESS;
    }
}
