<?php

namespace App\Services\GiftCards;

use App\Http\Controllers\Api\MarketplaceClient\BaseController;
use App\Models\MarketplaceGiftCard;
use App\Models\Order;

/**
 * Emailurile cardului cadou: confirmarea pentru cumpărător, cardul pentru destinatar,
 * reamintirea de expirare. Același cadru ca restul emailurilor marketplace-ului
 * (antet cu logo, card alb, subsol).
 */
class GiftCardEmail
{
    private const PRIMARY = '#A51C30';

    /** Culorile cardului, ca pe pagina de cumpărare. */
    private const DESIGNS = [
        'red'    => ['#A51C30', '#7f1627'],
        'dark'   => ['#1e293b', '#334155'],
        'purple' => ['#9333ea', '#6b21a8'],
        'gold'   => ['#f59e0b', '#d97706'],
        'green'  => ['#10b981', '#059669'],
        'pink'   => ['#ec4899', '#db2777'],
        // treptele după sumă (cardurile noi); fundalul e o imagine, culoarea rămâne de rezervă
        'bilet'    => ['#A51C30', '#8B1728'],
        'scena'    => ['#C41E3A', '#8B1728'],
        'concert'  => ['#160B10', '#160B10'],
        'premiera' => ['#160B10', '#8B1728'],
        'gala'     => ['#0F172A', '#1E293B'],
    ];

    private const TIER_IMAGES = ['bilet', 'scena', 'concert', 'premiera', 'gala'];

    /** Site-urile care au pagina /cadou de deschidere a cadoului. */
    private const REVEAL_HOSTS = ['ambilet.ro', 'www.ambilet.ro'];

    protected function revealUrl(MarketplaceGiftCard $card): ?string
    {
        $domain = $this->domain($card->marketplaceClient);
        $host = strtolower((string) parse_url($domain, PHP_URL_HOST));

        return in_array($host, self::REVEAL_HOSTS, true) ? $domain . GiftCardOrders::revealPath($card) : null;
    }

    /** Titlul, primul paragraf și subiectul, după ocazie. */
    protected function occasionTexts(MarketplaceGiftCard $card, string $from, string $amount): array
    {
        $name = $card->recipient_name ? e($card->recipient_name) : '';
        $comma = $name !== '' ? ', ' . $name : '';
        $fromHtml = e($from);

        switch ($card->occasion) {
            case 'birthday':
                return ['La mulți ani' . $comma . '!', $fromHtml . ' ți-a dăruit <b>' . $amount . '</b> pentru bilete. Alegi tu unde ieși de ziua ta.', $from . ' ți-a trimis un cadou de ziua ta'];
            case 'christmas':
                return ['Crăciun fericit' . $comma . '!', $fromHtml . ' ți-a pus sub brad <b>' . $amount . '</b> pentru bilete. Alegi tu concertul sau piesa.', 'Un cadou de Crăciun de la ' . $from];
            case 'thank_you':
                return [$fromHtml . ' îți mulțumește', 'Și ți-a dăruit <b>' . $amount . '</b> pentru bilete, ca să alegi tu unde ieși.', $from . ' îți mulțumește cu un cadou'];
            case 'congratulations':
                return ['Felicitări' . $comma . '!', $fromHtml . ' sărbătorește cu tine: <b>' . $amount . '</b> pentru bilete, la ce eveniment vrei.', 'Felicitări! Un cadou de la ' . $from];
        }

        return [($name !== '' ? $name . ', ' : '') . $fromHtml . ' te scoate în oraș', 'Ți-a dăruit <b>' . $amount . '</b> pentru bilete. Nu trebuie să ghicești ce-ți place: alegi tu unde mergi, când mergi și cu cine.', $from . ' ți-a făcut un cadou: ' . $amount . ' pentru bilete'];
    }

