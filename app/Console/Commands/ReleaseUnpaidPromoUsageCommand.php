<?php

namespace App\Console\Commands;

use App\Models\Order;
use Illuminate\Console\Command;

/**
 * Promo code uses taken by orders that were never paid (expired / failed / cancelled before
 * Order::releasePromoUsage existed). Gives them back so the usage limits count paid orders only.
 */
class ReleaseUnpaidPromoUsageCommand extends Command
{
    protected $signature = 'orders:release-unpaid-promo-usage {--apply : Write the change (default is a dry run)}';

    protected $description = 'Give back promo code uses held by orders that were never paid';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');

        $query = Order::whereIn('status', ['expired', 'failed', 'cancelled'])
            ->whereNotIn('payment_status', ['paid', 'refunded', 'partially_refunded'])
            ->whereNull('paid_at')
            ->whereNotNull('meta->promo_code->code')
            ->whereNull('meta->promo_released_at');

        $byCode = [];
        $count = 0;
        foreach ($query->cursor() as $order) {
            $promo = $order->meta['promo_code'] ?? [];
            $key = ($promo['source'] ?? '?') . ':' . ($promo['code'] ?? '?');
            $byCode[$key] = ($byCode[$key] ?? 0) + 1;
            $count++;
            if ($apply) {
                $order->releasePromoUsage();
            }
        }

        arsort($byCode);
        $this->info(($apply ? 'Released' : 'Would release') . " promo use on {$count} unpaid orders.");
        foreach (array_slice($byCode, 0, 30, true) as $code => $n) {
            $this->line("  {$code}: {$n}");
        }
        if (!$apply) {
            $this->comment('Dry run. Add --apply to write.');
        }

        return self::SUCCESS;
    }
}
