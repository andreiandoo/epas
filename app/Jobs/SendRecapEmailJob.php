<?php

namespace App\Jobs;

use App\Models\RecapSnapshot;
use App\Services\Recap\RecapEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

// Un email de recap; trimis în tranșe de comanda recap:send
class SendRecapEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [60, 300];

    public function __construct(public int $snapshotId) {}

    public function handle(RecapEmail $mail): void
    {
        $snap = RecapSnapshot::with(['customer', 'marketplaceClient'])->find($this->snapshotId);
        if (! $snap || $snap->emailed_at || $snap->unsubscribed_at || $snap->customer?->email_suppressed) {
            return;
        }
        $mail->send($snap);
        $snap->forceFill(['emailed_at' => now()])->save();
    }
}
