// Dictionar de traduceri pentru pagina /multumim. Locale-ul e citit prima data
// din ?lang= (preservat din checkout), fallback pe order.locale la load, fallback
// final pe cookie ambilet_locale_leisure. Cand locale === 'ro', translations nu
// se aplica -> HTML-ul PHP ramane RO neschimbat.
const THANK_YOU_I18N = {
    ro: {
        step_cart: 'Coș', step_checkout: 'Checkout', step_confirm: 'Confirmare',
        order_number: 'Comandă',
        payment_processed: 'Plata a fost procesată!',
        tickets_printing: 'Biletele tale se printează...',
        tickets_ready: 'Biletele tale sunt gata!',
        loading: 'Se încarcă...',
        swipe_hint: 'Glisează pentru a vedea toate biletele',
        tickets_sent_email: 'Biletele au fost trimise pe email',
        order_details: 'Detalii comandă',
        status_confirmed: 'Confirmată',
        tickets_purchased: 'Bilete achiziționate',
        payment_method: 'Metoda de plată',
        bank_card: 'Card bancar',
        payment_summary: 'Sumar plată',
        points_earned: 'Ai câștigat puncte!',
        new_balance: 'Sold nou',
        points: 'puncte',
        print_tickets: 'Printează biletele',
        print_or_pdf: 'Printează sau salvează ca PDF',
        add_to_calendar: 'Adaugă în calendar',
        share_with_friends: 'Spune-le și prietenilor despre eveniment!',
        back_to_home: 'Înapoi la pagina principală',
        // Dinamice (folosite in renderOrderData)
        tickets_are_ready: 'Biletele sunt gata!',
        your_email: 'Email-ul tău',
        tickets_singular: 'bilet',
        tickets_plural: 'bilete',
        for_event: 'pentru',
        event: 'eveniment',
        no_tickets: 'Nu există bilete',
        tickets_in_email: 'Biletele au fost trimise pe email',
        subtotal: 'Subtotal',
        service_fee: 'Comision serviciu',
        return_fee: 'Taxa de retur',
        vat_included: 'din care TVA',
        discount: 'Reducere',
        total: 'Total',
        // Failed / Pending
        payment_failed: 'Plata nu a fost procesată',
        payment_failed_desc: 'Din păcate, plata nu a putut fi finalizată. Te rugăm să verifici datele cardului și să încerci din nou.',
        status_failed: 'Eșuată',
        payment_pending: 'Plata este în procesare',
        payment_pending_desc: 'Plata ta este în curs de verificare. Vei primi biletele pe email imediat ce plata este confirmată.',
        email_after_confirmation: 'Vei primi biletele pe email după confirmarea plății',
        status_pending: 'În așteptare',
        // Order not found
        order_not_found: 'Comanda nu a fost gasita',
        order_not_found_desc: 'Nu am putut gasi informatii despre aceasta comanda. Verifica numarul comenzii sau contacteaza suportul.',
    },
    hu: {
        step_cart: 'Kosár', step_checkout: 'Fizetés', step_confirm: 'Megerősítés',
        order_number: 'Rendelés',
        payment_processed: 'A fizetés sikeresen feldolgozva!',
        tickets_printing: 'A jegyek nyomtatása folyamatban...',
        tickets_ready: 'A jegyeid készen állnak!',
        loading: 'Betöltés...',
        swipe_hint: 'Húzd az ujjad az összes jegy megtekintéséhez',
        tickets_sent_email: 'A jegyeket elküldtük emailben',
        order_details: 'Rendelés részletei',
        status_confirmed: 'Megerősítve',
        tickets_purchased: 'Megvásárolt jegyek',
        payment_method: 'Fizetési mód',
        bank_card: 'Bankkártya',
        payment_summary: 'Fizetési összefoglaló',
        points_earned: 'Pontokat szereztél!',
        new_balance: 'Új egyenleg',
        points: 'pont',
        print_tickets: 'Jegyek nyomtatása',
        print_or_pdf: 'Nyomtatás vagy PDF mentés',
        add_to_calendar: 'Naptárhoz adás',
        share_with_friends: 'Meséld el a barátaidnak is az eseményről!',
        back_to_home: 'Vissza a főoldalra',
        tickets_are_ready: 'A jegyek készen állnak!',
        your_email: 'Az email címed',
        tickets_singular: 'jegy',
        tickets_plural: 'jegy',
        for_event: 'esemény:',
        event: 'esemény',
        no_tickets: 'Nincsenek jegyek',
        tickets_in_email: 'A jegyeket e-mailben elküldtük',
        subtotal: 'Részösszeg',
        service_fee: 'Szolgáltatási díj',
        return_fee: 'Visszatérítési díj',
        vat_included: 'ebből ÁFA',
        discount: 'Kedvezmény',
        total: 'Összesen',
        payment_failed: 'A fizetés sikertelen',
        payment_failed_desc: 'Sajnos a fizetést nem sikerült véglegesíteni. Kérjük, ellenőrizd a kártyaadatokat és próbáld újra.',
        status_failed: 'Sikertelen',
        payment_pending: 'A fizetés feldolgozás alatt',
        payment_pending_desc: 'A fizetésed ellenőrzés alatt áll. A jegyeket emailben kapod meg, amint a fizetés megerősítést nyer.',
        email_after_confirmation: 'A jegyeket a fizetés megerősítése után emailben kapod meg',
        status_pending: 'Függőben',
        order_not_found: 'A rendelés nem található',
        order_not_found_desc: 'Nem találtunk információt erről a rendelésről. Ellenőrizd a rendelés számát vagy lépj kapcsolatba az ügyfélszolgálattal.',
    },
    en: {
        step_cart: 'Cart', step_checkout: 'Checkout', step_confirm: 'Confirmation',
        order_number: 'Order',
        payment_processed: 'Payment processed!',
        tickets_printing: 'Your tickets are being printed...',
        tickets_ready: 'Your tickets are ready!',
        loading: 'Loading...',
        swipe_hint: 'Swipe to see all your tickets',
        tickets_sent_email: 'Tickets have been sent to your email',
        order_details: 'Order details',
        status_confirmed: 'Confirmed',
        tickets_purchased: 'Purchased tickets',
        payment_method: 'Payment method',
        bank_card: 'Bank card',
        payment_summary: 'Payment summary',
        points_earned: 'You earned points!',
        new_balance: 'New balance',
        points: 'points',
        print_tickets: 'Print tickets',
        print_or_pdf: 'Print or save as PDF',
        add_to_calendar: 'Add to calendar',
        share_with_friends: 'Tell your friends about the event!',
        back_to_home: 'Back to homepage',
        tickets_are_ready: 'Tickets are ready!',
        your_email: 'Your email',
        tickets_singular: 'ticket',
        tickets_plural: 'tickets',
        for_event: 'for',
        event: 'event',
        no_tickets: 'No tickets found',
        tickets_in_email: 'Your tickets were sent by email',
        subtotal: 'Subtotal',
        service_fee: 'Service fee',
        return_fee: 'Return insurance',
        vat_included: 'of which VAT',
        discount: 'Discount',
        total: 'Total',
        payment_failed: 'Payment was not processed',
        payment_failed_desc: 'Unfortunately, the payment could not be completed. Please check your card details and try again.',
        status_failed: 'Failed',
        payment_pending: 'Payment is being processed',
        payment_pending_desc: 'Your payment is being verified. You will receive the tickets by email as soon as the payment is confirmed.',
        email_after_confirmation: 'You will receive the tickets by email after payment confirmation',
        status_pending: 'Pending',
        order_not_found: 'Order not found',
        order_not_found_desc: 'We could not find information about this order. Check the order number or contact support.',
    },
};