    public function confirmation(Order $order): void
    {
        $client = $order->marketplaceClient;
        $cards = MarketplaceGiftCard::where('purchase_order_id', $order->id)->get();
        if (!$client || !$order->customer_email || $cards->isEmpty()) {
            return;
        }

        $isTest = $order->payment_status === 'test';
        $first = $cards->first();
        $scheduled = $first->scheduled_delivery_at && $first->scheduled_delivery_at->isFuture();
        $forWho = $first->recipient_name ?: ($first->recipient_email ?: 'cel care îl primește');
        $byLink = $first->delivery_method === GiftCardOrders::DELIVERY_LINK;
        $link = $byLink ? $this->revealUrl($first) : null;

        $rows = '';
        $i = 0;
        foreach ($cards as $c) {
            $when = $c->delivery_method === GiftCardOrders::DELIVERY_LINK
                ? 'îl trimiți tu, prin link'
                : ($c->scheduled_delivery_at && $c->scheduled_delivery_at->isFuture()
                    ? 'pe ' . $c->scheduled_delivery_at->timezone('Europe/Bucharest')->format('d.m.Y, H:i')
                    : 'trimis acum');
            $rows .= $this->row('Card cadou', '<b>' . $this->money($c->initial_amount, $c->currency) . '</b>', $i++)
                . $this->row('Pentru', e($c->recipient_name ?: '') . ($c->recipient_name ? '<br>' : '') . '<span style="color:#6b7280">' . e($c->recipient_email) . '</span>', $i++)
                . $this->row('Livrare', e($when), $i++)
                . $this->row('Valabil până la', $c->expires_at->format('d.m.Y'), $i++);
        }
        $rows .= $this->row('Comanda', '#' . e($order->order_number), $i++)
            . $this->row('Total achitat', '<b>' . $this->money($order->total, $order->currency) . '</b>', $i++);

        $body = $this->title($byLink ? 'Cadoul tău e gata de trimis' : ($scheduled ? 'Cadoul tău e pregătit' : 'Cadoul tău a plecat'))
            . $this->p('Salut' . ($order->customer_name ? ', ' . e($order->customer_name) : '') . '!')
            . $this->p($byLink
                ? 'Cardul cadou pentru <b>' . e($forWho) . '</b> e activ. Trimite-i linkul de mai jos pe WhatsApp, pe mesaj sau cum vrei: cine îl deschide vede cardul, mesajul tău și codul.'
                : ($scheduled
                    ? 'Am pregătit cardul cadou pentru <b>' . e($forWho) . '</b>. Îl trimitem exact la data pe care ai ales-o, cu mesajul tău.'
                    : 'Am trimis cardul cadou către <b>' . e($forWho) . '</b>, împreună cu mesajul tău. De acum, alegerea serii e a destinatarului.'))
            . ($link ? $this->button($link, 'Linkul cadoului') . $this->small('Linkul ține loc de card: trimite-l doar persoanei căreia îi faci cadoul.') : '')
            . '<table style="width:100%;border-collapse:collapse;margin:20px 0;border:1px solid #f3f4f6;border-radius:8px;overflow:hidden" cellpadding="0" cellspacing="0">' . $rows . '</table>'
            . $this->button($this->domain($client) . '/cont/carduri-cadou', 'Vezi cardurile tale')
            . $this->small('Dacă emailul nu ajunge la destinatar, îl poți retrimite din contul tău, la Carduri cadou. Cardul se folosește la biletele pentru evenimentele de pe ' . e($client->name) . ', de la orice organizator.');

        BaseController::sendViaMarketplace($client, $order->customer_email, (string) ($order->customer_name ?: 'Client'),
            ($isTest ? '[TEST] ' : '') . ($scheduled ? 'Cadoul pentru ' . $forWho . ' e pregătit' : 'Cadoul pentru ' . $forWho . ' a plecat') . ' · comanda ' . $order->order_number,
            $this->layout($client, $body, $isTest), [
                'marketplace_customer_id' => $order->marketplace_customer_id,
                'order_id'                => $order->id,
                'template_slug'           => 'ticket_purchase',
            ]);
    }

