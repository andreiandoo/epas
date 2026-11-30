<?php

namespace App\Services\Passes;

use App\Http\Controllers\Api\MarketplaceClient\BaseController;
use App\Models\MarketplacePass;
use App\Models\Order;
use App\Services\MarketplaceEmailService;
use Illuminate\Support\Facades\Log;

/** Emailul de confirmare pentru abonamente (cel de bilete e construit pe evenimente). */
class PassOrderEmail
{
    public function send(Order $order): void
    {
        $marketplace = $order->marketplaceClient;
        if (!$marketplace || !$order->customer_email) {
            return;
        }

        $passes = MarketplacePass::where('order_id', $order->id)->get();
        if ($passes->isEmpty()) {
            return;
        }

        $name     = $order->customer_name ?: 'Client';
        $total    = number_format((float) $order->total, 2, ',', '.') . ' ' . $order->currency;
        $headline = $passes->first()->name;
        $isTest   = $order->payment_status === 'test';

        $domain = rtrim((string) $marketplace->domain, '/');
        if ($domain !== '' && !str_starts_with($domain, 'http')) {
            $domain = 'https://' . $domain;
        }
        $accountUrl = $domain . '/cont/abonamente';

        $cards = $passes->map(fn (MarketplacePass $p) =>
            '<div style="border:1px solid #e2e8f0;border-radius:12px;padding:16px;margin:0 0 12px">'
            . '<p style="margin:0 0 6px;font-size:16px;font-weight:700;color:#1e293b">' . e($p->name) . ' · ' . e($p->category) . '</p>'
            . '<p style="margin:0 0 6px;font-size:22px;font-weight:700;letter-spacing:2px;color:#A51C30">' . e($p->code) . '</p>'
            . '<p style="margin:0;font-size:14px;color:#475569">' . $p->entries_total . ' intrări · valabil până la ' . $p->valid_until->format('d.m.Y') . '</p>'
            . '<img src="https://api.qrserver.com/v1/create-qr-code/?' . e(http_build_query(['size' => '180x180', 'data' => $p->code])) . '" width="160" height="160" alt="' . e($p->code) . '" style="display:block;margin:12px 0 0">'
            . '<p style="margin:6px 0 0;font-size:12px;color:#94a3b8">Codul abonamentului. La spectacolele unde organizatorul permite intrarea la ușă, îl arăți la intrare.</p>'
            . '</div>'
        )->implode('');

        $html = '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px">'
            . '<h1 style="font-size:20px;color:#1e293b">Abonamentul tău este activ</h1>'
            . '<p style="font-size:15px;color:#475569">Salut ' . e($name) . ', îți mulțumim pentru comanda ' . e($order->order_number) . ' (' . e($total) . ').</p>'
            . $cards
            . '<p style="font-size:14px;color:#475569">Acesta nu este un bilet de intrare. Pentru fiecare spectacol îți rezervi locurile din abonament.</p>'
            . '<p style="margin:20px 0"><a href="' . e($accountUrl) . '" style="background:#A51C30;color:#fff;text-decoration:none;padding:12px 24px;border-radius:8px;font-weight:600">Abonamentul meu</a></p>'
            . '<p style="font-size:13px;color:#94a3b8">Prima dată aici? Setează-ți parola din „Am uitat parola”, cu această adresă de email.</p>'
            . '<p style="font-size:13px;color:#94a3b8">' . e($marketplace->name) . '</p>'
            . '</div>';

        BaseController::sendViaMarketplace($marketplace, $order->customer_email, $name, ($isTest ? '[TEST] ' : '') . 'Abonamentul tău: ' . $headline, $html, [
            'marketplace_customer_id' => $order->marketplace_customer_id,
            'order_id'                => $order->id,
            'template_slug'           => 'ticket_purchase',
        ]);

        // Probele nu anunță echipa
        if ($isTest || !empty($order->meta['pass_tester'])) {
            return;
        }

        try {
            (new MarketplaceEmailService($marketplace))->sendAdminNotification(
                slug: 'admin_new_order',
                settingKey: 'orders_email',
                variables: [
                    'order_number'   => $order->order_number,
                    'customer_name'  => $name,
                    'customer_email' => $order->customer_email,
                    'total_amount'   => number_format((float) $order->total, 2),
                    'currency'       => $order->currency,
                    'tickets_count'  => $passes->count(),
                    'event_name'     => $headline,
                    'view_url'       => url("/marketplace/orders/{$order->id}"),
                ],
                fallbackSubject: '[Admin] Abonament vândut: ' . $order->order_number . ' · ' . $headline,
                fallbackHtml: $html,
            );
        } catch (\Throwable $e) {
            Log::warning('Pass order admin notification failed: ' . $e->getMessage(), ['order_id' => $order->id]);
        }
    }
}
