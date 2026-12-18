/* =============================================================================
 * Scan App — pages/vanzare.js (Sales / on-site POS)
 * -----------------------------------------------------------------------------
 * Mirrors tixello-app/src/screens/SalesScreen.js without NFC (Stripe Tap) and
 * without bank POS hardware integration — those are explicitly excluded for
 * the web version per the iteration 1 scope.
 *
 * Flow:
 *   1. Render entry ticket types (EventContext.ticketTypes filtered to
 *      is_entry_ticket = true).
 *   2. Operator taps + / - on each card to build a cart in local state.
 *   3. Cart bar appears at the bottom with running total (computed with the
 *      same commission rules as the mobile app: 'included' = price as-is,
 *      'added_on_top' = total * (1 + rate/100)).
 *   4. Tap "Plătește" → payment sheet (Numerar / Card POS).
 *   5. Both payment methods POST /orders with source='pos_app' and the
 *      default POS customer (pos@ambilet.ro), exactly like mobile does.
 *   6. After success: POST /orders/{id}/generate-claim-url → QR shown for the
 *      customer to scan with their phone to receive tickets by email.
 *      We poll GET /claim/{token}/status every 5s for up to 60s to reflect
 *      the claim being completed.
 *   7. If autoConfirmValid is on, immediately POST /orders/{id}/pos-complete
 *      to mark tickets as used (mirrors mobile auto check-in).
 *
 * Sales recorded in AppContext.addSale → updates shift turnover live.
 * ============================================================================= */