    public function delivery(MarketplaceGiftCard $card): void
    {
        $client = $card->marketplaceClient;
        if (!$client || !$card->recipient_email) {
            return;
        }
        $isTest = !empty($card->metadata['test']);
        $domain = $this->domain($client);
        $from = trim((string) $card->purchaser_name) ?: 'Cineva drag';
        $amount = $this->money($card->initial_amount, $card->currency);
        [$c1, $c2] = self::DESIGNS[$card->design_template] ?? self::DESIGNS['red'];
        $bgImage = in_array($card->design_template, self::TIER_IMAGES, true)
            ? url('/images/gift-cards/' . $card->design_template . '.png')
            : null;
        [$occTitle, $occIntro, $occSubject] = $this->occasionTexts($card, $from, $amount);
        $reveal = $this->revealUrl($card);

        $message = $card->personal_message
            ? '<table style="width:100%;margin:0 0 24px" cellpadding="0" cellspacing="0"><tr><td style="background:#fdf2f4;border-left:4px solid ' . self::PRIMARY . ';border-radius:8px;padding:18px 20px">'
                . '<p style="margin:0;color:#1a1a1a;font-size:16px;line-height:1.6;font-style:italic">„' . nl2br(e($card->personal_message)) . '”</p>'
                . '<p style="margin:10px 0 0;color:' . self::PRIMARY . ';font-size:14px;font-weight:700">' . e($from) . '</p>'
                . '</td></tr></table>'
            : '';

        $giftCard = '<table style="width:100%;margin:0 0 24px" cellpadding="0" cellspacing="0"><tr>'
            . ($bgImage
                ? '<td background="' . e($bgImage) . '" bgcolor="' . $c1 . '" style="background-color:' . $c1 . ';background-image:url(' . e($bgImage) . ');background-size:cover;background-position:center;border-radius:16px;padding:24px 26px;color:#ffffff">'
                : '<td style="background:' . $c1 . ';background:linear-gradient(135deg,' . $c1 . ',' . $c2 . ');border-radius:16px;padding:24px 26px;color:#ffffff">')
            . '<p style="margin:0;font-size:15px;font-weight:700">' . e($client->name) . '</p>'
            . '<p style="margin:22px 0 0;font-size:11px;letter-spacing:2px;text-transform:uppercase;opacity:.75">Card cadou</p>'
            . '<p style="margin:2px 0 0;font-size:34px;font-weight:800;line-height:1.1">' . $amount . '</p>'
            . '<table style="width:100%;margin-top:22px;border-top:1px solid rgba(255,255,255,.25)" cellpadding="0" cellspacing="0"><tr>'
            . '<td style="padding-top:14px"><p style="margin:0;font-size:11px;letter-spacing:1px;text-transform:uppercase;opacity:.75">Cod</p>'
            . '<p style="margin:3px 0 0;font-family:Consolas,Menlo,monospace;font-size:18px;font-weight:700;letter-spacing:1px">' . e($card->code) . '</p></td>'
            . '<td style="padding-top:14px;text-align:right"><p style="margin:0;font-size:11px;letter-spacing:1px;text-transform:uppercase;opacity:.75">PIN</p>'
            . '<p style="margin:3px 0 0;font-family:Consolas,Menlo,monospace;font-size:18px;font-weight:700;letter-spacing:2px">' . e($card->pin) . '</p></td>'
            . '</tr></table></td></tr></table>';

        $steps = '<table style="width:100%;margin:8px 0 20px" cellpadding="0" cellspacing="0">'
            . $this->step(1, 'Alege evenimentul', 'Concert, teatru, stand-up, festival: orice eveniment de pe ' . e($client->name) . '.')
            . $this->step(2, 'Scrie codul și PIN-ul la plată', 'La „Card cadou”, înainte de a plăti. Suma se scade imediat.')
            . $this->step(3, 'Ce rămâne nu se pierde', 'Dacă biletele costă mai puțin, restul rămâne pe card pentru data viitoare. Dacă costă mai mult, diferența o plătești cu cardul bancar.')
            . '</table>';

        $body = '<p style="margin:0 0 6px;font-size:12px;letter-spacing:2px;text-transform:uppercase;color:' . self::PRIMARY . ';font-weight:700">Ai primit un cadou</p>'
            . $this->title($occTitle)
            . $this->p($occIntro)
            . $message
            . $giftCard
            . ($reveal ? $this->button($reveal, 'Deschide cadoul') : $this->button($domain . '/evenimente', 'Alege unde mergi'))
            . '<h3 style="color:#1a1a1a;font-size:16px;margin:28px 0 4px">Cum îl folosești</h3>'
            . $steps
            . $this->small('Cardul e valabil până la <b>' . $card->expires_at->format('d.m.Y') . '</b>. Păstrează codul și PIN-ul doar pentru tine: oricine le are poate folosi cardul. Le găsești oricând și în contul tău ' . e($client->name) . ', dacă îți faci cont cu adresa ' . e($card->recipient_email) . '.');

        BaseController::sendViaMarketplace($client, $card->recipient_email, (string) ($card->recipient_name ?: ''),
            ($isTest ? '[TEST] ' : '') . $occSubject,
            $this->layout($client, $body, $isTest), [
                'template_slug' => 'gift_card_delivery',
            ]);
    }

