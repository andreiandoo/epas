<?php
/**
 * Cardurile cadou pe site: designul după sumă și secțiunile promo.
 * Regula: un card arată o sumă doar dacă textul de lângă el numește exact suma.
 * Toate se ascund cu GIFT_CARDS_PUBLIC.
 */

if (!function_exists('amb_gc_tier')) {

    /** Treptele de design: de la ce sumă începe fiecare. */
    function amb_gc_tiers(): array
    {
        return [
            'bilet'    => ['from' => 25,   'name' => 'Bilet'],
            'scena'    => ['from' => 100,  'name' => 'Scenă'],
            'concert'  => ['from' => 250,  'name' => 'Concert'],
            'premiera' => ['from' => 500,  'name' => 'Premieră'],
            'gala'     => ['from' => 1000, 'name' => 'Gală'],
        ];
    }

    function amb_gc_tier(float $amount): string
    {
        $tier = 'bilet';
        foreach (amb_gc_tiers() as $slug => $t) {
            if ($amount >= $t['from']) {
                $tier = $slug;
            }
        }

        return $tier;
    }

    function amb_gc_money(float $amount): string
    {
        return number_format($amount, 0, ',', '.') . ' LEI';
    }

    /** Foaia de stil, o singură dată pe pagină. */
    function amb_gc_css(): string
    {
        static $done = false;
        if ($done) {
            return '';
        }
        $done = true;

        return '<link rel="stylesheet" href="' . asset('assets/css/gift-cards.css') . '">';
    }

    function amb_gc_svg(string $name, int $size = 20, string $extra = ''): string
    {
        $paths = [
            'gift'  => '<polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/>',
            'arrow' => '<line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/>',
            'mail'  => '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>',
            'x'     => '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
            'music' => '<path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/>',
            'star'  => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
        ];

        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"' . $extra . '>' . ($paths[$name] ?? '') . '</svg>';
    }

    /**
     * Cardul. $amount null = fără sumă (doar „Card cadou”); atunci $tier alege designul.
     * $style se pune pe container (lățimea, rotația).
     */
    function amb_gc_card(?float $amount, ?string $tier = null, string $style = '', string $class = ''): string
    {
        $tiers = amb_gc_tiers();
        $tier = $amount !== null ? amb_gc_tier($amount) : ($tier && isset($tiers[$tier]) ? $tier : 'scena');
        $name = mb_strtoupper($tiers[$tier]['name'], 'UTF-8');
        $gold = in_array($tier, ['premiera', 'gala'], true) ? ' gcd__gold' : '';
        $star = '<path d="M12 0l2.6 9.4L24 12l-9.4 2.6L12 24l-2.6-9.4L0 12l9.4-2.6z"/>';

        $extra = '';
        $icon = '';
        switch ($tier) {
            case 'bilet':
                $extra = '<span class="gcd__perf"></span>';
                break;
            case 'scena':
                $icon = '<svg class="gcd__ico" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg>';
                break;
            case 'concert':
                // egalizator: înălțimi fixe, ca toate cardurile Concert să arate la fel
                $bars = '';
                foreach ([38, 62, 48, 84, 56, 100, 72, 44, 90, 64, 52, 80, 36, 70, 94, 58, 42, 76, 50, 66, 34, 60] as $i => $hgt) {
                    $bars .= '<i style="height:' . $hgt . '%;animation-delay:-' . (($i * 37) % 100) / 100 . 's"></i>';
                }
                $extra = '<span class="gcd__rings"></span><span class="gcd__eq">' . $bars . '</span>';
                $icon = '<svg class="gcd__ico" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>';
                break;
            case 'premiera':
                $extra = '<span class="gcd__fx2"></span>'
                    . '<svg class="gcd__star" style="top:5cqw;left:46%;width:3.9cqw;height:3.9cqw" viewBox="0 0 24 24" aria-hidden="true"><g fill="#F59E0B">' . $star . '</g></svg>'
                    . '<svg class="gcd__star" style="top:16cqw;left:62%;width:2.5cqw;height:2.5cqw" viewBox="0 0 24 24" aria-hidden="true"><g fill="#FFFFFF">' . $star . '</g></svg>'
                    . '<svg class="gcd__star" style="top:9.4cqw;left:72%;width:3cqw;height:3cqw" viewBox="0 0 24 24" aria-hidden="true"><g fill="#E67E22">' . $star . '</g></svg>';
                break;
            case 'gala':
                $extra = '<span class="gcd__fx2"></span><span class="gcd__shine"></span>';
                $icon = '<svg class="gcd__ico" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>';
                break;
        }

        $top = $tier === 'premiera'
            ? '<span class="gcd__tier gcd__gold">' . $name . '</span>'
            : $icon;
        $tierTag = $tier === 'premiera' ? '' : '<span class="gcd__tier">' . $name . '</span>';
        $bottom = $amount !== null
            ? '<div><div class="gcd__lbl">CARD CADOU</div><div class="gcd__amt' . $gold . '">' . amb_gc_money($amount) . '</div></div>'
            : '<div><div class="gcd__amt gcd__amt--name' . $gold . '">Card cadou</div></div>';

        $label = $amount !== null ? 'Card cadou AmBilet de ' . number_format($amount, 0, ',', '.') . ' lei' : 'Card cadou AmBilet';

        return '<div class="gcd gcd--' . $tier . ($class ? ' ' . $class : '') . '" data-tier="' . $tier . '"' . ($style ? ' style="' . $style . '"' : '') . ' role="img" aria-label="' . $label . '">'
            . '<div class="gcd__in"><span class="gcd__fx"></span>' . $extra
            . '<div class="gcd__top"><span class="gcd__brand">AmBilet</span>' . $top . '</div>'
            . '<div class="gcd__bot">' . $bottom . $tierTag . '</div>'
            . '</div></div>';
    }

    function amb_gc_url(string $src): string
    {
        return '/card-cadou?src=' . rawurlencode($src);
    }

    /**
     * Cardul din grilă (modelul B), pus din browser pe poziția 8 în prima grilă
     * cu cel puțin 8 evenimente din $rootSelector. Grilele se randează din JS și se
     * refac la filtre / paginare, așa că un observator îl pune la loc.
     */
    function amb_gc_grid_tile(string $rootSelector, string $src): string
    {
        if (!defined('GIFT_CARDS_PUBLIC') || !GIFT_CARDS_PUBLIC) {
            return '';
        }
        $css = amb_gc_css(); // în afara șablonului, o singură dată
        $tile = amb_gc_promo('tile', ['src' => $src]);
        $id = 'gcTile' . substr(md5($rootSelector . $src), 0, 6);

        return $css . '<template id="' . $id . '">' . $tile . '</template>'
            . '<script>(function(){var tpl=document.getElementById("' . $id . '"),sel=' . json_encode($rootSelector) . ',busy=false;'
            . 'function cards(g){return Array.prototype.filter.call(g.children,function(c){return !c.hasAttribute("data-gc-tile")&&c.tagName!=="TEMPLATE"&&c.tagName!=="SCRIPT"&&!c.querySelector(".skeleton")&&!/skeleton/.test(c.className)&&c.offsetParent!==null;});}'
            . 'function place(){var root=document.querySelector(sel);if(!root||busy)return;busy=true;'
            . 'var grids=[root].concat(Array.prototype.slice.call(root.querySelectorAll("*"))).filter(function(el){return getComputedStyle(el).display==="grid";});'
            . 'var target=null;for(var i=0;i<grids.length;i++){if(cards(grids[i]).length>=8){target=grids[i];break;}}'
            . 'var cur=root.querySelector("[data-gc-tile]");'
            . 'if(!target){if(cur)cur.remove();busy=false;return;}'
            . 'var list=cards(target),after=list[6];'
            . 'if(!cur||cur.parentNode!==target||cur.previousElementSibling!==after){if(cur)cur.remove();var n=tpl.content.cloneNode(true);after.after(n);}'
            . 'busy=false;}'
            . 'var t=null;function soon(){clearTimeout(t);t=setTimeout(place,150);}'
            . 'function start(){var root=document.querySelector(sel);if(!root)return;place();new MutationObserver(soon).observe(root,{childList:true,subtree:true,attributes:true,attributeFilter:["class"]});}'
            . 'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",start);else start();})();</script>';
    }

    /** Textul benzii de sezon, sau null în afara sezoanelor. */
    function amb_gc_season(): ?array
    {
        $md = (new DateTime('now', new DateTimeZone('Europe/Bucharest')))->format('m-d');
        if ($md >= '12-01' && $md <= '12-23') {
            return ['key' => 'craciun', 'text' => 'Card cadou de Crăciun: îl comanzi azi, ajunge pe 24 decembrie dimineața.', 'link' => 'Programează-l', 'title' => 'Card cadou de Crăciun', 'sub' => 'Îl comanzi azi, ajunge pe 24 decembrie dimineața.'];
        }
        if ($md >= '02-01' && $md <= '02-14') {
            return ['key' => 'valentine', 'text' => 'De Valentine’s, un card cadou și alegeți împreună unde ieșiți.', 'link' => 'Vezi cardurile', 'title' => 'Card cadou de Valentine’s', 'sub' => 'Alegeți împreună unde ieșiți.'];
        }
        if ($md >= '02-20' && $md <= '03-08') {
            return ['key' => 'martie', 'text' => 'De 8 Martie, lasă-o pe ea să aleagă spectacolul.', 'link' => 'Vezi cardurile', 'title' => 'Card cadou de 8 Martie', 'sub' => 'Lasă-o pe ea să aleagă spectacolul.'];
        }
        if ($md >= '05-15' && $md <= '06-01') {
            return ['key' => 'iunie', 'text' => 'De 1 Iunie, un card cadou pentru un spectacol de copii.', 'link' => 'Vezi cardurile', 'title' => 'Card cadou de 1 Iunie', 'sub' => 'Pentru un spectacol de copii, ales de ei.'];
        }

        return null;
    }

    /**
     * O secțiune promo. Modele: home, tile, wide, strip, event, soldout,
     * profile, thanks, thanks_compact, account, tickets_empty, article.
     */
    function amb_gc_promo(string $model, array $o = []): string
    {
        if (!defined('GIFT_CARDS_PUBLIC') || !GIFT_CARDS_PUBLIC) {
            return '';
        }
        // foaia de stil se pune o singură dată, deci doar lângă o secțiune care chiar iese
        // (benzile de sezon sunt goale în afara sezonului)
        $html = amb_gc_promo_html($model, $o);

        return $html === '' ? '' : amb_gc_css() . $html;
    }

    function amb_gc_promo_html(string $model, array $o = []): string
    {
        $h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $src = $o['src'] ?? $model;
        $url = $h(amb_gc_url($src));
        $arrow = amb_gc_svg('arrow', 18);
        $css = '';

        switch ($model) {
            case 'home':
                return $css . '<section class="gcp-banner" aria-label="Card cadou">'
                    . '<span class="gcp-banner__glow"></span>'
                    . '<div class="gcp-banner__txt">'
                    . '<h2 class="gcp-banner__title">Tu pui banii de bilet.<br>El alege unde merge.</h2>'
                    . '<p class="gcp-banner__lede">Cardul cadou AmBilet are între 25 și 2.000 de lei. Cine îl primește are un an să-și aleagă concertul sau piesa care îi place.</p>'
                    . '<div class="gcp-banner__row"><a class="gcp-btn" href="' . $url . '">Alege cardul ' . $arrow . '</a>'
                    . '<span class="gcp-banner__note">' . amb_gc_svg('mail', 18) . 'Pleacă pe email acum sau în ziua pe care o alegi</span></div>'
                    . '</div>'
                    . '<div class="gcp-banner__cards" aria-hidden="true" style="--gcd-notch:#160B10">' . amb_gc_card(25) . amb_gc_card(2000) . '</div>'
                    . '</section>';

            case 'tile':
                return $css . '<a class="gcp-tile" data-gc-tile href="' . $url . '">'
                    . '<span class="gcp-tile__art">' . amb_gc_card(null, 'concert') . '</span>'
                    . '<span class="gcp-tile__body"><span class="gcp-tile__kick">Valabil 12 luni</span>'
                    . '<span class="gcp-tile__title">Nu știi ce i-ar plăcea? Lasă-l să aleagă.</span>'
                    . '<span class="gcp-tile__cta">Card cadou, de la 25 lei ' . amb_gc_svg('arrow', 16) . '</span></span></a>';

            case 'wide':
                return $css . '<div class="gcp-wide">'
                    . '<span class="gcp-wide__ico">' . amb_gc_svg('gift', 26) . '</span>'
                    . '<span class="gcp-wide__txt"><span class="gcp-wide__title">Cauți de fapt un cadou?</span>'
                    . '<span class="gcp-wide__lede">Ia un card cadou și lasă-l pe celălalt să caute evenimentul.</span></span>'
                    . '<a class="gcp-btn gcp-btn--sm gcp-btn--ghost" href="' . $url . '">Vezi cardurile cadou</a></div>';

            case 'strip':
                $season = amb_gc_season();
                if (!$season) {
                    return '';
                }

                // închisă = cookie 7 zile; verificarea e în browser, paginile pot fi din cache.
                // Pe acasă, banda ține locul bannerului (#gcHome), care reapare când o închizi.
                return $css . '<div class="gcp-strip" id="gcStrip" data-key="' . $h($season['key']) . '">'
                    . '<div class="gcp-strip__in">' . amb_gc_svg('gift', 20)
                    . '<span>' . $h($season['text']) . ' <a href="' . $h(amb_gc_url(($o['src'] ?? 'banda') . '-' . $season['key'])) . '">' . $h($season['link']) . '</a></span>'
                    . '<button type="button" class="gcp-strip__x" aria-label="Închide" data-gc-close>' . amb_gc_svg('x', 16) . '</button>'
                    . '</div></div>'
                    . '<script>(function(){var s=document.getElementById("gcStrip");if(!s)return;var k=s.dataset.key;'
                    . 'function off(){s.remove();var b=document.getElementById("gcHome");if(b)b.hidden=false;}'
                    . 'if(document.cookie.indexOf("amb_gc_strip="+k)>-1){off();return;}'
                    . 's.querySelector("[data-gc-close]").addEventListener("click",function(){document.cookie="amb_gc_strip="+k+";path=/;max-age=604800;samesite=lax";off();});})();</script>';

            case 'home_season':
                // pe acasă: casetă în zona închisă de sub carusel, ca „Azi pe AmBilet”
                $season = amb_gc_season();
                if (!$season) {
                    return '';
                }

                return $css . '<section class="gcp-hs" id="gcStrip" data-key="' . $h($season['key']) . '" aria-label="Card cadou">'
                    . '<div class="gcp-hs__in"><div class="gcp-hs__card">'
                    . '<a class="gcp-hs__link" href="' . $h(amb_gc_url(($o['src'] ?? 'acasa-banda') . '-' . $season['key'])) . '">'
                    . '<span class="gcp-hs__art" aria-hidden="true">' . amb_gc_card(null, 'gala') . '</span>'
                    . '<span class="gcp-hs__txt"><b>' . $h($season['title']) . '</b><span>' . $h($season['sub']) . '</span></span>'
                    . '<span class="gcp-hs__go">' . $h($season['link']) . ' ' . amb_gc_svg('arrow', 16) . '</span></a>'
                    . '<button type="button" class="gcp-hs__x" aria-label="Închide" data-gc-close>' . amb_gc_svg('x', 14) . '</button>'
                    . '</div></div></section>'
                    . '<script>(function(){var s=document.getElementById("gcStrip");if(!s)return;var k=s.dataset.key;'
                    . 'function off(){s.remove();var b=document.getElementById("gcHome");if(b)b.hidden=false;}'
                    . 'if(document.cookie.indexOf("amb_gc_strip="+k)>-1){off();return;}'
                    . 's.querySelector("[data-gc-close]").addEventListener("click",function(){document.cookie="amb_gc_strip="+k+";path=/;max-age=604800;samesite=lax";off();});})();</script>';

            case 'event':
                return $css . '<a class="gcp-line" href="' . $url . '">' . amb_gc_svg('gift', 18)
                    . '<span>Vrei să faci cadou un bilet? Click și alege cardul-cadou.</span></a>';

            case 'soldout':
                return $css . '<a class="gcp-so" href="' . $url . '">'
                    . '<span class="gcp-so__art" aria-hidden="true">' . amb_gc_card(null, 'scena') . '</span>'
                    . '<span class="gcp-so__body"><span class="gcp-so__title">Vrei să oferi un cadou pe viitor?</span>'
                    . '<span class="gcp-so__lede">Cu un card cadou își alege singur următorul concert.</span>'
                    . '<span class="gcp-so__go">Alege un card cadou ' . amb_gc_svg('arrow', 16) . '</span></span></a>';

            case 'profile':
                $for = $o['for'] ?? 'artist';
                if ($for === 'artist') {
                    $title = 'Știi pe cineva care îi ascultă?';
                    $lede = 'Cu un card cadou ajunge la următorul lor concert.';
                } elseif ($for === 'venue') {
                    $title = 'Pentru cine merge des la ' . ($o['name'] ?? 'această locație');
                    $lede = 'Un card cadou îi plătește biletul la următorul spectacol.';
                } else {
                    $title = 'Îl faci cadou cuiva?';
                    $lede = 'Cu un card cadou își alege singur evenimentul.';
                }

                return $css . '<div class="gcp-box">'
                    . '<span class="gcp-box__ico">' . amb_gc_svg('gift', 22) . '</span>'
                    . '<span class="gcp-box__txt"><span class="gcp-box__title">' . $h($title) . '</span><span class="gcp-box__lede">' . $h($lede) . '</span></span>'
                    . '<a class="gcp-box__go" href="' . $url . '" aria-label="Vezi cardurile cadou">' . $arrow . '</a></div>';

            case 'artist_feature':
                // bannerul mare de pe pagina de artist; stilul e în assets/css/artist-page.css
                $name = trim((string) ($o['name'] ?? ''));
                $title = $name !== '' ? 'Știi pe cineva care ar vrea să vadă un spectacol ' . $name . '?' : 'Știi pe cineva care ar vrea să vadă un spectacol?';
                $titleM = $name !== '' ? 'Dăruiește un spectacol ' . $name : 'Dăruiește un spectacol';

                return $css . '<a class="ap-gift" href="' . $url . '">'
                    . '<span class="ap-gift__c1" aria-hidden="true"></span><span class="ap-gift__c2" aria-hidden="true"></span>'
                    . '<span class="ap-gift__txt">'
                    . '<span class="ap-gift__title" role="heading" aria-level="3">' . $h($title) . '</span>'
                    . '<span class="ap-gift__title ap-gift__title--m" aria-hidden="true">' . $h($titleM) . '</span>'
                    . '<span class="ap-gift__lede" style="display:block">Între 25 și 2.000 de lei, valabil 12 luni. Cine îl primește își alege singur concertul.</span>'
                    . '<span class="ap-gift__btn">Alege cardul cadou ' . amb_gc_svg('arrow', 16) . '</span>'
                    . '</span>'
                    . '<span class="ap-gift__art" aria-hidden="true">' . amb_gc_card(null, 'concert') . '</span>'
                    . '</a>';

            case 'thanks':
                return $css . '<div class="gcp-card">'
                    . '<div class="gcp-card__art" aria-hidden="true">' . amb_gc_card(null, 'premiera') . '</div>'
                    . '<div class="gcp-card__txt"><h3 class="gcp-card__title">Mai e cineva care ar fi vrut să vină?</h3>'
                    . '<p class="gcp-card__lede">Trimite-i un card cadou. Îl primește pe email și își alege singur unde merge.</p>'
                    . '<div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap"><a class="gcp-btn gcp-btn--sm" href="' . $url . '">Trimite un card cadou</a>'
                    . '<span style="font-size:13px;color:#64748B">de la 25 lei</span></div></div></div>';

            case 'thanks_compact':
                return $css . '<div class="gcp-line gcp-line--plain">' . amb_gc_svg('gift', 18, ' style="color:#A51C30"')
                    . '<span>Ai pe cineva care ar fi vrut să vină? <a href="' . $url . '">Trimite-i un card cadou</a></span></div>';

            case 'account':
                return $css . '<a class="gcp-acc" href="' . $url . '">' . amb_gc_card(null, 'gala')
                    . '<span class="gcp-acc__row"><span class="gcp-acc__title">Dăruiește o seară</span>'
                    . '<span class="gcp-acc__go">de la 25 lei ' . amb_gc_svg('arrow', 16) . '</span></span></a>';

            case 'tickets_empty':
                return $css . '<div class="gcp-line gcp-line--plain" style="max-width:520px;margin:18px auto 0;text-align:left">' . amb_gc_svg('gift', 20, ' style="color:#A51C30"')
                    . '<span>Ai primit un card cadou? <a href="/cont/carduri-cadou">Vezi soldul</a> sau <a href="' . $url . '">dăruiește unul</a>.</span></div>';

            case 'article':
                return $css . '<aside class="gcp-card gcp-card--article">'
                    . '<div class="gcp-card__art" aria-hidden="true">' . amb_gc_card(null, 'premiera', 'width:170px') . '</div>'
                    . '<div class="gcp-card__txt"><h3 class="gcp-card__title">Dacă nu vrei să ghicești, ia-i un card cadou</h3>'
                    . '<p class="gcp-card__lede">Alegi suma, între 25 și 2.000 de lei, și ziua în care pleacă pe email. Ce nu cheltuie la prima comandă rămâne pe card până la un an de la cumpărare.</p>'
                    . '<div><a class="gcp-btn gcp-btn--sm" href="' . $url . '">Alege cardul ' . amb_gc_svg('arrow', 16) . '</a></div></div></aside>';
        }

        return '';
    }
}
