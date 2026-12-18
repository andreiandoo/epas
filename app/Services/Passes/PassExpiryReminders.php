<?php

namespace App\Services\Passes;

use App\Http\Controllers\Api\MarketplaceClient\BaseController;
use App\Models\MarketplaceClient;
use App\Models\MarketplacePass;
use App\Support\MarketplaceTz;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Reamintiri înainte de expirare, pentru abonamentele cu intrări nefolosite:
 * cu 30 de zile și cu 7 zile înainte. Fiecare pleacă o singură dată (meta.reminders).
 */
class PassExpiryReminders
{
    public const DAYS = [30, 7];

    /** @return array<int, array{pass_id: int, days: int, email: string}> */
    public static function run(?Carbon $today = null, bool $apply = false): array
    {
        $today = ($today ?? Carbon::now(MarketplaceTz::DEFAULT_TIMEZONE))->copy()->startOfDay();
        $out = [];

        MarketplacePass::where('status', 'active')
            ->whereDate('valid_until', '>=', $today->toDateString())
            ->whereDate('valid_until', '<=', $today->copy()->addDays(max(self::DAYS))->toDateString())
            ->whereColumn('entries_used', '<', 'entries_total')
            ->with('order:id,customer_email,customer_name,marketplace_customer_id')
            ->orderBy('id')
            ->chunkById(200, function ($passes) use (&$out, $today, $apply) {
                foreach ($passes as $pass) {
                    if (!empty($pass->meta['test'])) {
                        continue;
                    }
                    $days = (int) $today->diffInDays(Carbon::parse($pass->valid_until->toDateString(), $today->getTimezone()), false);
                    $due = self::due($pass, $days);
                    if ($due === null) {
                        continue;
                    }
                    $email = $pass->order?->customer_email ?: $pass->customer?->email;
                    if (!$email) {
                        continue;
                    }

                    $out[] = ['pass_id' => (int) $pass->id, 'days' => $days, 'email' => $email];
                    if (!$apply) {
                        continue;
                    }

                    try {
                        self::send($pass, $email, $days);
                    } catch (\Throwable $e) {
                        Log::error('Pass expiry reminder failed', ['pass_id' => $pass->id, 'error' => $e->getMessage()]);
                        continue;
                    }

                    // pragurile trecute se marchează toate: după cel de 7 zile nu mai pleacă și cel de 30
                    $meta = $pass->meta ?? [];
                    $meta['reminders'] = array_values(array_unique(array_merge(
                        $meta['reminders'] ?? [],
                        array_values(array_filter(self::DAYS, fn ($d) => $d >= $due))
                    )));
                    $pass->update(['meta' => $meta]);
                }
            });

        return $out;
    }

    /** Pragul de trimis azi, sau null dacă nu e cazul. */
    public static function due(MarketplacePass $pass, int $daysLeft): ?int
    {
        $sent = $pass->meta['reminders'] ?? [];
        $due = null;
        foreach (self::DAYS as $d) {
            if ($daysLeft <= $d && !in_array($d, $sent, true)) {
                $due = $d; // cel mai mic prag atins
            }
        }

        return $due;
    }

    protected static function send(MarketplacePass $pass, string $email, int $daysLeft): void
    {
        $marketplace = MarketplaceClient::find($pass->marketplace_client_id);
        if (!$marketplace) {
            return;
        }

        $name = $pass->order?->customer_name
            ?: trim(($pass->customer?->first_name ?? '') . ' ' . ($pass->customer?->last_name ?? ''))
            ?: 'Client';
        $left = $pass->entriesRemaining();
        $until = $pass->valid_until->format('d.m.Y');
        $when = $daysLeft <= 0 ? 'astăzi' : ($daysLeft === 1 ? 'mâine' : 'în ' . $daysLeft . ' zile');

        $domain = rtrim((string) $marketplace->domain, '/');
        if ($domain !== '' && !str_starts_with($domain, 'http')) {
            $domain = 'https://' . $domain;
        }

        $html = '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px">'
            . '<h1 style="font-size:20px;color:#1e293b">Abonamentul tău expiră ' . e($when) . '</h1>'
            . '<p style="font-size:15px;color:#475569">Salut ' . e($name) . ', mai ai <b>' . $left . ($left === 1 ? ' intrare' : ' intrări')
            . '</b> pe abonamentul <b>' . e($pass->name) . '</b> (' . e($pass->code) . '), valabil până la ' . e($until) . '.</p>'
            . '<p style="font-size:15px;color:#475569">Rezervă-ți locurile la spectacolele incluse înainte să expire. Intrările nefolosite până atunci se pierd.</p>'
            . '<p style="margin:20px 0"><a href="' . e($domain . '/cont/abonamente') . '" style="background:#A51C30;color:#fff;text-decoration:none;padding:12px 24px;border-radius:8px;font-weight:600">Rezervă din abonament</a></p>'
            . '<p style="font-size:13px;color:#94a3b8">' . e($marketplace->name) . '</p>'
            . '</div>';

        BaseController::sendViaMarketplace($marketplace, $email, $name, 'Abonamentul tău expiră ' . $when . ': ' . $left . ($left === 1 ? ' intrare rămasă' : ' intrări rămase'), $html, [
            'marketplace_customer_id' => $pass->marketplace_customer_id,
            'order_id'                => $pass->order_id,
            'template_slug'           => 'pass_expiry_reminder',
        ]);
    }
}