// Locale efectiv rezolvat pe pagina. Ordinea prioritatilor:
//  1. ?lang= din URL (preservat din checkout)
//  2. cookie ambilet_locale_leisure (setat pe pagini leisure_venue)
//  3. order.locale (dupa ce order-ul se incarca)
//  4. 'ro' default
function _resolveThankYouLocale(order) {
    try {
        const p = new URLSearchParams(window.location.search).get('lang');
        if (p && THANK_YOU_I18N[p]) return p;
    } catch (e) {}
    try {
        const m = document.cookie.match(/(?:^|; )ambilet_locale_leisure=([^;]+)/);
        if (m && THANK_YOU_I18N[m[1]]) return m[1];
    } catch (e) {}
    if (order && order.locale && THANK_YOU_I18N[order.locale]) return order.locale;
    return 'ro';
}

// Aplica dictionarul pe elementele cu data-i18n. Idempotent — se poate rula
// de mai multe ori (dupa order load daca locale-ul de pe order difera).
function _applyThankYouI18n(locale) {
    if (!locale || locale === 'ro') return; // RO ramane HTML-ul PHP (implicit)
    const dict = THANK_YOU_I18N[locale];
    if (!dict) return;
    document.querySelectorAll('[data-i18n]').forEach(el => {
        const key = el.dataset.i18n;
        if (dict[key]) el.textContent = dict[key];
    });
}