(function () {
  'use strict';

  function $(id) { return document.getElementById(id); }
  function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
  function escapeHtml(s) {
    if (s == null) return '';
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
  }
  function formatLei(amount) {
    var n = Number(amount) || 0;
    return n.toLocaleString('ro-RO', { maximumFractionDigits: 2 }) + ' lei';
  }
  function nowTime() {
    var d = new Date();
    return String(d.getHours()).padStart(2,'0') + ':' + String(d.getMinutes()).padStart(2,'0');
  }

  var dom = {};
  function collectDom() {
    dom.reportsOnly       = $('scanapp-reports-only');
    dom.salesMain         = $('scanapp-sales-main');
    dom.grid              = $('scanapp-ticket-grid');
    dom.recent            = $('scanapp-recent-sales');
    dom.cartBar           = $('scanapp-cart-bar');
    dom.cartCount         = $('scanapp-cart-count');
    dom.cartTotal         = $('scanapp-cart-total');
    dom.checkoutBtn       = $('scanapp-checkout-btn');
    dom.paymentSheet      = $('scanapp-payment-sheet');
    dom.cartPreview       = $('scanapp-cart-preview');
    dom.paymentCancel     = $('scanapp-payment-cancel');
    dom.successSheet      = $('scanapp-success-sheet');
    dom.successTitle      = $('scanapp-success-title');
    dom.successSubtitle   = $('scanapp-success-subtitle');
    dom.qrDisplay         = $('scanapp-qr-display');
    dom.qrHost            = $('scanapp-qr-host');
    dom.qrError           = $('scanapp-qr-error');
    dom.qrErrorText       = $('scanapp-qr-error-text');
    dom.qrRetry           = $('scanapp-qr-retry');
    dom.emailForm         = $('scanapp-email-form');
    dom.emailInput        = $('scanapp-email-input');
    dom.emailSend         = $('scanapp-email-send');
    dom.emailStatus       = $('scanapp-email-status');
    dom.claimStatus       = $('scanapp-claim-status');
    dom.successDone       = $('scanapp-success-done');
    dom.seatModal         = $('scanapp-seating-modal');
    dom.seatIframe        = $('scanapp-seating-iframe');
    dom.seatBack          = $('scanapp-seating-back');
    dom.seatLoading       = $('scanapp-seating-loading');
  }

  // ── Cart state ───────────────────────────────────────────────────────────
  var cart = [];                // [{ id, name, price, color, quantity, seatLabel? }]
  var selectedSeatUids = [];    // accumulates across multi-type seating sessions
  var selectedSeatDetails = []; // [{ uid, section, row, seat, ticket_type_id }]

  function cartCount() { return cart.reduce(function (n, i) { return n + i.quantity; }, 0); }
  function cartSubtotal() { return cart.reduce(function (n, i) { return n + Number(i.price) * i.quantity; }, 0); }
  function cartTotal() {
    var s = cartSubtotal();
    var c = EventContext.getState().eventCommission || {};
    if (c.mode === 'added_on_top' && c.rate > 0) {
      return s * (1 + Number(c.rate) / 100);
    }
    return s;
  }

  function isSeatedType(t) {
    var ev = EventContext.getState().selectedEvent;
    var eventHasSeating = !!(ev && (ev.has_seating === true || ev.seating_layout_id));
    return eventHasSeating && (t.has_seats === true || t.requires_seat_selection === true);
  }

  // ── Render ticket grid ───────────────────────────────────────────────────
  function renderGrid() {
    var s = EventContext.getState();
    var types = (s.ticketTypes && s.ticketTypes.length ? s.ticketTypes : s.allTicketTypes) || [];
    if (!types.length) {
      dom.grid.innerHTML = '<div class="scanapp-card scanapp-card--placeholder"><p class="scanapp-card__text">Nu există tipuri de bilete configurate pentru acest eveniment.</p></div>';
      return;
    }
    dom.grid.innerHTML = types.map(function (t) {
      var avail = t.available != null ? t.available : 0;
      var sold = avail <= 0;
      var price = Number(t.price || 0);
      var color = t.color || '#8B5CF6';
      var seated = isSeatedType(t);
      var qtyInCart = (cart.find(function (i) { return Number(i.id) === Number(t.id); }) || { quantity: 0 }).quantity;

      // Seated ticket type: replace the +/- control with a 'Selectează locuri'
      // button that opens an explanatory sheet (web version cannot drive the
      // interactive canvas seating widget in this iteration; redirects user
      // to Android APK for full seated POS flow).
      var actionBlock;
      if (seated) {
        actionBlock = '<button type="button" class="scanapp-btn scanapp-btn--primary" data-action="seated" ' + (sold ? 'disabled' : '') + ' style="font-size:11px; padding: 8px 10px; white-space:nowrap;">Locuri rezervate</button>';
      } else {
        var minus = qtyInCart > 0 ? '' : 'disabled';
        var plus  = sold || (avail > 0 && qtyInCart >= avail) ? 'disabled' : '';
        actionBlock = '<div class="scanapp-qty">' +
                        '<button type="button" class="scanapp-qty__btn" data-action="dec" ' + minus + '>−</button>' +
                        '<span class="scanapp-qty__value">' + qtyInCart + '</span>' +
                        '<button type="button" class="scanapp-qty__btn scanapp-qty__btn--add" data-action="inc" ' + plus + '>+</button>' +
                      '</div>';
      }

      var hint;
      if (sold) hint = 'Stoc epuizat';
      else if (seated) hint = avail.toLocaleString('ro-RO') + ' locuri disponibile';
      else hint = avail.toLocaleString('ro-RO') + ' disponibile';

      // Test POS ticket — auto-provisioned per event, purple TEST
      // badge, hint tells the operator it doesn't affect any real
      // report. See EventContext filter that lets it into ticketTypes.
      var isTest = !!(t.meta && t.meta.is_test);
      var testBadge = isTest
        ? ' <span style="display:inline-block; background:#8B5CF6; color:#fff; font-size:10px; font-weight:700; letter-spacing:0.4px; padding:2px 6px; border-radius:4px; margin-left:6px;">TEST</span>'
        : '';
      var testHint = isTest ? ' · nu se contorizează' : '';
      var testFrame = isTest
        ? ' style="border:1px solid #8B5CF6;"'
        : '';
      var effectiveColor = isTest ? '#8B5CF6' : color;

      return '' +
        '<div class="scanapp-ticket" data-id="' + escapeHtml(t.id) + '"' + testFrame + '>' +
          '<div class="scanapp-ticket__color" style="background:' + escapeHtml(effectiveColor) + ';"></div>' +
          '<div class="scanapp-ticket__body">' +
            '<div class="scanapp-ticket__name">' + escapeHtml(t.name) + testBadge + (seated ? ' <span style="font-size:10px; color:var(--scanapp-warning);">' + (window.ambIcon ? ambIcon('map-pin', '').replace('<svg', '<svg width="10" height="10"') : '') + ' cu loc</span>' : '') + '</div>' +
            '<div class="scanapp-ticket__price">' + escapeHtml(formatLei(price)) + '</div>' +
            '<div class="scanapp-ticket__hint">' + hint + escapeHtml(testHint) + '</div>' +
          '</div>' +
          actionBlock +
        '</div>';
    }).join('');

    $$('.scanapp-ticket').forEach(function (el) {
      var id = el.getAttribute('data-id');
      el.querySelectorAll('button[data-action]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var action = btn.getAttribute('data-action');
          var type = types.find(function (t) { return String(t.id) === String(id); });
          if (!type) return;
          if (action === 'seated') {
            openSeating(type);
            return;
          }
          var idx = cart.findIndex(function (i) { return Number(i.id) === Number(id); });
          if (action === 'inc') {
            // Refuse to mix test + real POS tickets in the same cart —
            // downstream vanzare payload flips source between pos_app
            // and pos_test based on cart contents, and any mixed cart
            // would land on one side or the other in a confusing way.
            var typeIsTest = !!(type.meta && type.meta.is_test);
            var cartHasTest = cart.length > 0 && cart.some(function (i) {
              return i && i.meta && i.meta.is_test === true;
            });
            var cartHasReal = cart.length > 0 && cart.some(function (i) {
              return !(i && i.meta && i.meta.is_test === true);
            });
            if ((typeIsTest && cartHasReal) || (!typeIsTest && cartHasTest)) {
              if (window.ScanApp && ScanApp.toast) {
                ScanApp.toast('Biletele TEST se vând separat. Golește coșul înainte.', 'warning');
              } else {
                alert('Biletele TEST se vând separat. Golește coșul înainte.');
              }
              return;
            }
            if (idx === -1) {
              // Preserve meta so processPayment can flip source based
              // on cart contents (see the isTestCart derivation there).
              cart.push({ id: type.id, name: type.name, price: Number(type.price || 0), color: type.color, quantity: 1, meta: type.meta });
            } else {
              cart[idx].quantity += 1;
            }
          } else if (action === 'dec') {
            if (idx !== -1) {
              cart[idx].quantity -= 1;
              if (cart[idx].quantity <= 0) cart.splice(idx, 1);
            }
          }
          renderGrid();
          renderCart();
        });
      });
    });
  }

  // ── Seating widget (iframe over /seating/embed) ──────────────────────────
  // Mirrors tixello-app/src/screens/SeatingMapScreen.js: same backend endpoint
  // (/organizer/seating/embed-token), same /seating/embed page, same
  // postMessage contract. The only difference vs mobile is iframe vs WebView.
  //
  // PERF P0/3: prefetch + warm-up the iframe in the background. When the page
  // loads and the selected event has seating, we fire the embed-token request
  // immediately and set iframe.src to the returned URL with display:none. The
  // canvas page + geometry JSON + Reverb handshake all happen while the user
  // is scrolling the ticket grid. When they finally tap 'Locuri rezervate',
  // we just reveal the (already-rendered) modal — instant.
  var seatingPrefetch = { url: null, eventId: null, loaded: false };

  function prefetchSeating() {
    if (!dom.seatIframe) return;
    var ev = EventContext.getState().selectedEvent;
    if (!ev) return;
    var hasSeating = !!(ev.has_seating === true || ev.seating_layout_id);
    if (!hasSeating) return;
    if (seatingPrefetch.eventId === ev.id && seatingPrefetch.url) return; // already prefetched

    // Token request is cheap (single signed-URL response, ~100 bytes); the
    // expensive part is the iframe loading the embed HTML + geometry.
    ScanAPI.post('/organizer/seating/embed-token', { event_id: ev.id })
      .then(function (resp) {
        var url = (resp && resp.data && resp.data.url) || (resp && resp.url) || null;
        if (!url) return;
        seatingPrefetch = { url: url, eventId: ev.id, loaded: false };
        // Eager-load — modal stays display:none but the iframe still
        // downloads + executes the embed page. By the time the operator
        // taps a seated ticket, the canvas is interactive.
        dom.seatIframe.src = url;
        var onLoad = function () { seatingPrefetch.loaded = true; };
        dom.seatIframe.addEventListener('load', onLoad, { once: true });
      })
      .catch(function () {
        // Silent failure — openSeating() falls back to the on-demand
        // request path, so the worst case is no-prefetch behavior.
      });
  }

  function openSeating(type) {
    var ev = EventContext.getState().selectedEvent;
    if (!ev) { ScanApp.toast('Niciun eveniment selectat.', 'warning'); return; }

    // Fast path: we already prefetched the iframe for this event.
    if (seatingPrefetch.url && seatingPrefetch.eventId === ev.id) {
      // Defensive: if anything else (legacy code, browser quirk) blanked the
      // iframe between prefetch and now, force-reload the prefetched URL.
      var currentSrc = dom.seatIframe.getAttribute('src') || '';
      if (!currentSrc || currentSrc === 'about:blank' || currentSrc.indexOf(seatingPrefetch.url) === -1) {
        seatingPrefetch.loaded = false;
        dom.seatIframe.src = seatingPrefetch.url;
        dom.seatIframe.addEventListener('load', function () {
          seatingPrefetch.loaded = true;
          dom.seatLoading.hidden = true;
        }, { once: true });
      }
      dom.seatLoading.hidden = seatingPrefetch.loaded;
      dom.seatModal.classList.add('scanapp-seating-modal--open');
      if (!seatingPrefetch.loaded) {
        // Still loading in background — hide spinner once it's done.
        dom.seatIframe.addEventListener('load', function () {
          dom.seatLoading.hidden = true;
        }, { once: true });
      }
      return;
    }

    // Slow path: prefetch wasn't done (no seating? cold visit? cache miss?).
    dom.seatIframe.src = 'about:blank';
    dom.seatLoading.hidden = false;
    dom.seatModal.classList.add('scanapp-seating-modal--open');

    ScanAPI.post('/organizer/seating/embed-token', {
      event_id:        ev.id,
      ticket_type_id:  type ? type.id : null
    }).then(function (resp) {
      var data = (resp && resp.data) || resp || {};
      var url = data.url;
      if (!url) {
        ScanApp.toast('Token-ul pentru harta locurilor nu a fost emis.', 'danger');
        closeSeating();
        return;
      }
      dom.seatIframe.src = url;
      dom.seatLoading.hidden = false;
      dom.seatIframe.onload = function () { dom.seatLoading.hidden = true; };
      // Cache for any subsequent open in this session.
      seatingPrefetch = { url: url, eventId: ev.id, loaded: false };
    }).catch(function (err) {
      console.error('[vanzare] seating embed-token error:', err);
      ScanApp.toast((err && err.message) || 'Nu am putut deschide harta locurilor.', 'danger');
      closeSeating();
    });
  }

  function closeSeating() {
    dom.seatModal.classList.remove('scanapp-seating-modal--open');
    // IMPORTANT: do NOT clear iframe.src on close. The prefetched embed page
    // stays alive in the background so the next 'Locuri rezervate' tap is
    // instant. Reloading the src here would defeat the whole P0/3 prefetch
    // optimisation AND leave the modal blank on second open (user-reported
    // bug). Iframe src is only reset when:
    //   - the event changes (event-selected handler invalidates seatingPrefetch)
    //   - the page navigates away (browser cleans up automatically)
  }

  function bindSeatingMessages() {
    window.addEventListener('message', function (event) {
      // Only accept messages from the iframe we just opened.
      if (!dom.seatIframe || event.source !== dom.seatIframe.contentWindow) return;
      var msg = event.data;
      if (typeof msg === 'string') {
        try { msg = JSON.parse(msg); } catch (e) { return; }
      }
      if (!msg || typeof msg !== 'object') return;

      switch (msg.type) {
        case 'ready':
          dom.seatLoading.hidden = true;
          break;
        case 'cancel':
          closeSeating();
          break;
        case 'confirm':
          handleSeatingConfirm(msg);
          break;
        default:
          // ignore unknown messages
      }
    });
  }

  function handleSeatingConfirm(msg) {
    // msg: { cartItems: [...], seatUids: [...], selectedSeats: [...] }
    var incoming = Array.isArray(msg.cartItems) ? msg.cartItems : [];
    incoming.forEach(function (newItem) {
      var existing = cart.find(function (i) { return Number(i.id) === Number(newItem.id); });
      if (existing) {
        existing.quantity += (newItem.quantity || 1);
      } else {
        cart.push({
          id: newItem.id,
          name: newItem.name,
          price: Number(newItem.price || 0),
          color: newItem.color || '#8B5CF6',
          quantity: newItem.quantity || 1
        });
      }
    });
    if (Array.isArray(msg.seatUids))    selectedSeatUids    = selectedSeatUids.concat(msg.seatUids);
    if (Array.isArray(msg.selectedSeats)) selectedSeatDetails = selectedSeatDetails.concat(msg.selectedSeats);

    closeSeating();
    renderGrid();
    renderCart();
  }

  function renderCart() {
    var count = cartCount();
    var total = cartTotal();
    if (count === 0) {
      dom.cartBar.classList.remove('scanapp-cart-bar--open');
      return;
    }
    dom.cartCount.textContent = count + ' bilet' + (count === 1 ? '' : 'e');
    dom.cartTotal.textContent = formatLei(total);
    dom.cartBar.classList.add('scanapp-cart-bar--open');
  }

  function renderCartPreview() {
    var rows = cart.map(function (i) {
      return '<div class="scanapp-sheet__row">' +
               '<div class="scanapp-sheet__row-color" style="background:' + escapeHtml(i.color || '#8B5CF6') + ';"></div>' +
               '<div class="scanapp-sheet__row-body">' +
                 '<div class="scanapp-sheet__row-name">' + escapeHtml(i.name) + '</div>' +
                 '<div class="scanapp-sheet__row-sub">' + i.quantity + ' × ' + escapeHtml(formatLei(i.price)) + '</div>' +
               '</div>' +
               '<div class="scanapp-sheet__row-value">' + escapeHtml(formatLei(i.price * i.quantity)) + '</div>' +
             '</div>';
    }).join('');
    var commission = EventContext.getState().eventCommission || {};
    if (commission.mode === 'added_on_top' && commission.rate > 0) {
      var fee = cartSubtotal() * Number(commission.rate) / 100;
      rows += '<div class="scanapp-sheet__row">' +
                '<div class="scanapp-sheet__row-body"><div class="scanapp-sheet__row-name">Comision</div>' +
                '<div class="scanapp-sheet__row-sub">' + commission.rate + '%</div></div>' +
                '<div class="scanapp-sheet__row-value">' + escapeHtml(formatLei(fee)) + '</div></div>';
    }
    rows += '<div class="scanapp-sheet__row">' +
              '<div class="scanapp-sheet__row-body"><div class="scanapp-sheet__row-name">Total</div></div>' +
              '<div class="scanapp-sheet__row-value">' + escapeHtml(formatLei(cartTotal())) + '</div>' +
            '</div>';
    dom.cartPreview.innerHTML = rows;
  }

  // ── Recent sales rendering ───────────────────────────────────────────────
  function renderRecentSales() {
    var ev = EventContext.getState().selectedEvent;
    if (!ev) return;
    var list = AppContext.getRecentSales(ev.id) || [];
    if (!list.length) {
      dom.recent.innerHTML = '<div class="scanapp-card scanapp-card--placeholder"><p class="scanapp-card__text">Nu există vânzări înregistrate în această tură.</p></div>';
      return;
    }
    // Total badge in header (sum of recent sales — what the operator
    // collected in this shift).
    var totalCollected = list.reduce(function (n, s) { return n + (Number(s.total) || 0); }, 0);
    var totalBadge = $('scanapp-sales-total-badge');
    if (totalBadge) totalBadge.textContent = formatLei(totalCollected);

    dom.recent.innerHTML = list.slice(0, 10).map(function (s) {
      var cashIcon = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>';
      var cardIcon = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>';
      var iconCls = s.paymentMethod === 'cash' ? 'scanapp-recent-sale__icon--cash' : 'scanapp-recent-sale__icon--card';
      var icon = s.paymentMethod === 'cash' ? cashIcon : cardIcon;
      var desc = (s.items || []).map(function (i) { return i.quantity + 'x ' + i.name; }).join(', ') || 'Vânzare';
      return '<div class="scanapp-recent-sale">' +
               '<div class="scanapp-recent-sale__icon ' + iconCls + '">' + icon + '</div>' +
               '<div class="scanapp-recent-sale__info">' +
                 '<div class="scanapp-recent-sale__desc">' + escapeHtml(desc) + '</div>' +
                 '<div class="scanapp-recent-sale__time">' + nowTimeFromMs(s.time) + '</div>' +
               '</div>' +
               '<div class="scanapp-recent-sale__amount">' + escapeHtml(formatLei(s.total)) + '</div>' +
             '</div>';
    }).join('');
  }
  function nowTimeFromMs(ms) {
    try {
      var d = new Date(ms);
      return String(d.getHours()).padStart(2,'0') + ':' + String(d.getMinutes()).padStart(2,'0');
    } catch (e) { return ''; }
  }

  // ── Payment flow ─────────────────────────────────────────────────────────
  function openPaymentSheet() {
    if (!cart.length) return;
    renderCartPreview();
    dom.paymentSheet.classList.add('scanapp-sheet-backdrop--open');
  }
  function closePaymentSheet() {
    dom.paymentSheet.classList.remove('scanapp-sheet-backdrop--open');
  }

  function openSuccessSheet(title, subtitle) {
    dom.successTitle.textContent = title || 'Plată reușită';
    dom.successSubtitle.textContent = subtitle || 'Comandă finalizată.';
    dom.qrDisplay.hidden = true;
    dom.claimStatus.hidden = true;
    lastOrderId = null;
    if (dom.qrError) dom.qrError.hidden = true;
    if (dom.emailForm) {
      dom.emailForm.hidden = true;
      dom.emailInput.value = '';
      dom.emailSend.disabled = false;
      dom.emailStatus.hidden = true;
    }
    dom.successDone.textContent = 'Finalizează';
    dom.successSheet.classList.add('scanapp-sheet-backdrop--open');
  }
  function closeSuccessSheet() {
    dom.successSheet.classList.remove('scanapp-sheet-backdrop--open');
    if (claimPollTimer) { clearInterval(claimPollTimer); claimPollTimer = null; }
  }

  function processPayment(method) {
    if (!cart.length) return;
    var event = EventContext.getState().selectedEvent;
    if (!event) {
      ScanApp.toast('Niciun eveniment selectat.', 'danger');
      return;
    }

    var subtotal = cartSubtotal();
    var total    = cartTotal();
    var commission = EventContext.getState().eventCommission || {};

    // A test-only cart routes to source = 'pos_test' so the backend's
    // exclusion path drops it from Vânzări, decont, admin_new_order
    // email, and every downstream report. Mixing test + real is
    // prevented in the addToCart flow further up; here we just derive
    // the source from what's actually in the cart.
    var isTestCart = cart.length > 0 && cart.every(function (i) {
      return i && i.meta && i.meta.is_test === true;
    });

    var payload = {
      event_id: event.id,
      payment_method: method,
      source: isTestCart ? 'pos_test' : 'pos_app',
      sold_by: (ScanAuth.getTeamMember() && ScanAuth.getTeamMember().name) ||
               (ScanAuth.getOrganizer() && ScanAuth.getOrganizer().name) || 'POS',
      customer: {
        email: isTestCart ? 'test-pos@ambilet.ro' : 'pos@ambilet.ro',
        first_name: isTestCart ? 'TEST' : 'POS',
        last_name: method === 'cash' ? 'Numerar' : 'Card'
      },
      tickets: cart.map(function (i) {
        return { ticket_type_id: i.id, quantity: i.quantity };
      })
    };
    // Include seat UIDs for seated ticket types — mirrors the mobile payload
    // (tixello-app/src/screens/SalesScreen.js line 576).
    if (selectedSeatUids.length > 0) {
      payload.seat_uids = selectedSeatUids.slice();
    }

    closePaymentSheet();
    openSuccessSheet('Se procesează…', 'Așteaptă confirmarea sistemului.');

    ScanAPI.post('/orders', payload).then(function (resp) {
      if (!resp || resp.success === false) {
        throw new Error((resp && resp.message) || 'Comanda nu a putut fi creată.');
      }
      var orderData = (resp.data && resp.data.order) || resp.data || {};
      onOrderCreated(orderData, method, total);
    }).catch(function (err) {
      console.error('[vanzare] order error:', err);
      var msg = (err && err.message) || 'Eroare la creare comandă.';
      dom.successTitle.textContent = 'Plată eșuată';
      dom.successSubtitle.textContent = msg;
      ScanApp.toast(msg, 'danger');
    });
  }

  var claimPollTimer = null;

  function isVenue() { return !!(window.SCAN_APP && window.SCAN_APP.venue); }

  // Doar in ziua evenimentului: un bilet vandut in avans nu trebuie sa apara deja intrat.
  function autoValidateSales() {
    var ev = EventContext.getState().selectedEvent;
    return isVenue()
      ? AppContext.isVenueAutoValidateOn(ev)
      : AppContext.get('autoConfirmValid') === true && AppContext.isEventDay(ev);
  }

  var autoValidatePromptDismissedFor = null;
  function renderAutoValidatePrompt() {
    var box = $('scanapp-autovalidate-prompt');
    if (!box) return;
    var ev = EventContext.getState().selectedEvent;
    var show = isVenue() && !!ev && AppContext.isEventDay(ev) && !AppContext.isVenueAutoValidateOn(ev)
      && String(autoValidatePromptDismissedFor) !== String(ev.id);
    box.hidden = !show;
  }

  function onOrderCreated(orderData, method, total) {
    dom.successTitle.textContent = 'Plată reușită';
    dom.successSubtitle.textContent = 'Comandă #' + (orderData.id || '?') + ' · ' + formatLei(total);

    // Record sale
    var ev = EventContext.getState().selectedEvent;
    var saleEntry = {
      id: orderData.id,
      total: total,
      paymentMethod: method,
      items: cart.slice(),
      time: Date.now()
    };
    if (ev) AppContext.addSale(ev.id, saleEntry);

    // QR pentru client + trimitere pe email
    if (orderData.id) {
      lastOrderId = orderData.id;
      if (dom.emailForm) dom.emailForm.hidden = false;
      loadClaimQR(orderData.id);

      // Auto-check-in (if setting enabled and we're on cash/card). Without
      // auto_checkin the server only completes the order and checks nothing in.
      if (autoValidateSales()) {
        var tm = ScanAuth.getTeamMember && ScanAuth.getTeamMember();
        var body = { auto_checkin: true };
        // Venue owner: the server labels the check-in with the venue name.
        if (!isVenue()) {
          body.checked_in_by = (tm && tm.name) || (ScanAuth.getOrganizer() && ScanAuth.getOrganizer().name) || 'POS';
        }
        ScanAPI.post('/orders/' + orderData.id + '/pos-complete', body).catch(function () {});
      }
    }

    // Clear cart + seat selections, refresh recent sales
    cart = [];
    selectedSeatUids = [];
    selectedSeatDetails = [];
    renderGrid();
    renderCart();
    renderRecentSales();

    // Refresh stats
    if (window.EventContext) EventContext.refreshStats();
  }

  var lastOrderId = null;

  // Fara QR operatorul vedea doar „Plata reusita”; acum vede si de ce.
  function loadClaimQR(orderId) {
    if (dom.qrError) dom.qrError.hidden = true;
    ScanAPI.post('/orders/' + orderId + '/generate-claim-url').then(function (claimResp) {
      if (orderId !== lastOrderId) return;
      var d = (claimResp && claimResp.data) || claimResp || {};
      if (!d.claim_url) throw new Error((claimResp && claimResp.message) || 'Serverul nu a trimis linkul QR.');
      renderQR(d.claim_url);
      dom.qrDisplay.hidden = false;
      if (d.token) startClaimPolling(d.token);
    }).catch(function (e) {
      console.warn('[vanzare] generate-claim-url failed:', e);
      if (orderId !== lastOrderId || !dom.qrError) return;
      dom.qrErrorText.textContent = 'Codul QR nu a putut fi generat' + (e && e.message ? ': ' + e.message : '.');
      dom.qrError.hidden = false;
    });
  }

  function sendTicketsByEmail(ev) {
    if (ev) ev.preventDefault();
    var email = (dom.emailInput.value || '').trim();
    if (!lastOrderId || !email) return;
    if (!dom.emailInput.checkValidity()) {
      dom.emailStatus.textContent = 'Adresa de email nu e validă.';
      dom.emailStatus.hidden = false;
      return;
    }
    var orderId = lastOrderId;
    dom.emailSend.disabled = true;
    dom.emailStatus.textContent = 'Se trimite…';
    dom.emailStatus.hidden = false;
    ScanAPI.post('/orders/' + orderId + '/send-tickets', { email: email }).then(function () {
      if (orderId !== lastOrderId) return;
      dom.emailStatus.textContent = 'Biletele au fost trimise la ' + email + '.';
      ScanApp.toast('Bilete trimise pe email.', 'success');
      if (claimPollTimer) { clearInterval(claimPollTimer); claimPollTimer = null; }
      dom.claimStatus.hidden = true;
    }).catch(function (e) {
      if (orderId !== lastOrderId) return;
      dom.emailSend.disabled = false;
      dom.emailStatus.textContent = (e && e.message) || 'Emailul nu a putut fi trimis. Încearcă din nou.';
    });
  }

  function renderQR(text) {
    if (!dom.qrHost) return;
    if (typeof qrcode !== 'function') {
      console.warn('[vanzare] qrcode-generator lib not loaded yet — retrying in 300ms');
      setTimeout(function () { renderQR(text); }, 300);
      return;
    }
    try {
      // qrcode-generator API: qrcode(typeNumber, errorCorrectionLevel)
      // typeNumber=0 means auto-pick smallest fit; 'M' = 15% recovery.
      var qr = qrcode(0, 'M');
      qr.addData(text);
      qr.make();
      // Render at 5px per cell, 4 cell quiet zone → ~220px for typical URLs.
      var cell = 5;
      var margin = 4;
      var moduleCount = qr.getModuleCount();
      var size = (moduleCount + margin * 2) * cell;
      var svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' + size + '" height="' + size +
                '" viewBox="0 0 ' + size + ' ' + size + '" shape-rendering="crispEdges">' +
                '<rect width="100%" height="100%" fill="#fff"/>';
      for (var r = 0; r < moduleCount; r++) {
        for (var c = 0; c < moduleCount; c++) {
          if (qr.isDark(r, c)) {
            var x = (c + margin) * cell;
            var y = (r + margin) * cell;
            svg += '<rect x="' + x + '" y="' + y + '" width="' + cell + '" height="' + cell + '" fill="#000"/>';
          }
        }
      }
      svg += '</svg>';
      dom.qrHost.innerHTML = svg;
    } catch (e) {
      console.error('[vanzare] renderQR threw:', e);
      dom.qrHost.innerHTML = '<p style="color:#111; font-size:11px;">Eroare la generarea QR. Folosește link-ul direct.</p>';
    }
  }

  function startClaimPolling(token) {
    if (claimPollTimer) clearInterval(claimPollTimer);
    var attempts = 0;
    dom.claimStatus.hidden = false;
    dom.claimStatus.textContent = 'Aștept ca clientul să scaneze QR-ul…';
    claimPollTimer = setInterval(function () {
      attempts++;
      if (attempts > 12) { // 60s
        clearInterval(claimPollTimer);
        claimPollTimer = null;
        dom.claimStatus.textContent = 'Polling oprit după 60s. Biletele au fost generate, clientul le poate accesa oricând prin QR.';
        return;
      }
      ScanAPI.get('/claim/' + token + '/status').then(function (resp) {
        var d = (resp && resp.data) || resp || {};
        // Same signal as the Android app: the customer filled in an email.
        if (d.has_email || d.is_claimed) {
          dom.claimStatus.classList.add('scanapp-claim-status--ok');
          dom.claimStatus.textContent = '✓ Biletele au fost trimise pe email.';
          clearInterval(claimPollTimer);
          claimPollTimer = null;
        }
      }).catch(function () { /* ignore */ });
    }, 5000);
  }

  // ── Reports-only switch ──────────────────────────────────────────────────
  function reflectReportsOnly() {
    var on = window.EventContext && EventContext.isReportsOnlyMode();
    dom.reportsOnly.hidden = !on;
    dom.salesMain.style.display = on ? 'none' : '';
    if (on) dom.cartBar.classList.remove('scanapp-cart-bar--open');
  }

  // ── Wire up ──────────────────────────────────────────────────────────────
  function init() {
    collectDom();
    if (!dom.grid) return;

    dom.checkoutBtn.addEventListener('click', openPaymentSheet);
    dom.paymentCancel.addEventListener('click', closePaymentSheet);
    dom.paymentSheet.addEventListener('click', function (e) { if (e.target === dom.paymentSheet) closePaymentSheet(); });
    dom.successDone.addEventListener('click', closeSuccessSheet);
    if (dom.emailForm) dom.emailForm.addEventListener('submit', sendTicketsByEmail);
    if (dom.qrRetry) dom.qrRetry.addEventListener('click', function () { if (lastOrderId) loadClaimQR(lastOrderId); });
    dom.successSheet.addEventListener('click', function (e) { if (e.target === dom.successSheet) closeSuccessSheet(); });

    $$('[data-method]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var method = btn.getAttribute('data-method');
        processPayment(method);
      });
    });

    bindSeatingMessages();
    if (dom.seatBack) dom.seatBack.addEventListener('click', closeSeating);

    var avOn = $('scanapp-autovalidate-on');
    var avLater = $('scanapp-autovalidate-later');
    if (avOn) avOn.addEventListener('click', function () {
      AppContext.setVenueAutoValidate(true);
      ScanApp.toast('Autovalidarea biletelor e activă azi.', 'success');
    });
    if (avLater) avLater.addEventListener('click', function () {
      var ev = EventContext.getState().selectedEvent;
      autoValidatePromptDismissedFor = ev ? ev.id : null;
      renderAutoValidatePrompt();
    });

    if (window.EventContext) {
      EventContext.subscribe('event-selected', function () {
        cart = [];
        selectedSeatUids = [];
        selectedSeatDetails = [];
        // Invalidate the warm iframe — it was scoped to the previous event.
        seatingPrefetch = { url: null, eventId: null, loaded: false };
        if (dom.seatIframe) dom.seatIframe.src = 'about:blank';
        renderGrid();
        renderCart();
        renderRecentSales();
        reflectReportsOnly();
        renderAutoValidatePrompt();
        prefetchSeating(); // re-warm for the new event
      });
      EventContext.subscribe('ticket-types-updated', function () {
        renderGrid();
      });
      reflectReportsOnly();
      renderGrid();
      renderRecentSales();
      renderAutoValidatePrompt();
      // Initial warm-up for the current event (covers SWR-hydrated state where
      // event-selected may have fired before this subscription was attached).
      prefetchSeating();
    }

    if (window.AppContext) {
      AppContext.subscribe('sale-added', function () { renderRecentSales(); });
      AppContext.subscribe('settings-change', function (e) {
        if (e.detail && e.detail.key === 'venueAutoValidate') renderAutoValidatePrompt();
      });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