    public function expiryReminder(MarketplaceGiftCard $card): void
    {
        $client = $card->marketplaceClient;
        $email = $card->recipient?->email ?: $card->recipient_email;
        if (!$client || !$email || (float) $card->balance <= 0) {
            return;
        }
        $balance = $this->money($card->balance, $card->currency);

        $body = $this->title('Mai ai ' . $balance . ' pe cardul cadou')
            . $this->p('Salut' . ($card->recipient_name ? ', ' . e($card->recipient_name) : '') . '! Cardul cadou ' . e($card->masked_code) . ' e valabil până la <b>' . $card->expires_at->format('d.m.Y') . '</b>. După această dată, suma rămasă nu se mai poate folosi.')
            . $this->p('E un moment bun să-ți alegi o seară în oraș.')
            . $this->button($this->domain($client) . '/evenimente', 'Alege unde mergi')
            . $this->small('La plată scrii codul și PIN-ul din emailul cu cardul, la „Card cadou”.');

        BaseController::sendViaMarketplace($client, $email, (string) ($card->recipient_name ?: ''),
            'Mai ai ' . $balance . ' pe cardul cadou, valabil până la ' . $card->expires_at->format('d.m.Y'),
            $this->layout($client, $body, !empty($card->metadata['test'])), [
                'template_slug' => 'gift_card_delivery',
            ]);
    }

    // ----------------------------------------------------------------

    /** Cadrul comun al emailurilor marketplace-ului: antet cu logo, conținut, subsol. */
    protected function layout($client, string $content, bool $isTest = false): string
    {
        $domain = $this->domain($client);
        $logo = $this->logoUrl($client, $domain);
        $brand = $logo
            ? '<img src="' . e($logo) . '" alt="' . e($client->name) . '" width="100" height="45" style="display:inline-block;height:45px;width:100px;border:0;" />'
            : '<span style="color:' . self::PRIMARY . ';font-size:22px;font-weight:800">' . e($client->name) . '</span>';
        $contact = (string) ($client->contact_email ?? '');
        $testBanner = $isTest
            ? '<tr><td style="background:#fef3c7;color:#92400e;font-size:13px;text-align:center;padding:8px 16px">Email de test: cardul merge doar pe comenzile de test.</td></tr>'
            : '';

        return '<!DOCTYPE html><html lang="ro"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head>'
            . '<body style="margin:0;padding:0;background:#f3f4f6;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,\'Helvetica Neue\',Arial,sans-serif;">'
            . '<table style="width:100%;background:#f3f4f6;padding:32px 16px;" cellpadding="0" cellspacing="0"><tr><td align="center">'
            . '<table style="width:100%;max-width:600px;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,0.1);" cellpadding="0" cellspacing="0">'
            . '<tr><td style="background:#ffffff;padding:22px 32px;text-align:center;border-bottom:4px solid ' . self::PRIMARY . ';">' . $brand . '</td></tr>'
            . $testBanner
            . '<tr><td style="padding:32px;">' . $content
            . ($contact !== '' ? '<p style="color:#6b7280;font-size:13px;line-height:1.5;margin:20px 0 0;">Ai întrebări? Scrie-ne la <a href="mailto:' . e($contact) . '" style="color:' . self::PRIMARY . ';">' . e($contact) . '</a>.</p>' : '')
            . '</td></tr>'
            . '<tr><td style="background:#f9fafb;padding:24px 32px;border-top:1px solid #e5e7eb;">'
            . '<p style="margin:0;font-size:13px;color:#9ca3af;text-align:center;">© ' . e($client->name)
            . ($domain !== '' ? ' · <a href="' . e($domain) . '" style="color:#9ca3af;text-decoration:none;">' . e(preg_replace('#^https?://#', '', $domain)) . '</a>' : '')
            . '</p></td></tr>'
            . '</table></td></tr></table></body></html>';
    }

