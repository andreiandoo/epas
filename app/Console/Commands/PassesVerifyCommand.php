<?php

namespace App\Console\Commands;

use App\Models\MarketplacePass;
use App\Models\MarketplacePassRedemption;
use App\Models\Ticket;
use App\Models\TicketType;
use Illuminate\Console\Command;

/**
 * Verifică dacă abonamentele, rezervările, biletele și stocul se potrivesc.
 * Doar citește.
 */
class PassesVerifyCommand extends Command
{
    protected $signature = 'passes:verify {--organizer= : doar un organizator}';

    protected $description = 'Verifică soldurile abonamentelor față de rezervări, bilete și stoc';

    public function handle(): int
    {
        $problems = [];
        $passes = MarketplacePass::when($this->option('organizer'), fn ($q, $id) => $q->where('marketplace_organizer_id', $id))->get();
        $typeIds = [];
        $reservations = 0;

        foreach ($passes as $pass) {
            $active = MarketplacePassRedemption::where('pass_id', $pass->id)->whereNull('cancelled_at')->get();
            $used = (int) $active->sum('quantity');
            $remaining = round((float) $pass->amount_paid - (float) $active->sum('value'), 2);

            if ($used !== $pass->entries_used) {
                $problems[] = "{$pass->code}: intrări folosite {$pass->entries_used}, dar rezervările active însumează {$used}";
            }
            if ($used > $pass->entries_total) {
                $problems[] = "{$pass->code}: rezervate {$used} din {$pass->entries_total}";
            }
            if (abs($remaining - (float) $pass->amount_remaining) > 0.004) {
                $problems[] = "{$pass->code}: sold {$pass->amount_remaining}, ar trebui {$remaining}";
            }

            foreach (MarketplacePassRedemption::where('pass_id', $pass->id)->get() as $r) {
                $reservations++;
                $tickets = Ticket::where('order_id', $r->order_id)->get(['id', 'status', 'ticket_type_id']);
                $live = $tickets->whereIn('status', ['valid', 'used', 'pending']);
                $typeIds = array_merge($typeIds, $tickets->pluck('ticket_type_id')->all());

                if (!$r->cancelled_at && $live->count() !== $r->quantity) {
                    $problems[] = "{$pass->code}: rezervarea {$r->id} are {$live->count()} bilete valabile în loc de {$r->quantity}";
                }
                if ($r->cancelled_at && $live->count() > 0) {
                    $problems[] = "{$pass->code}: rezervarea anulată {$r->id} are încă {$live->count()} bilete valabile";
                }
            }
        }

        foreach (TicketType::whereIn('id', array_unique($typeIds))->get() as $type) {
            // comenzile de test din previzualizare nu scad stocul, deci nu le numărăm
            $sold = Ticket::where('ticket_type_id', $type->id)->whereIn('status', ['valid', 'used'])
                ->whereDoesntHave('order', fn ($q) => $q->where('source', 'test_order'))
                ->count();
            if ($type->quota_total !== null && $type->quota_total >= 0 && (int) $type->quota_sold < $sold) {
                $problems[] = "Tip bilet #{$type->id}: stoc vândut {$type->quota_sold}, dar există {$sold} bilete";
            }
        }

        $this->line("Abonamente: {$passes->count()} · rezervări: {$reservations}");
        if ($problems === []) {
            $this->info('Totul se potrivește.');

            return self::SUCCESS;
        }
        foreach ($problems as $problem) {
            $this->error($problem);
        }

        return self::FAILURE;
    }
}
