<?php
require_once dirname(__DIR__) . '/includes/config.php';
$pageTitle = 'Biletele mele';
$currentPage = 'tickets';
$cssBundle = 'account';
require_once dirname(__DIR__) . '/includes/head.php';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<link rel="stylesheet" href="<?= asset('assets/css/account-passes-tickets.css') ?>">
<style>
    @media print {
        .ab-stub { break-inside: avoid; page-break-inside: avoid; }
    }
</style>
<!-- QR desenat în pagină (codul biletului nu pleacă la un serviciu extern); aceeași bibliotecă ca aplicația de scanare -->
<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>

<?php require_once dirname(__DIR__) . '/includes/user-wrap.php'; ?>
    <div class="ab" id="tickets-root">
        <div class="ab-head">
            <div>
                <h1>Biletele mele</h1>
                <p class="sub num" id="tickets-summary">Se încarcă biletele...</p>
            </div>
            <button type="button" class="ab-btn" data-act="print-all">
                <svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 8V3h10v5M7 17H5a2 2 0 01-2-2v-5a2 2 0 012-2h14a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="7" y="14" width="10" height="7" rx="1"/></svg>
                Printează toate
            </button>
        </div>

        <div class="ab-tabs" role="tablist" id="tickets-tabs">
            <button type="button" role="tab" aria-selected="true" data-tab="upcoming">Viitoare<span class="n num" id="upcoming-count">0</span></button>
            <button type="button" role="tab" aria-selected="false" data-tab="past">Trecute<span class="n num" id="past-count">0</span></button>
        </div>

        <div id="tab-upcoming" class="ab" style="gap:20px"><p class="ab-loading">Se încarcă biletele...</p></div>
        <div id="tab-past" hidden></div>

        <div id="empty-state" class="ab-card ab-empty" hidden>
            <div class="ico"><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 8a2 2 0 002-2h14a2 2 0 002 2v2a2 2 0 000 4v2a2 2 0 00-2 2H5a2 2 0 00-2-2v-2a2 2 0 000-4z"/></svg></div>
            <b>Nu ai bilete încă</b>
            <p style="color:#64748B">Descoperă evenimente și cumpără primul tău bilet.</p>
            <a href="/evenimente" class="ab-btn primary">Descoperă evenimente</a>
            <?php require_once dirname(__DIR__) . '/includes/gift-card-ui.php'; ?>
            <?= amb_gc_promo('tickets_empty', ['src' => 'cont-gol']) ?>
        </div>
    </div>
<?php
require_once dirname(__DIR__) . '/includes/user-wrap-end.php';
require_once dirname(__DIR__) . '/includes/user-footer.php';
?>

<?php
$scriptsExtra = '<script defer src="' . asset('assets/js/pages/user-tickets.js') . '"></script>';
require_once dirname(__DIR__) . '/includes/scripts.php';
?>
