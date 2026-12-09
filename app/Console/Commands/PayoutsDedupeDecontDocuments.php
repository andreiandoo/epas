<?php

namespace App\Console\Commands;

use App\Models\MarketplacePayout;
use App\Models\OrganizerDocument;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * PDF-uri de decont care nu mai trebuie să apară:
 *  - dubluri: deconturi acoperite integral din avans, create din panou înainte
 *    de 97ef25055, cu două PDF-uri; îl păstrăm pe ultimul, pe cel complet;
 *  - orfane: PDF-ul unui decont care a fost șters între timp.
 * Implicit doar listează; șterge doar cu --apply.
 */
class PayoutsDedupeDecontDocuments extends Command
{
    protected $signature = 'payouts:dedupe-decont-documents
        {--payout= : Doar acest decont (id)}
        {--apply : Șterge PDF-urile (rândul + fișierul)}';

    protected $description = 'Deconturi cu mai multe PDF-uri sau șterse: păstrează ultimul PDF, șterge restul și PDF-urile deconturilor șterse.';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $only = $this->option('payout') ? (int) $this->option('payout') : null;

        $deleted = $this->duplicates($only, $apply) + $this->orphans($only, $apply);

        if ($apply) {
            $this->info("Șterse: {$deleted} PDF-uri.");
        } elseif ($deleted > 0) {
            $this->warn("{$deleted} PDF-uri de șters. Rulează cu --apply ca să le ștergi.");
        }

        return self::SUCCESS;
    }

    private function duplicates(?int $only, bool $apply): int
    {
        $payoutIds = OrganizerDocument::where('document_type', 'decont')
            ->whereNotNull('marketplace_payout_id')
            ->when($only, fn ($q) => $q->where('marketplace_payout_id', $only))
            ->groupBy('marketplace_payout_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('marketplace_payout_id');

        $rows = [];
        foreach ($payoutIds as $payoutId) {
            $docs = OrganizerDocument::where('marketplace_payout_id', $payoutId)
                ->where('document_type', 'decont')
                ->orderByDesc('id')
                ->get();
            $keep = $docs->first();

            foreach ($docs->slice(1) as $old) {
                $rows[] = [$payoutId, $old->event_id, $old->id, $old->created_at, $old->file_path, $keep->id, $keep->file_path];
                if ($apply) {
                    $this->remove($old, $keep->file_path);
                }
            }
        }

        $this->line('Dubluri:');
        $rows
            ? $this->table(['Decont', 'Eveniment', 'PDF vechi (id)', 'Creat', 'Fișier vechi', 'Păstrat (id)', 'Fișier păstrat'], $rows)
            : $this->info('  niciun decont cu PDF dublat.');

        return count($rows);
    }

    private function orphans(?int $only, bool $apply): int
    {
        $docs = OrganizerDocument::where('document_type', 'decont')
            ->whereNotNull('marketplace_payout_id')
            ->when($only, fn ($q) => $q->where('marketplace_payout_id', $only))
            ->get();

        $payouts = MarketplacePayout::withTrashed()
            ->whereIn('id', $docs->pluck('marketplace_payout_id')->unique()->all())
            ->get()
            ->keyBy('id');

        $rows = [];
        foreach ($docs as $doc) {
            $payout = $payouts->get($doc->marketplace_payout_id);
            if ($payout && ! $payout->trashed()) {
                continue;
            }

            $state = $payout ? 'șters ' . $payout->deleted_at : 'nu mai există';
            $rows[] = [$doc->marketplace_payout_id, $state, $doc->event_id, $doc->id, $doc->created_at, $doc->file_path];
            if ($apply) {
                $this->remove($doc, null);
            }
        }

        $this->line('PDF-uri ale deconturilor șterse:');
        $rows
            ? $this->table(['Decont', 'Stare decont', 'Eveniment', 'PDF (id)', 'Creat', 'Fișier'], $rows)
            : $this->info('  niciunul.');

        return count($rows);
    }

    private function remove(OrganizerDocument $doc, ?string $keepPath): void
    {
        if ($doc->file_path && $doc->file_path !== $keepPath) {
            Storage::disk('public')->delete($doc->file_path);
        }
        $doc->delete();
    }
}