    protected function logoUrl($client, string $domain): ?string
    {
        $custom = $client->settings['email_logo_url'] ?? null;
        if ($custom) {
            return (string) $custom;
        }

        // PNG pe fundal alb: unii clienți de email (Gmail) pun negru în locul transparenței WebP
        return str_contains($domain, 'ambilet.ro') ? $domain . '/assets/images/ambilet-logo-email.png' : null;
    }

    protected function title(string $html): string
    {
        return '<h2 style="color:#1a1a1a;font-size:24px;line-height:1.3;margin:0 0 14px;">' . $html . '</h2>';
    }

    protected function p(string $html): string
    {
        return '<p style="color:#4a4a4a;font-size:15px;line-height:1.6;margin:0 0 16px;">' . $html . '</p>';
    }

    protected function small(string $html): string
    {
        return '<p style="color:#6b7280;font-size:13px;line-height:1.5;margin:16px 0 0;">' . $html . '</p>';
    }

    protected function button(string $url, string $label): string
    {
        return '<p style="text-align:center;margin:24px 0;"><a href="' . e($url) . '" style="display:inline-block;padding:14px 32px;background:' . self::PRIMARY . ';color:#fff;text-decoration:none;border-radius:8px;font-weight:bold;font-size:16px;">' . e($label) . '</a></p>';
    }

    protected function row(string $label, string $valueHtml, int $i): string
    {
        $bg = $i % 2 === 0 ? 'background:#f9fafb;' : '';

        return '<tr style="' . $bg . '"><td style="padding:10px 16px;font-size:14px;color:#6b7280;width:140px;vertical-align:top">' . e($label) . '</td>'
            . '<td style="padding:10px 16px;font-size:14px;color:#1a1a1a;">' . $valueHtml . '</td></tr>';
    }

    protected function step(int $n, string $title, string $text): string
    {
        return '<tr><td style="width:40px;vertical-align:top;padding:10px 0">'
            . '<div style="width:28px;height:28px;line-height:28px;border-radius:8px;background:' . self::PRIMARY . ';color:#fff;font-size:14px;font-weight:700;text-align:center">' . $n . '</div></td>'
            . '<td style="vertical-align:top;padding:10px 0"><p style="margin:0;color:#1a1a1a;font-size:15px;font-weight:700">' . e($title) . '</p>'
            . '<p style="margin:2px 0 0;color:#6b7280;font-size:14px;line-height:1.5">' . $text . '</p></td></tr>';
    }

    protected function money($amount, ?string $currency): string
    {
        return number_format((float) $amount, 2, ',', '.') . ' ' . (($currency ?: 'RON') === 'RON' ? 'lei' : $currency);
    }

    protected function domain($client): string
    {
        $domain = rtrim((string) $client->domain, '/');

        return $domain !== '' && !str_starts_with($domain, 'http') ? 'https://' . $domain : $domain;
    }
}