const ThankYouPage = {
    order: null,
    locale: 'ro', // rezolvat in init + reajustat dupa order load
    t(key) {
        return (THANK_YOU_I18N[this.locale] && THANK_YOU_I18N[this.locale][key])
            || THANK_YOU_I18N.ro[key]
            || key;
    },

    async init() {
        // Locale-ul se rezolva initial din URL/cookie (fara sa astepte order-ul).
        // Dupa order load, se reajusteaza daca order.locale difera.
        this.locale = _resolveThankYouLocale(null);
        _applyThankYouI18n(this.locale);
        await this.loadOrderData();
        // Reajustare locale post-load daca order.locale e mai autoritar.
        const orderLocale = _resolveThankYouLocale(this.order);
        if (orderLocale !== this.locale) {
            this.locale = orderLocale;
            _applyThankYouI18n(this.locale);
        }
    },

    isPaymentFailed() {
        if (!this.order) return false;
        const status = this.order.status;
        const paymentStatus = this.order.payment_status;
        return status === 'failed' || status === 'cancelled' || status === 'expired'
            || paymentStatus === 'failed' || paymentStatus === 'declined' || paymentStatus === 'expired';
    },

    isPending() {
        if (!this.order) return false;
        return this.order.status === 'pending' || this.order.payment_status === 'pending';
    },

    /**
     * Fire trackPurchase ONCE per successful order load. Uses
     * "purchase_<orderId>" as the deterministic client_event_id so the
     * browser pixel firing here dedupes with the server-side Layer C
     * Purchase event (SendFacebookCapiPurchaseJob uses the same id).
     */
    fireTrackPurchase() {
        try {
            if (!window.EPASTracking || typeof EPASTracking.trackPurchase !== 'function') return;
            const order = this.order || {};
            const orderId = order.id;
            if (!orderId) return;
            const eventId = order.marketplace_event_id
                || order.event_id
                || (Array.isArray(order.items) && order.items[0]?.marketplace_event_id)
                || (Array.isArray(order.items) && order.items[0]?.event_id)
                || (order.event && order.event.id)
                || null;
            const total = parseFloat(order.total || order.total_amount || 0);
            const currency = order.currency || 'RON';
            // Forward customer identity so the backend can populate
            // core_customers.email / last_fbclid for this visitor — the
            // single missing link that breaks ROAS attribution on
            // Ambilet (visitors get a CoreCustomer row by visitor_id
            // but never get linked to their email otherwise).
            EPASTracking.trackPurchase(eventId, orderId, total, currency, {
                client_event_id: 'purchase_' + orderId,
                content_name: order.event_name || null,
                email: order.customer_email || order.email || null,
                customer_email: order.customer_email || order.email || null,
                customer_name: order.customer_name || null,
                customer_phone: order.customer_phone || null,
            });
        } catch (e) {
            // tracking must never break the thank-you page
        }
    },

    createConfetti() {
        const container = document.getElementById('confetti');
        const colors = ['#A51C30', '#10B981', '#E67E22', '#3B82F6', '#8B5CF6', '#EC4899'];

        for (let i = 0; i < 80; i++) {
            setTimeout(() => {
                const confetti = document.createElement('div');
                confetti.className = 'confetti';
                confetti.style.left = Math.random() * 100 + '%';
                confetti.style.backgroundColor = colors[Math.floor(Math.random() * colors.length)];
                confetti.style.animationDelay = Math.random() * 2 + 's';
                confetti.style.animationDuration = (Math.random() * 2 + 3) + 's';

                if (Math.random() > 0.5) {
                    confetti.style.borderRadius = '0';
                    confetti.style.transform = `rotate(${Math.random() * 360}deg)`;
                }

                container.appendChild(confetti);
                setTimeout(() => confetti.remove(), 6000);
            }, i * 50);
        }
    },

    async loadOrderData() {
        const urlParams = new URLSearchParams(window.location.search);
        // Read from 'order' param (our param) or 'orderId' (Netopia adds this on redirect)
        const orderRef = urlParams.get('order') || urlParams.get('orderId');

        if (!orderRef) {
            this.renderOrderNotFound();
            return;
        }

        // Order key from the checkout return URL: unlocks the tickets on this page
        this.orderKey = urlParams.get('k') || '';
        // Back from the processor's "Cancel": an order still pending is shown as not completed, not "being processed"
        this.cancelled = urlParams.get('anulat') === '1';

        // Clean up duplicate URL params (keep only ?order= and the key)
        if (urlParams.get('orderId') || urlParams.has('orderId')) {
            const cleanUrl = window.location.pathname + '?order=' + encodeURIComponent(orderRef)
                + (this.orderKey ? '&k=' + encodeURIComponent(this.orderKey) : '');
            history.replaceState(null, '', cleanUrl);
        }

        try {
            const response = await AmbiletAPI.get(`/order-confirmation/${orderRef}`, this.orderKey ? { k: this.orderKey } : {});
            if (response.success && response.data?.order) {
                this.order = response.data.order;
                if (this.isPaymentFailed() || (this.cancelled && this.isPending())) {
                    this.renderFailedPayment();
                } else if (this.isPending()) {
                    this.renderPendingPayment();
                } else {
                    const pp = window.AmbiletPendingPayment && AmbiletPendingPayment.get();
                    if (pp && pp.order_number === this.order.order_number) AmbiletPendingPayment.clear();
                    this.createConfetti();
                    this.renderOrderData();
                    this.fireTrackPurchase();
                    if (window.ArteeMerch && this.order?.event) {
                        ArteeMerch.mount('artee-merch', this.order.event.slug || this.order.event.id, 'thankyou');
                    }
                }
            } else {
                console.warn('Order data not found in response:', response);
                this.renderOrderNotFound();
            }
        } catch (error) {
            console.error('Failed to load order:', error);
            this.renderOrderNotFound();
        }
    },

    renderOrderNotFound() {
        // Change progress steps - last step shows error
        const steps = document.querySelectorAll('.bg-green-500');
        const lastStep = steps[steps.length - 1];
        if (lastStep) {
            lastStep.classList.remove('bg-green-500');
            lastStep.classList.add('bg-red-500');
            lastStep.innerHTML = '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>';
            const label = lastStep.nextElementSibling;
            if (label) { label.classList.remove('text-green-600'); label.classList.add('text-red-600'); }
        }
        const connectors = document.querySelectorAll('.h-px.bg-green-500');
        if (connectors.length > 0) {
            connectors[connectors.length - 1].classList.remove('bg-green-500');
            connectors[connectors.length - 1].classList.add('bg-red-500');
        }

        // Change main icon to error
        const successIcon = document.querySelector('.bg-success\\/20');
        if (successIcon) {
            successIcon.classList.remove('bg-success/20');
            successIcon.classList.add('bg-red-100');
            successIcon.innerHTML = '<svg class="w-10 h-10 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>';
        }

        const heading = document.querySelector('h1');
        if (heading) heading.textContent = this.t('order_not_found');

        const printingText = document.getElementById('printingText');
        if (printingText) {
            printingText.textContent = this.t('order_not_found_desc');
            printingText.classList.remove('text-lg');
            printingText.classList.add('text-base');
        }

        // Hide printer, tickets, email, actions, share
        const printerSection = document.querySelector('.printer-section');
        if (printerSection) printerSection.style.display = 'none';
        const ticketsCarousel = document.getElementById('ticketsCarousel');
        if (ticketsCarousel) ticketsCarousel.style.display = 'none';
        const emailSection = document.querySelector('.email-animation');
        if (emailSection) emailSection.style.display = 'none';
        const orderDetails = document.getElementById('orderDetails');
        if (orderDetails) orderDetails.style.display = 'none';
        const actionsGrid = document.querySelector('.content-section.delay-2');
        if (actionsGrid) actionsGrid.style.display = 'none';
        const shareSection = document.querySelector('.content-section.delay-3');
        if (shareSection) shareSection.style.display = 'none';

        // Replace back button with useful links
        const backSection = document.querySelector('.content-section.delay-4');
        if (backSection) {
            backSection.style.opacity = '1';
            backSection.style.animation = 'none';
            backSection.innerHTML = `
                <div class="flex flex-col items-center gap-4 sm:flex-row sm:justify-center">
                    <a href="/cont/comenzi" class="inline-flex items-center gap-2 px-8 py-4 text-lg font-bold text-white bg-primary btn-primary rounded-xl">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                        Comenzile mele
                    </a>
                    <a href="/" class="inline-flex items-center gap-2 px-8 py-4 text-lg font-bold border text-secondary rounded-xl border-border hover:bg-surface">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                        Pagina principala
                    </a>
                </div>
            `;
        }
    },

    renderFailedPayment() {
        // Update progress steps to show failure on last step
        const steps = document.querySelectorAll('.bg-green-500');
        const lastStep = steps[steps.length - 1];
        if (lastStep) {
            lastStep.classList.remove('bg-green-500');
            lastStep.classList.add('bg-red-500');
            lastStep.innerHTML = '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>';
            const label = lastStep.nextElementSibling;
            if (label) { label.classList.remove('text-green-600'); label.classList.add('text-red-600'); }
        }
        const lastLine = document.querySelectorAll('.bg-green-500');
        // Change connector line before last step to red
        const connectors = document.querySelectorAll('.h-px.bg-green-500');
        if (connectors.length > 0) {
            connectors[connectors.length - 1].classList.remove('bg-green-500');
            connectors[connectors.length - 1].classList.add('bg-red-500');
        }

        // Change main icon and message
        const successIcon = document.querySelector('.bg-success\\/20');
        if (successIcon) {
            successIcon.classList.remove('bg-success/20');
            successIcon.classList.add('bg-red-100');
            successIcon.innerHTML = '<svg class="w-10 h-10 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>';
        }

        const heading = document.querySelector('h1');
        if (heading) heading.textContent = this.t('payment_failed');

        const printingText = document.getElementById('printingText');
        if (printingText) {
            printingText.textContent = this.t('payment_failed_desc');
            printingText.classList.remove('text-lg');
            printingText.classList.add('text-base');
        }

        // Hide printer, tickets carousel, email confirmation
        const printerSection = document.querySelector('.printer-section');
        if (printerSection) printerSection.style.display = 'none';

        const ticketsCarousel = document.getElementById('ticketsCarousel');
        if (ticketsCarousel) ticketsCarousel.style.display = 'none';

        const emailSection = document.querySelector('.email-animation');
        if (emailSection) emailSection.style.display = 'none';

        // Hide download/calendar actions
        const actionsGrid = document.querySelector('.content-section.delay-2');
        if (actionsGrid) actionsGrid.style.display = 'none';

        // Hide share section
        const shareSection = document.querySelector('.content-section.delay-3');
        if (shareSection) shareSection.style.display = 'none';

        // Show order details (but change status badge to failed)
        const statusBadge = document.querySelector('.bg-success\\/10.text-success');
        if (statusBadge) {
            statusBadge.classList.remove('bg-success/10', 'text-success');
            statusBadge.classList.add('bg-red-100', 'text-red-600');
            statusBadge.textContent = this.t('status_failed');
        }

        // Still render order details (event info, payment info) so user sees what they tried to buy
        this.renderOrderDetails();

        // Add retry button
        const backSection = document.querySelector('.content-section.delay-4');
        if (backSection) {
            backSection.style.opacity = '1';
            backSection.style.animation = 'none';
            const eventSlug = this.order?.event?.slug;
            const retryUrl = eventSlug ? '/bilete/' + eventSlug : '/';
            // Still pending (customer left the processor without paying): its seats stay reserved
            // and show as taken on the map, so the way back is paying this same order.
            const resumable = this.isPending() && this.order?.status === 'pending' && this.order?.id && window.AmbiletPendingPayment;
            const resumeBtn = resumable ? `
                    <button type="button" id="resumePaymentBtn" class="inline-flex items-center gap-2 px-8 py-4 text-lg font-bold text-white bg-primary btn-primary rounded-xl">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h2m4 0h4M5 6h14a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2z"/></svg>
                        Continuă plata
                    </button>` : '';
            backSection.innerHTML = `
                ${resumable ? '<p class="mb-4 text-center text-muted">Locurile sunt încă rezervate pentru tine. Poți relua plata pentru aceeași comandă.</p>' : ''}
                <div class="flex flex-col items-center gap-4 sm:flex-row sm:justify-center">
                    ${resumeBtn}
                    <a href="${retryUrl}" class="${resumable ? 'hidden' : 'inline-flex'} items-center gap-2 px-8 py-4 text-lg font-bold text-white bg-primary btn-primary rounded-xl">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        Încearcă din nou
                    </a>
                    <a href="/" class="inline-flex items-center gap-2 px-8 py-4 text-lg font-bold border text-secondary rounded-xl border-border hover:bg-surface">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                        Pagina principală
                    </a>
                </div>
            `;
            const btn = document.getElementById('resumePaymentBtn');
            if (btn) {
                btn.addEventListener('click', async () => {
                    const base = window.location.origin + '/multumim?order=' + encodeURIComponent(this.order.order_number)
                        + (this.orderKey ? '&k=' + encodeURIComponent(this.orderKey) : '');
                    const saved = AmbiletPendingPayment.get();
                    const p = (saved && saved.order_number === this.order.order_number) ? saved : {
                        id: this.order.id,
                        order_number: this.order.order_number,
                        total: this.order.total,
                        return_url: base,
                        cancel_url: base + '&anulat=1',
                    };
                    btn.disabled = true;
                    btn.lastChild.textContent = ' Se redirecționează către plată...';
                    try {
                        await AmbiletPendingPayment.resume(p);
                    } catch (e) {
                        if (typeof AmbiletNotifications !== 'undefined') {
                            AmbiletNotifications.error('Rezervarea nu mai e activă. Alege din nou biletele.');
                        }
                        btn.remove();
                        backSection.querySelector('p')?.remove();
                        const link = backSection.querySelector('a.hidden');
                        if (link) { link.classList.remove('hidden'); link.classList.add('inline-flex'); }
                    }
                });
            }
        }
    },

    renderPendingPayment() {
        // Change main icon to pending/waiting
        const successIcon = document.querySelector('.bg-success\\/20');
        if (successIcon) {
            successIcon.classList.remove('bg-success/20');
            successIcon.classList.add('bg-yellow-100');
            successIcon.innerHTML = '<svg class="w-10 h-10 text-yellow-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>';
        }

        const heading = document.querySelector('h1');
        if (heading) heading.textContent = this.t('payment_pending');

        const printingText = document.getElementById('printingText');
        if (printingText) printingText.textContent = this.t('payment_pending_desc');

        // Hide printer and tickets carousel
        const printerSection = document.querySelector('.printer-section');
        if (printerSection) printerSection.style.display = 'none';

        const ticketsCarousel = document.getElementById('ticketsCarousel');
        if (ticketsCarousel) ticketsCarousel.style.display = 'none';

        // Hide download/calendar actions
        const actionsGrid = document.querySelector('.content-section.delay-2');
        if (actionsGrid) actionsGrid.style.display = 'none';

        // Update email section text
        const emailSection = document.querySelector('.email-animation');
        if (emailSection) {
            const emailText = emailSection.querySelector('.font-semibold');
            if (emailText) emailText.textContent = this.t('email_after_confirmation');
            const checkIcon = emailSection.querySelector('.text-success.flex-shrink-0');
            if (checkIcon) {
                checkIcon.classList.remove('text-success');
                checkIcon.classList.add('text-yellow-500');
                checkIcon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>';
            }
        }

        // Change status badge to pending
        const statusBadge = document.querySelector('.bg-success\\/10.text-success');
        if (statusBadge) {
            statusBadge.classList.remove('bg-success/10', 'text-success');
            statusBadge.classList.add('bg-yellow-100', 'text-yellow-700');
            statusBadge.textContent = this.t('status_pending');
        }

        // Render order details
        this.renderOrderDetails();
    },

    renderOrderDetails() {
        const order = this.order;
        if (!order) return;

        // Event info
        const eventInfo = document.getElementById('eventInfo');
        const event = order.event;
        if (event && eventInfo) {
            const eventTitle = event.name || event.title || 'Eveniment';
            const eventDate = event.date ? AmbiletUtils.formatDate(event.date) : '';
            const eventTime = event.time || event.doors_open || (event.date ? new Date(event.date).toLocaleTimeString('ro-RO', {hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Bucharest'}) : '');
            const venue = (typeof event.venue === 'object' && event.venue !== null) ? (event.venue.ro || event.venue.en || Object.values(event.venue)[0] || '') : (event.venue || '');
            eventInfo.innerHTML = `
                <img src="${getStorageUrl(event.image)}" alt="${eventTitle}" class="object-cover w-20 h-20 rounded-xl" loading="lazy" onerror="this.style.display='none'">
                <div>
                    <h3 class="font-bold text-secondary">${eventTitle}</h3>
                    <p class="mt-1 text-sm text-muted">${eventDate}${eventTime ? ' • ' + eventTime : ''}</p>
                    <p class="text-sm text-muted">${venue}${event.city ? ', ' + event.city : ''}</p>
                </div>
            `;
        }

        // Ticket summary
        const ticketsSummary = document.getElementById('ticketsSummary');
        if (order.items && order.items.length > 0 && ticketsSummary) {
            let html = `<h4 class="mb-3 font-semibold text-secondary">Bilete</h4>`;
            html += order.items.map(item => `
                <div class="flex items-center justify-between py-2 border-b border-border last:border-0">
                    <div>
                        <span class="font-medium text-secondary">${item.name}</span>
                        <span class="ml-1 text-sm text-muted">× ${item.quantity}</span>
                    </div>
                    <span class="font-semibold">${AmbiletUtils.formatCurrency(item.total)}</span>
                </div>
            `).join('');
            ticketsSummary.innerHTML = html;
        }

        // Payment summary
        const subtotal = parseFloat(order.subtotal) || 0;
        const total = parseFloat(order.total) || 0;
        const discount = parseFloat(order.discount) || 0;
        const giftCardPaid = parseFloat(order.gift_card_amount) || 0;
        const serviceFee = parseFloat(order.service_fee) || 0;
        const insuranceAmount = parseFloat(order.insurance_amount) || 0;
        // Marketplace VAT inside the service fee and the return fee (0 before the VAT start date)
        const vatPaid = (parseFloat(order.commission_vat) || 0) + (parseFloat(order.insurance_vat) || 0) + (parseFloat(order.cultural_card_vat) || 0);

        document.getElementById('paymentSummary').innerHTML = `
            <h4 class="mb-3 font-semibold text-secondary">${this.t('payment_summary')}</h4>
            <div class="space-y-2 text-sm">
                <div class="flex justify-between">
                    <span class="text-muted">${this.t('subtotal')}</span>
                    <span>${AmbiletUtils.formatCurrency(subtotal)}</span>
                </div>
                ${serviceFee > 0 ? `
                <div class="flex justify-between">
                    <span class="text-muted">${this.t('service_fee') || 'Comision serviciu'}</span>
                    <span>${AmbiletUtils.formatCurrency(serviceFee)}</span>
                </div>` : ''}
                ${insuranceAmount > 0 ? `
                <div class="flex justify-between">
                    <span class="text-muted">${this.t('return_fee') || 'Taxa de retur'}</span>
                    <span>${AmbiletUtils.formatCurrency(insuranceAmount)}</span>
                </div>` : ''}
                ${discount > 0 ? `
                <div class="flex justify-between text-success">
                    <span>${this.t('discount')}</span>
                    <span>-${AmbiletUtils.formatCurrency(discount)}</span>
                </div>` : ''}
                ${giftCardPaid > 0 ? `
                <div class="flex justify-between text-success">
                    <span>Plătit cu cardul cadou</span>
                    <span>-${AmbiletUtils.formatCurrency(giftCardPaid)}</span>
                </div>` : ''}
                <div class="flex justify-between pt-2 text-lg font-bold border-t border-border">
                    <span>${this.t('total')}</span>
                    <span class="text-primary">${AmbiletUtils.formatCurrency(total)}</span>
                </div>
                ${vatPaid > 0 ? `
                <div class="flex justify-between text-xs text-muted">
                    <span>${this.t('vat_included') || 'din care TVA'} (${parseFloat(order.vat_rate) || 0}%)</span>
                    <span>${AmbiletUtils.formatCurrency(vatPaid)}</span>
                </div>` : ''}
            </div>
        `;

        // Payment method
        if (order.payment_method) {
            const cardEl = document.getElementById('cardNumber');
            if (cardEl) cardEl.textContent = order.payment_method;
        }
        this.markGiftCardPayment(giftCardPaid, total);

        // Hide points section
        const pointsEl = document.getElementById('pointsEarned');
        if (pointsEl) pointsEl.style.display = 'none';

        // Make order details visible immediately (no animation delay)
        const orderDetails = document.getElementById('orderDetails');
        if (orderDetails) {
            orderDetails.style.opacity = '1';
            orderDetails.style.animation = 'none';
        }
    },

    // Plătită integral cu cardul cadou: fără eticheta de procesator și „Card bancar”
    markGiftCardPayment(giftCardPaid, total) {
        if (!(giftCardPaid > 0) || total > 0) return;
        const cardEl = document.getElementById('cardNumber');
        const box = cardEl && cardEl.parentElement && cardEl.parentElement.parentElement;
        if (!box) return;
        const badge = box.querySelector('span');
        if (badge) badge.textContent = 'CADOU';
        const label = cardEl.previousElementSibling;
        if (label) { label.removeAttribute('data-i18n'); label.textContent = 'Card cadou'; }
        cardEl.textContent = 'Plătit integral cu cardul cadou';
    },

    renderOrderData() {
        const order = this.order;

        // Update texts
        document.getElementById('printingText').textContent = this.t('tickets_are_ready');
        document.getElementById('buyerEmail').textContent = order.customer_email || this.t('your_email');

        // Event info
        const eventInfo = document.getElementById('eventInfo');
        const event = order.event;
        if (event) {
            const eventTitle = event.name || event.title || 'Eveniment';
            const eventDate = event.date ? AmbiletUtils.formatDate(event.date) : '';
            const eventTime = event.time || event.doors_open || (event.date ? new Date(event.date).toLocaleTimeString('ro-RO', {hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Bucharest'}) : '');
            // Venue may be string or translatable object {en: "...", ro: "..."}
            const venue = (typeof event.venue === 'object' && event.venue !== null) ? (event.venue.ro || event.venue.en || Object.values(event.venue)[0] || '') : (event.venue || '');
            eventInfo.innerHTML = `
                <img src="${getStorageUrl(event.image)}" alt="${eventTitle}" class="object-cover w-20 h-20 rounded-xl" loading="lazy" onerror="this.style.display='none'">
                <div>
                    <h3 class="font-bold text-secondary">${eventTitle}</h3>
                    <p class="mt-1 text-sm text-muted">${eventDate}${eventTime ? ' • ' + eventTime : ''}</p>
                    <p class="text-sm text-muted">${venue}${event.city ? ', ' + event.city : ''}</p>
                </div>
            `;

            // Per-event thank-you WYSIWYG. Sanitized server-side on save
            // (HTMLPurifier profile "thank_you_message"), so innerHTML here
            // is safe. If missing / empty, the card silently stays hidden.
            const thankYouMsg = event.thank_you_message;
            if (thankYouMsg && String(thankYouMsg).trim() !== '') {
                const card = document.getElementById('thankYouMessageCard');
                const body = document.getElementById('thankYouMessageBody');
                if (card && body) {
                    body.innerHTML = thankYouMsg;
                    card.classList.remove('hidden');
                }
            }

            // Online-event access panel. Backend flags event.online.is_online
            // when the event is a webinar / livestream. Show a per-ticket
            // "Alătură-te online" list with a big CTA that lands on our
            // /join/{code} gateway (validates + reveals the meeting URL).
            const online = event.online;
            if (online && online.is_online) {
                const panel = document.getElementById('onlineAccessPanel');
                const providerLabel = document.getElementById('onlineProviderLabel');
                const lobbyText = document.getElementById('onlineLobbyText');
                const list = document.getElementById('onlineTicketsList');

                if (panel && list) {
                    // Provider label + lobby text.
                    if (providerLabel) providerLabel.textContent = online.provider_label ? '· ' + online.provider_label : '';
                    if (lobbyText) {
                        if (online.lobby_opens_at) {
                            const dt = new Date(online.lobby_opens_at);
                            if (!isNaN(dt.getTime())) {
                                lobbyText.textContent = 'Link-ul de acces devine activ ' +
                                    dt.toLocaleDateString('ro-RO', {
                                        weekday: 'long', day: 'numeric', month: 'long',
                                        hour: '2-digit', minute: '2-digit'
                                    }) + '.';
                            } else {
                                lobbyText.textContent = 'Vei putea intra în meeting cu puțin înainte de start.';
                            }
                        } else {
                            lobbyText.textContent = 'Vei putea intra în meeting cu puțin înainte de start.';
                        }
                    }

                    // Per-ticket rows with individual /join/{code} URLs.
                    const tickets = order.tickets || [];
                    const ticketsArr = Array.isArray(tickets) ? tickets : Object.values(tickets);
                    const rows = ticketsArr
                        .filter(t => t.join_url)
                        .map((t, idx) => {
                            const attendee = t.attendee_name || `Bilet ${idx + 1}`;
                            const type = t.type || 'Standard';
                            return `
                                <div class="flex items-center justify-between gap-3 p-4 bg-white rounded-xl border border-primary/10">
                                    <div class="flex-1 min-w-0">
                                        <div class="font-semibold text-secondary truncate">${escapeHtml(attendee)}</div>
                                        <div class="text-xs text-muted">${escapeHtml(type)}</div>
                                    </div>
                                    <a href="${escapeHtml(t.join_url)}" target="_blank" rel="noopener noreferrer"
                                       class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-bold text-white bg-primary hover:bg-primary-dark rounded-lg shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all whitespace-nowrap">
                                        Alătură-te
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                                    </a>
                                </div>`;
                        }).join('');

                    if (rows) {
                        list.innerHTML = rows;
                        panel.classList.remove('hidden');
                    }
                }
            }
        }

        // Local helper for the online panel — plain HTML escape.
        function escapeHtml(s) {
            return String(s == null ? '' : s)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        // Tickets
        const tickets = order.tickets || [];
        this.renderTickets(Array.isArray(tickets) ? tickets : Object.values(tickets));

        // Ticket summary (items grouped by type + individual seat assignments)
        const ticketsSummary = document.getElementById('ticketsSummary');
        const seatedTickets = (order.tickets || []).filter(t => t.seat);
        if (order.items && order.items.length > 0) {
            let html = `<h4 class="mb-3 font-semibold text-secondary">${this.t('tickets_purchased')}</h4>`;
            html += order.items.map(item => `
                <div class="flex items-center justify-between py-2 border-b border-border last:border-0">
                    <div>
                        <span class="font-medium text-secondary">${item.name}</span>
                        <span class="ml-1 text-sm text-muted">× ${item.quantity}</span>
                    </div>
                    <span class="font-semibold">${AmbiletUtils.formatCurrency(item.total)}</span>
                </div>
            `).join('');
            // Show insurance info if any ticket has insurance
            const insuredTickets = (order.tickets || []).filter(t => t.has_insurance);
            if (insuredTickets.length > 0) {
                html += `<div class="pt-3 mt-3 border-t border-border">
                    <div class="flex items-center gap-2 text-sm text-green-700">
                        <svg class="flex-shrink-0 w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                        <span class="font-medium">${insuredTickets.length} bilet${insuredTickets.length > 1 ? 'e' : ''} asigurat${insuredTickets.length > 1 ? 'e' : ''} cu taxa de retur</span>
                    </div>
                </div>`;
            }
            // Show individual seat assignments if tickets have seats
            if (seatedTickets.length > 0) {
                html += `<div class="pt-3 mt-3 border-t border-border">
                    <p class="mb-2 text-xs font-medium tracking-wide uppercase text-muted">Locuri atribuite</p>
                    ${seatedTickets.map(t => `
                        <div class="flex items-center gap-2 py-1 text-sm">
                            <span class="text-muted">${t.type || 'Bilet'}</span>
                            <span class="font-medium text-secondary">
                                ${[t.seat.section_name, t.seat.row_label ? 'Rând ' + t.seat.row_label : '', t.seat.seat_number ? 'Loc ' + t.seat.seat_number : ''].filter(Boolean).join(', ')}
                            </span>
                        </div>
                    `).join('')}
                </div>`;
            }
            ticketsSummary.innerHTML = html;
        }

        // Payment summary
        const subtotal = parseFloat(order.subtotal) || 0;
        const total = parseFloat(order.total) || 0;
        const discount = parseFloat(order.discount) || 0;
        const giftCardPaid = parseFloat(order.gift_card_amount) || 0;
        const serviceFee = parseFloat(order.service_fee) || 0;
        const insuranceAmount = parseFloat(order.insurance_amount) || 0;
        // Marketplace VAT inside the service fee and the return fee (0 before the VAT start date)
        const vatPaid = (parseFloat(order.commission_vat) || 0) + (parseFloat(order.insurance_vat) || 0) + (parseFloat(order.cultural_card_vat) || 0);
        const currency = order.currency || 'RON';

        document.getElementById('paymentSummary').innerHTML = `
            <h4 class="mb-3 font-semibold text-secondary">${this.t('payment_summary')}</h4>
            <div class="space-y-2 text-sm">
                <div class="flex justify-between">
                    <span class="text-muted">${this.t('subtotal')}</span>
                    <span>${AmbiletUtils.formatCurrency(subtotal)}</span>
                </div>
                ${serviceFee > 0 ? `
                <div class="flex justify-between">
                    <span class="text-muted">${this.t('service_fee') || 'Comision serviciu'}</span>
                    <span>${AmbiletUtils.formatCurrency(serviceFee)}</span>
                </div>
                ` : ''}
                ${insuranceAmount > 0 ? `
                <div class="flex justify-between">
                    <span class="text-muted">${this.t('return_fee') || 'Taxa de retur'}</span>
                    <span>${AmbiletUtils.formatCurrency(insuranceAmount)}</span>
                </div>
                ` : ''}
                ${discount > 0 ? `
                <div class="flex justify-between text-success">
                    <span>${this.t('discount')}</span>
                    <span>-${AmbiletUtils.formatCurrency(discount)}</span>
                </div>
                ` : ''}
                ${giftCardPaid > 0 ? `
                <div class="flex justify-between text-success">
                    <span>Plătit cu cardul cadou</span>
                    <span>-${AmbiletUtils.formatCurrency(giftCardPaid)}</span>
                </div>
                ` : ''}
                <div class="flex justify-between pt-2 text-lg font-bold border-t border-border">
                    <span>${this.t('total')}</span>
                    <span class="text-primary">${AmbiletUtils.formatCurrency(total)}</span>
                </div>
                ${vatPaid > 0 ? `
                <div class="flex justify-between text-xs text-muted">
                    <span>${this.t('vat_included') || 'din care TVA'} (${parseFloat(order.vat_rate) || 0}%)</span>
                    <span>${AmbiletUtils.formatCurrency(vatPaid)}</span>
                </div>` : ''}
            </div>
        `;

        // Payment method
        if (order.payment_method) {
            const cardEl = document.getElementById('cardNumber');
            if (cardEl) {
                cardEl.textContent = order.payment_method;
            }
        }
        this.markGiftCardPayment(giftCardPaid, total);

        // Hide points section if no points data
        const pointsEl = document.getElementById('pointsEarned');
        if (pointsEl) {
            pointsEl.style.display = 'none';
        }

        // Wire up download button
        const downloadBtn = document.getElementById('downloadBtn');
        if (downloadBtn && order.can_download_tickets) {
            downloadBtn.href = '#';
            downloadBtn.addEventListener('click', (e) => {
                e.preventDefault();
                this.downloadTickets();
            });
        }

        // Wire up calendar button
        const calendarBtn = document.getElementById('calendarBtn');
        if (calendarBtn && order.event) {
            calendarBtn.href = '#';
            calendarBtn.addEventListener('click', (e) => {
                e.preventDefault();
                this.addToCalendar();
            });
        }

        // Wire up share buttons
        const eventUrl = window.location.origin + '/bilete/' + (order.event?.slug || 'event');
        const eventTitle = order.event?.name || order.event?.title || 'Eveniment';
        const shareFb = document.getElementById('shareFb');
        if (shareFb) {
            shareFb.href = 'https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(eventUrl);
            shareFb.target = '_blank';
        }
        const shareWa = document.getElementById('shareWa');
        if (shareWa) {
            shareWa.href = 'https://wa.me/?text=' + encodeURIComponent(eventTitle + ' - ' + eventUrl);
            shareWa.target = '_blank';
        }
    },

    downloadTickets() {
        const order = this.order;
        if (!order || !order.order_number) return;

        // Use the backend PDF endpoint which renders with the event's assigned
        // ticket template (falling back to the marketplace default). The old
        // client-side window.print() path ignored the template entirely.
        window.location.href = '/api/proxy.php?action=order.download-tickets-pdf&order='
            + encodeURIComponent(order.order_number)
            + '&k=' + encodeURIComponent(order.download_key || this.orderKey || '') + '&dl=1';
    },

    downloadTicketsLegacyPrint() {
        const order = this.order;
        if (!order || !order.tickets) return;

        const event = order.event;
        const eventTitle = event?.name || event?.title || 'Eveniment';
        const eventDate = event?.date ? AmbiletUtils.formatDate(event.date) : '';
        const venue = typeof event?.venue === 'object' ? (event.venue?.ro || event.venue?.en || '') : (event?.venue || '');
        const siteName = window.AMBILET?.siteName || 'bilete.online';

        const ticketsHtml = order.tickets.map((ticket, idx) => {
            const seatInfo = ticket.seat ? [
                ticket.seat.section_name,
                ticket.seat.row_label ? 'Rând ' + ticket.seat.row_label : '',
                ticket.seat.seat_number ? 'Loc ' + ticket.seat.seat_number : ''
            ].filter(Boolean).join(' | ') : '';

            return `
                <div style="page-break-inside: avoid; border: 2px solid #1E293B; border-radius: 12px; padding: 24px; margin-bottom: 24px; max-width: 500px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; padding-bottom: 12px; border-bottom: 2px dashed #E2E8F0;">
                        <div>
                            <div style="font-size: 11px; color: #64748B; text-transform: uppercase;">${siteName}</div>
                            <div style="font-size: 18px; font-weight: 700;">${ticket.type || 'Bilet'}</div>
                        </div>
                        <div style="text-align: right; font-size: 12px; color: #64748B;">${idx + 1} / ${order.tickets.length}</div>
                    </div>
                    <div style="margin-bottom: 12px;">
                        <div style="font-size: 11px; color: #64748B;">EVENIMENT</div>
                        <div style="font-size: 16px; font-weight: 600;">${eventTitle}</div>
                    </div>
                    <div style="display: flex; gap: 24px; margin-bottom: 12px;">
                        <div><div style="font-size: 11px; color: #64748B;">DATA</div><div style="font-weight: 600;">${eventDate}</div></div>
                        <div><div style="font-size: 11px; color: #64748B;">LOCAȚIE</div><div style="font-weight: 600;">${venue}${event?.city ? ', ' + event.city : ''}</div></div>
                    </div>
                    ${seatInfo ? `<div style="margin-bottom: 12px; padding: 8px 12px; background: #F1F5F9; border-radius: 8px; font-weight: 600;">${seatInfo}</div>` : ''}
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                        <div><div style="font-size: 11px; color: #64748B;">PARTICIPANT</div><div style="font-weight: 500;">${ticket.attendee_name || order.customer_name || ''}</div></div>
                        <div style="text-align: right;"><div style="font-size: 11px; color: #64748B;">PREȚ</div><div style="font-weight: 700; color: #A51C30;">${AmbiletUtils.formatCurrency(ticket.price)}</div></div>
                    </div>
                    <div style="text-align: center; padding-top: 12px; border-top: 1px solid #E2E8F0;">
                        ${(ticket.code || ticket.barcode) ? `<img src="${(typeof AmbiletQR !== 'undefined' && AmbiletQR.dataUrl(ticket.code || ticket.barcode, { size: 300 })) || ''}" style="width: 150px; height: 150px;" onerror="this.style.display='none';this.nextElementSibling.style.display='block'" />
                        <div style="display:none;padding:10px;border:2px solid #1E293B;border-radius:8px;font-family:monospace;font-size:14px;font-weight:bold;word-break:break-all">${ticket.code || ticket.barcode}</div>` : '<div style="padding:10px;color:#94A3B8;font-size:12px;">Cod indisponibil</div>'}
                        <div style="font-family: monospace; font-size: 11px; color: #64748B; margin-top: 6px;">${ticket.code || ticket.barcode || ''}</div>
                        ${ticket.ticket_series ? `<div style="font-family: monospace; font-size: 10px; color: #94A3B8; margin-top: 2px;">Serie: ${ticket.ticket_series}</div>` : ''}
                    </div>
                </div>
            `;
        }).join('');

        const printWindow = window.open('', '_blank');
        printWindow.document.write(`<!DOCTYPE html><html><head><title>Bilete - ${order.order_number}</title>
            <style>body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; padding: 20px; color: #1E293B; }
            @media print { body { padding: 0; } }</style></head>
            <body><div style="max-width: 500px; margin: 0 auto;">${ticketsHtml}</div>
            <scr` + `ipt>
            // Wait for QR code images to load before printing
            function waitForImages() {
                var imgs = document.querySelectorAll('img');
                var loaded = 0;
                var total = imgs.length;
                if (total === 0) { window.print(); return; }
                imgs.forEach(function(img) {
                    if (img.complete) { loaded++; if (loaded >= total) window.print(); }
                    else {
                        img.onload = function() { loaded++; if (loaded >= total) window.print(); };
                        img.onerror = function() { loaded++; if (loaded >= total) window.print(); };
                    }
                });
                // Fallback: print after 3 seconds even if images haven't loaded
                setTimeout(function() { window.print(); }, 3000);
            }
            waitForImages();
            <\/scr` + `ipt></body></html>`);
        printWindow.document.close();
    },

    addToCalendar() {
        const event = this.order?.event;
        if (!event) return;

        const title = event.name || event.title || 'Eveniment';
        const venue = typeof event.venue === 'object' ? (event.venue?.ro || event.venue?.en || '') : (event.venue || '');
        const location = venue + (event.city ? ', ' + event.city : '');
        const startDate = event.date ? new Date(event.date) : null;

        if (!startDate) {
            if (typeof AmbiletNotifications !== 'undefined') {
                AmbiletNotifications.info('Data evenimentului nu este disponibilă.');
            }
            return;
        }

        // Format dates for Google Calendar (YYYYMMDDTHHmmssZ)
        const formatGCal = (d) => d.toISOString().replace(/[-:]/g, '').replace(/\.\d{3}/, '');
        const endDate = new Date(startDate.getTime() + 3 * 60 * 60 * 1000); // +3 hours default

        const gcalUrl = 'https://www.google.com/calendar/render?action=TEMPLATE'
            + '&text=' + encodeURIComponent(title)
            + '&dates=' + formatGCal(startDate) + '/' + formatGCal(endDate)
            + '&location=' + encodeURIComponent(location)
            + '&details=' + encodeURIComponent('Bilete achiziționate pe ' + (window.AMBILET?.siteName || 'bilete.online'));

        window.open(gcalUrl, '_blank');
    },

    renderTickets(tickets) {
        const container = document.getElementById('ticketsScroll');
        const indicators = document.getElementById('scrollIndicators');
        const total = tickets.length;

        if (total === 0) {
            // Opened without the order key: tickets stay hidden, they are in the email
            // and behind the download button (which asks for the order email).
            document.getElementById('ticketsCount').textContent = this.order?.tickets_locked
                ? this.t('tickets_in_email')
                : this.t('no_tickets');
            return;
        }

        const ticketWord = total > 1 ? this.t('tickets_plural') : this.t('tickets_singular');
        const eventName = this.order?.event?.name || this.order?.event?.title || this.t('event');
        document.getElementById('ticketsCount').textContent = `${total} ${ticketWord} ${this.t('for_event')} ${eventName}`;

        container.innerHTML = tickets.map((ticket, idx) => this.renderTicketCard(ticket, idx, total)).join('');

        // Scroll indicators
        indicators.innerHTML = tickets.map((_, idx) =>
            `<div class="scroll-dot ${idx === 0 ? 'active' : ''}" data-index="${idx}"></div>`
        ).join('');

        // Scroll event listener
        container.addEventListener('scroll', () => {
            const cardWidth = container.querySelector('.ticket-card')?.offsetWidth + 16 || 296;
            const activeIndex = Math.round(container.scrollLeft / cardWidth);

            indicators.querySelectorAll('.scroll-dot').forEach((dot, i) => {
                dot.classList.toggle('active', i === activeIndex);
            });
        });

        // Click on indicators
        indicators.querySelectorAll('.scroll-dot').forEach(dot => {
            dot.addEventListener('click', function() {
                const index = parseInt(this.dataset.index);
                const cardWidth = container.querySelector('.ticket-card')?.offsetWidth + 16 || 296;
                container.scrollTo({ left: index * cardWidth, behavior: 'smooth' });
            });
        });

        // Mouse drag support for desktop
        let isDragging = false, startX = 0, scrollStart = 0;
        container.addEventListener('mousedown', (e) => {
            isDragging = true;
            startX = e.pageX;
            scrollStart = container.scrollLeft;
            container.classList.add('dragging');
        });
        document.addEventListener('mousemove', (e) => {
            if (!isDragging) return;
            e.preventDefault();
            container.scrollLeft = scrollStart - (e.pageX - startX);
        });
        document.addEventListener('mouseup', () => {
            if (!isDragging) return;
            isDragging = false;
            container.classList.remove('dragging');
        });

        // Keyboard arrow support
        container.setAttribute('tabindex', '0');
        container.addEventListener('keydown', (e) => {
            const cardWidth = container.querySelector('.ticket-card')?.offsetWidth + 16 || 296;
            if (e.key === 'ArrowRight') { e.preventDefault(); container.scrollBy({ left: cardWidth, behavior: 'smooth' }); }
            if (e.key === 'ArrowLeft') { e.preventDefault(); container.scrollBy({ left: -cardWidth, behavior: 'smooth' }); }
        });
    },

    renderTicketCard(ticket, idx, total) {
        const barcodeLines = Array(15).fill(0).map(() =>
            `<div class="barcode-line" style="height: ${20 + Math.random() * 15}px;"></div>`
        ).join('');

        const event = this.order?.event;
        const eventTitle = event?.name || event?.title || 'Eveniment';
        const eventDate = event?.date ? AmbiletUtils.formatDate(event.date, 'medium') : '';
        const eventTime = event?.time || event?.doors_open || (event?.date ? new Date(event.date).toLocaleTimeString('ro-RO', {hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Bucharest'}) : '');
        const eventVenue = event?.venue ? (typeof event.venue === 'object' ? (event.venue.ro || event.venue.en || Object.values(event.venue)[0] || '') : event.venue) : '';
        const siteName = window.AMBILET?.siteName || 'Ambilet';

        return `
            <div class="ticket-card" data-index="${idx}">
                <div class="ticket-card-header">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-xs opacity-70">${siteName} TICKET</span>
                        <span class="text-xs font-bold bg-white/20 px-2 py-0.5 rounded">${idx + 1} / ${total}</span>
                    </div>
                    <h3 class="text-lg font-bold">${ticket.type || ticket.type_name || 'Bilet'}</h3>
                </div>
                <div class="ticket-card-body">
                    <div class="ticket-dashed-line"></div>

                    <div class="mt-4 space-y-3">
                        <div>
                            <p class="text-xs tracking-wide uppercase text-muted">Eveniment</p>
                            <p class="font-bold text-secondary">${eventTitle}</p>
                        </div>
                        <div class="flex gap-4">
                            <div>
                                <p class="text-xs tracking-wide uppercase text-muted">Data</p>
                                <p class="font-semibold text-secondary">${eventDate}</p>
                            </div>
                            ${eventTime ? `
                            <div>
                                <p class="text-xs tracking-wide uppercase text-muted">Ora</p>
                                <p class="font-semibold text-secondary">${eventTime}</p>
                            </div>
                            ` : ''}
                        </div>
                        <div>
                            <p class="text-xs tracking-wide uppercase text-muted">Locație</p>
                            <p class="font-semibold text-secondary">${eventVenue}${event?.city ? ', ' + event.city : ''}</p>
                        </div>
                        ${ticket.seat ? `
                        <div class="flex flex-wrap gap-4">
                            ${ticket.seat.section_name ? `
                            <div>
                                <p class="text-xs tracking-wide uppercase text-muted">Secțiune</p>
                                <p class="font-semibold text-secondary">${ticket.seat.section_name}</p>
                            </div>` : ''}
                            ${ticket.seat.row_label ? `
                            <div>
                                <p class="text-xs tracking-wide uppercase text-muted">Rând</p>
                                <p class="font-semibold text-secondary">${ticket.seat.row_label}</p>
                            </div>` : ''}
                            ${ticket.seat.seat_number ? `
                            <div>
                                <p class="text-xs tracking-wide uppercase text-muted">Loc</p>
                                <p class="font-semibold text-secondary">${ticket.seat.seat_number}</p>
                            </div>` : ''}
                        </div>
                        ` : ''}
                        <div class="flex items-center justify-between pt-2">
                            <div>
                                <p class="text-xs text-muted">Participant</p>
                                <p class="text-sm font-semibold text-secondary">${ticket.attendee_name || this.order?.billing_address || 'Participant'}</p>
                            </div>
                            <div class="text-right">
                                <p class="text-xs text-muted">Preț</p>
                                <p class="font-bold text-primary">${AmbiletUtils.formatCurrency(ticket.price)}</p>
                            </div>
                        </div>
                        ${ticket.has_insurance ? `
                        <div class="inline-flex items-center gap-1 px-2 py-1 mt-2 text-xs font-medium text-green-700 rounded-full bg-green-50">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                            Asigurat - Taxa de retur
                        </div>
                        ` : ''}
                    </div>

                    <div class="ticket-barcode">${barcodeLines}</div>
                    <p class="text-center text-[10px] text-muted mt-2">${ticket.code || ticket.barcode || ''}</p>
                    ${ticket.ticket_series ? `<p class="text-center text-[10px] text-muted">Serie: ${ticket.ticket_series}</p>` : ''}
                </div>
            </div>
        `;
    },

    copyLink() {
        const url = window.location.origin + '/bilete/' + (this.order?.event?.slug || 'event');
        navigator.clipboard.writeText(url).then(() => {
            if (typeof AmbiletNotifications !== 'undefined') {
                AmbiletNotifications.success('Link copiat în clipboard!');
            } else {
                alert('Link copiat în clipboard!');
            }
        });
    }
};

document.addEventListener('DOMContentLoaded', () => ThankYouPage.init());

// Restored from the browser cache (Back from the payment page): reload so the order state is current.
window.addEventListener('pageshow', (e) => {
    if (e.persisted) window.location.reload();
});
