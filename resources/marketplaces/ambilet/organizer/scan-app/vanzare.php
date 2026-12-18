<?php
$scanPage      = 'vanzare';
$scanPageTitle = 'Vânzare';
require __DIR__ . '/_layout.php';
?>
<section class="scanapp-section">

  <!-- Reports-only -->
  <div class="scanapp-card" id="scanapp-reports-only" hidden>
    <div class="scanapp-card__title">Eveniment trecut</div>
    <p class="scanapp-card__text">Acest eveniment s-a încheiat. Vânzarea on-site nu mai este disponibilă.</p>
    <div class="scanapp-result__actions">
      <a class="scanapp-btn scanapp-btn--primary" href="<?= $scanVenue ? '/venue/scan-vechi/evenimente' : '/organizator/scan-vechi/rapoarte' ?>"><?= $scanVenue ? 'Alege alt eveniment' : 'Vezi rapoarte' ?></a>
    </div>
  </div>

  <!-- Ticket grid -->
  <div id="scanapp-sales-main">
    <?php if ($scanVenue): ?>
    <!-- Venue owner, event day: Autovalidare bilete prompt (vanzare.js) -->
    <div class="scanapp-card" id="scanapp-autovalidate-prompt" hidden style="background: rgba(245,158,11,0.08); border-color: rgba(245,158,11,0.35);">
      <div class="scanapp-card__title">Activează Autovalidarea biletelor</div>
      <p class="scanapp-card__text">
        Azi e ziua evenimentului. Cu Autovalidarea pornită, biletele vândute aici la intrare
        (numerar sau card POS) se marchează automat ca validate, deci clientul intră direct,
        fără să mai fie scanat, iar vânzarea la intrare merge mai repede. Rămâne activă doar azi
        și o poți opri oricând din Setări.
      </p>
      <div class="scanapp-result__actions">
        <button type="button" class="scanapp-btn scanapp-btn--primary" id="scanapp-autovalidate-on">Activează acum</button>
        <button type="button" class="scanapp-btn" id="scanapp-autovalidate-later">Mai târziu</button>
      </div>
    </div>
    <?php endif; ?>
    <div class="scanapp-section-title">Tipuri de bilete</div>
    <div class="scanapp-ticket-grid" id="scanapp-ticket-grid">
      <div class="scanapp-card scanapp-card--placeholder">
        <p class="scanapp-card__text">Se încarcă tipurile de bilete…</p>
      </div>
    </div>

    <div class="scanapp-sales-today-header">
      <div class="scanapp-section-title">Vânzări Azi</div>
      <div class="scanapp-sales-total-badge" id="scanapp-sales-total-badge">0 lei</div>
    </div>
    <div class="scanapp-recent-sales" id="scanapp-recent-sales">
      <div class="scanapp-card scanapp-card--placeholder">
        <p class="scanapp-card__text">Nu există vânzări înregistrate în această tură.</p>
      </div>
    </div>
  </div>

  <p class="scanapp-card__text scanapp-card__text--muted" style="margin-top: 16px;">
    <b>Notă:</b> versiunea web nu suportă plata prin NFC (Stripe Tap) sau conexiune cu POS bancar fizic.
    Folosește versiunea Android pentru aceste funcționalități. Aplicația web acceptă plată cu numerar
    sau confirmare manuală pe terminal POS.
  </p>

</section>

<!-- Sticky cart bar -->
<div class="scanapp-cart-bar" id="scanapp-cart-bar">
  <div class="scanapp-cart-bar__summary">
    <div class="scanapp-cart-bar__count" id="scanapp-cart-count">0 bilete</div>
    <div class="scanapp-cart-bar__total" id="scanapp-cart-total">0 lei</div>
  </div>
  <button type="button" class="scanapp-btn scanapp-btn--primary" id="scanapp-checkout-btn">Plătește</button>
</div>

