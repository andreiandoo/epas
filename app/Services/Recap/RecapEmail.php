<?php

namespace App\Services\Recap;

use App\Http\Controllers\Api\MarketplaceClient\BaseController;
use App\Models\RecapSnapshot;

/**
 * Emailul de final de an: „Ți-am făcut un cadou: recap-ul tău”.
 * Linkul privat duce la /recapul-meu/{token}: omul îl vede înainte să decidă dacă îl distribuie.
 */
class RecapEmail
{
    public function send(RecapSnapshot $snap): void
    {
        $client = $snap->marketplaceClient;
        $customer = $snap->customer;
        if (! $client || ! $customer || ! $customer->email) {
            return;
        }
        $domain = $this->domain($client);
        $url = $domain . '/recapul-meu/' . $snap->token;
        $d = $snap->payload ?? [];
        $name = trim((string) ($d['name'] ?? ''));
        $events = (int) ($d['events'] ?? 0);
        $year = (int) $snap->year;
        $seri = $events === 1 ? 'o seară' : $events . ($events >= 20 ? ' de' : '') . ' seri';

        $subject = ($name !== '' ? $name . ', ' : '') . "{$seri} în {$year}. Ți-am făcut un cadou.";
        $html = $this->html($domain, $url, $name, $seri, $year, $d);

        BaseController::sendViaMarketplace($client, $customer->email, $name ?: $customer->email, $subject, $html, [
            'template_slug' => 'recap_year',
            'marketplace_customer_id' => $customer->id,
        ]);
    }

    private function html(string $domain, string $url, string $name, string $seri, int $year, array $d): string
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $logo = str_contains($domain, 'ambilet.ro') ? $domain . '/assets/images/ambilet-logo-email.png' : null;
        $top = $d['top'][0][0] ?? null;
        $lines = array_filter([
            $seri . ' pe scenă',
            ! empty($d['hours']) ? $d['hours'] . ' ore de muzică live' : null,
            $top ? 'artistul tău al anului: ' . $top : null,
            ! empty($d['cities']) && count($d['cities']) > 1 ? count($d['cities']) . ' orașe' : null,
        ]);

        return '<!doctype html><html lang="ro"><body style="margin:0;background:#F1F3F7;font-family:Arial,Helvetica,sans-serif;color:#1E293B">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F1F3F7;padding:24px 12px"><tr><td align="center">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:16px;overflow:hidden">'
            . '<tr><td style="padding:22px 28px;border-bottom:1px solid #E2E8F0">' . ($logo ? '<img src="' . $e($logo) . '" alt="AmBilet" height="36" style="display:block">' : '<b>AmBilet</b>') . '</td></tr>'
            . '<tr><td style="padding:32px 28px 8px;background:#8B1728;color:#ffffff">'
            . '<div style="font-size:12px;font-weight:bold;letter-spacing:2px;text-transform:uppercase;opacity:.8">Recap ' . $year . '</div>'
            . '<h1 style="margin:10px 0 8px;font-size:30px;line-height:1.15">' . ($name !== '' ? $e($name) . ', ' : '') . $e($seri) . ' în ' . $year . '.</h1>'
            . '<p style="margin:0 0 26px;font-size:16px;line-height:1.5;opacity:.9">Ți-am făcut un cadou: povestea anului tău pe scenă, animată, cu muzică.</p></td></tr>'
            . '<tr><td style="padding:24px 28px 8px"><ul style="margin:0;padding:0 0 0 18px;font-size:15px;line-height:1.8">'
            . implode('', array_map(fn ($l) => '<li>' . $e($l) . '</li>', $lines)) . '</ul></td></tr>'
            . '<tr><td style="padding:18px 28px 8px"><a href="' . $e($url) . '" style="display:inline-block;background:#A51C30;color:#ffffff;text-decoration:none;font-weight:bold;font-size:16px;padding:14px 26px;border-radius:12px">Vezi recap-ul tău</a></td></tr>'
            . '<tr><td style="padding:12px 28px 26px;font-size:14px;line-height:1.5;color:#64748B">Îl vezi doar tu. Alegi cum arată și decizi dacă îl pui pe story sau îl trimiți pe WhatsApp.</td></tr>'
            . '<tr><td style="padding:16px 28px;border-top:1px solid #E2E8F0;font-size:12px;line-height:1.5;color:#94A3B8">Primești acest email pentru că ai cont pe AmBilet. '
            . '<a href="' . $e($url . '?dezabonare=1') . '" style="color:#94A3B8">Nu mai vreau emailuri de felul ăsta</a></td></tr>'
            . '</table></td></tr></table></body></html>';
    }

    private function domain($client): string
    {
        $domain = rtrim((string) $client->domain, '/');

        return $domain !== '' && ! str_starts_with($domain, 'http') ? 'https://' . $domain : ($domain ?: 'https://ambilet.ro');
    }
}
