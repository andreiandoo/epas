<?php
/**
 * /secret-santa — pagină pentru cine caută cadou de Secret Santa.
 * Nu apare în meniu; se indexează și e în sitemap, ca s-o găsească cine caută.
 */
$pageCacheTTL = 1800;
require_once __DIR__ . '/includes/page-cache.php';
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/api.php';
require_once __DIR__ . '/includes/gift-card-ui.php';

$h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$fmt = fn ($n) => number_format((float) $n, 0, ',', '.');

// bugetele obișnuite la Secret Santa, cu evenimentele reale care încap în ele
$budgets = [50, 100, 150];
$fits = [];
foreach ($budgets as $b) {
    $r = api_cached('gc_ideas_' . $b, fn () => api_get('/gift-cards/shop/ideas', ['amount' => $b]), 1800);
    $fits[$b] = !empty($r['success']) ? ($r['data'] ?? []) : [];
}
$picks = array_slice($fits[100]['suggestions'] ?? [], 0, 6);
$months = ['ian', 'feb', 'mar', 'apr', 'mai', 'iun', 'iul', 'aug', 'sep', 'oct', 'nov', 'dec'];

$faqs = [
    ['Cât să pun pe card la Secret Santa?', 'Cât ați stabilit în grup. Cele mai multe grupuri merg pe 50 sau 100 de lei, iar cardul acceptă orice sumă între 25 și 2.000 de lei, deci poți pune exact bugetul.'],
    ['Pot să-l dau la petrecere, nu pe email?', 'Da. La „Cum ajunge” alegi „Îl trimit eu” și primești un link. Îl trimiți pe telefon în seara petrecerii, iar cine îl deschide vede cutia cu fundă, cardul și mesajul tău.'],
    ['Ce se întâmplă dacă biletul costă mai mult decât cardul?', 'Diferența se plătește cu cardul bancar. Dacă biletul costă mai puțin, restul rămâne pe card pentru altă dată.'],
    ['Cât timp e valabil?', '12 luni de la cumpărare, la orice eveniment de pe AmBilet: concerte, teatru, stand-up, festivaluri.'],
];

$pageTitle = 'Cadou de Secret Santa: card cadou pentru concerte și teatru';
$pageDescription = 'Nu știi ce să-i iei colegului tras la Secret Santa? Un card cadou AmBilet de 50 sau 100 de lei, pe care îl folosește la ce concert sau piesă vrea.';
$transparentHeader = false;
$cssBundle = 'static';
$faqLd = [
    '@context' => 'https://schema.org',
    '@type' => 'FAQPage',
    'mainEntity' => array_map(fn ($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $faqs),
];
$headExtra = amb_gc_css() . '<script type="application/ld+json">' . json_encode($faqLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';
$buy = fn ($sum, $link = true) => '/card-cadou?src=secret-santa&suma=' . $sum . ($link ? '&livrare=link' : '') . '#buy';
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <?php include 'includes/head.php'; ?>
</head>
<body class="min-h-screen font-body bg-surface text-secondary">
    <?php include 'includes/header.php'; ?>

    <section class="gcx-hero">
        <span class="gcx-hero__glow" aria-hidden="true"></span>
        <div class="gcx-hero__in">
            <h1 class="gcx-hero__title">Cadou de Secret Santa <span>fără să ghicești</span></h1>
            <p class="gcx-hero__lede">Ai tras un coleg pe care abia îl cunoști și bugetul e fix. Pune suma pe un card cadou AmBilet și lasă-l să-și aleagă singur concertul sau piesa.</p>
            <a href="<?= $h($buy(100)) ?>" class="gcp-btn">Alege cardul <?= amb_gc_svg('arrow', 18) ?></a>
        </div>
        <div class="gch gcx-hero__cards" aria-hidden="true">
            <?= amb_gc_card(50) ?>
            <?= amb_gc_card(100) ?>
            <?= amb_gc_card(150) ?>
        </div>
    </section>

    <main class="max-w-6xl px-6 py-20 mx-auto">
        <section class="gss-sec">
            <h2 class="gss-h2">Cât pui pe card</h2>
            <div class="gss-budgets">
                <?php foreach ($budgets as $b): $n = (int) ($fits[$b]['fitting_events'] ?? 0); ?>
                <a class="gss-budget" href="<?= $h($buy($b)) ?>">
                    <?= amb_gc_card((float) $b) ?>
                    <span class="gss-budget__txt">
                        <b><?= $b ?> de lei</b>
                        <?php if ($n > 0): ?><span>ajung acum pentru un bilet la <?= $fmt($n) ?> <?= $n === 1 ? 'eveniment' : ($n >= 20 ? 'de evenimente' : 'evenimente') ?></span><?php endif; ?>
                    </span>
                </a>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="gss-sec">
            <h2 class="gss-h2">Cum îl dai la petrecere</h2>
            <div class="gss-steps">
                <div class="gss-step"><span class="gss-step__n">1</span><b>Alegi suma și scrii un mesaj</b><p>Poți semna „Moșul tău secret”, nu trebuie să-ți dai numele.</p></div>
                <div class="gss-step"><span class="gss-step__n">2</span><b>La „Cum ajunge” alegi „Îl trimit eu”</b><p>După plată primești un link, pe email și pe pagina comenzii.</p></div>
                <div class="gss-step"><span class="gss-step__n">3</span><b>În seara petrecerii îi trimiți linkul</b><p>Pe telefon se deschide o cutie cu fundă, apoi cardul, mesajul și codul.</p></div>
            </div>
            <p class="gss-alt">Preferi să ajungă singur? Alege „Pe email, într-o zi anume” și pune data petrecerii.</p>
        </section>

        <?php if ($picks): ?>
        <section class="gss-sec">
            <h2 class="gss-h2">Ce poate alege cu 100 de lei</h2>
            <div class="gci__list gss-picks">
                <?php foreach ($picks as $e):
                    $ts = !empty($e['starts_at']) ? strtotime(substr($e['starts_at'], 0, 10)) : null;
                    $when = $ts ? date('j', $ts) . ' ' . $months[(int) date('n', $ts) - 1] : ''; ?>
                <a class="gci__ev" href="/bilete/<?= $h($e['slug']) ?>">
                    <?php if (!empty($e['image'])): ?><img class="gci__img" src="<?= $h($e['image']) ?>" alt="" loading="lazy"><?php else: ?><span class="gci__img"></span><?php endif; ?>
                    <span class="gci__meta">
                        <span class="gci__name"><?= $h($e['name']) ?></span>
                        <span class="gci__when"><?= $h(implode(' · ', array_filter([$when, $e['venue_city'] ?? '']))) ?></span>
                        <span class="gci__price">de la <?= $h($fmt($e['price'])) ?> lei</span>
                    </span>
                </a>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <section class="gss-sec">
            <h2 class="gss-h2">Întrebări</h2>
            <div class="gss-faq">
                <?php foreach ($faqs as [$q, $a]): ?>
                <details class="gss-faq__item">
                    <summary><?= $h($q) ?><?= amb_gc_svg('arrow', 16, ' class="gss-faq__chev"') ?></summary>
                    <p><?= $h($a) ?></p>
                </details>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="gss-cta">
            <h2>Gata, ai rezolvat Secret Santa</h2>
            <a href="<?= $h($buy(100)) ?>" class="gcp-btn">Alege cardul <?= amb_gc_svg('arrow', 18) ?></a>
        </section>
    </main>

    <?php include 'includes/footer.php'; ?>
    <?php include 'includes/scripts.php'; ?>
</body>
</html>