<!-- Payment sheet -->
<div class="scanapp-sheet-backdrop" id="scanapp-payment-sheet" role="dialog" aria-modal="true">
  <div class="scanapp-sheet">
    <div class="scanapp-sheet__handle"></div>
    <h2 class="scanapp-sheet__title">Alege metoda de plată</h2>
    <div id="scanapp-cart-preview" style="margin-bottom: 14px;"></div>
    <div class="scanapp-payment-options">
      <button type="button" class="scanapp-payment-btn scanapp-payment-btn--primary" data-method="cash">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/></svg>
        Numerar
      </button>
      <button type="button" class="scanapp-payment-btn" data-method="card">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
        Card POS
      </button>
    </div>
    <p class="scanapp-card__text scanapp-card__text--muted" style="margin-top: 12px;">
      Pentru plata cu card: confirmă încasarea pe terminalul tău POS bancar, apoi apasă <b>Card POS</b>.
    </p>
    <hr class="scanapp-divider">
    <button type="button" class="scanapp-btn scanapp-btn--block" id="scanapp-payment-cancel">Anulează</button>
  </div>
</div>

<!-- Success / QR sheet -->
<div class="scanapp-sheet-backdrop" id="scanapp-success-sheet" role="dialog" aria-modal="true">
  <div class="scanapp-sheet">
    <div class="scanapp-sheet__handle"></div>
    <h2 class="scanapp-sheet__title" id="scanapp-success-title">Plată reușită</h2>
    <p class="scanapp-card__text" id="scanapp-success-subtitle">Comandă finalizată.</p>
    <div class="scanapp-qr-display" id="scanapp-qr-display" hidden>
      <div id="scanapp-qr-host" style="width: 220px; height: 220px; display: flex; align-items: center; justify-content: center;"></div>
      <p class="scanapp-qr-display__hint">Clientul scanează acest cod cu telefonul pentru a primi biletele pe email.</p>
    </div>
    <div class="scanapp-claim-status" id="scanapp-claim-status" hidden>Aștept claim…</div>
    <div id="scanapp-qr-error" class="scanapp-claim-status" hidden>
      <span id="scanapp-qr-error-text">Codul QR nu a putut fi generat.</span>
      <button type="button" class="scanapp-btn scanapp-btn--block" id="scanapp-qr-retry" style="margin-top:8px;">Reîncearcă QR</button>
    </div>
    <form id="scanapp-email-form" hidden style="margin-top:12px;">
      <label for="scanapp-email-input" class="scanapp-card__text" style="display:block;margin-bottom:6px;">Trimite biletele pe email</label>
      <input type="email" id="scanapp-email-input" class="scanapp-input" placeholder="email@client.ro" autocomplete="off" inputmode="email" required>
      <button type="submit" class="scanapp-btn scanapp-btn--primary scanapp-btn--block" id="scanapp-email-send" style="margin-top:8px;">Trimite pe email</button>
      <p class="scanapp-card__text" id="scanapp-email-status" hidden style="margin-top:8px;"></p>
    </form>
    <hr class="scanapp-divider">
    <button type="button" class="scanapp-btn scanapp-btn--primary scanapp-btn--block" id="scanapp-success-done">Finalizează</button>
  </div>
</div>

<div class="scanapp-seating-modal" id="scanapp-seating-modal" role="dialog" aria-modal="true">
  <div class="scanapp-seating-modal__inner">
    <div class="scanapp-seating-modal__header">
      <button type="button" class="scanapp-seating-modal__back" id="scanapp-seating-back">‹ Înapoi</button>
      <div class="scanapp-seating-modal__title">Selectează locuri</div>
      <span style="width: 64px;"></span>
    </div>
    <div class="scanapp-seating-modal__body">
      <div class="scanapp-seating-modal__loading" id="scanapp-seating-loading">
        <p style="color:#9CA3AF; font-size:13px;">Se pregătește harta…</p>
      </div>
      <iframe class="scanapp-seating-modal__iframe" id="scanapp-seating-iframe" allow="autoplay; fullscreen" referrerpolicy="strict-origin-when-cross-origin"></iframe>
    </div>
  </div>
</div>

<!-- QR generator: qrcode-generator (kazuhikoarase) — small, no deps, stable CDN. -->
<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js" defer></script>
<?php $scanPageScript = 'vanzare.js'; require __DIR__ . '/_layout_end.php'; ?>
