const CheckoutPage = {
    items: [],
    taxes: [],
    insurance: null,
    insuranceSelected: false,
    culturalCardSurchargeRate: 0, // % extra for cultural card transactions (loaded from API)
    culturalCardEnabled: false,
    totals: { subtotal: 0, tax: 0, discount: 0, insurance: 0, culturalCardSurcharge: 0, total: 0, savings: 0 },
    timerInterval: null,
    endTime: null,

    /**
     * Back from the processor without paying: the cart was emptied when the customer left and
     * the seats are still reserved on that order (taken on the map), so offer to pay it.
     */
    async offerPendingPayment() {
        const p = window.AmbiletPendingPayment && AmbiletPendingPayment.get();
        const box = document.getElementById('empty-cart');
        if (!p || !box) return;
        const num = String(p.order_number || '').replace(/[^A-Za-z0-9-]/g, '');
        // Only an order still waiting for payment can be resumed (it may have been paid meanwhile).
        try {
            const res = await AmbiletAPI.get('/order-confirmation/' + num);
            const o = res && res.data && res.data.order;
            if (!o || o.status !== 'pending') {
                AmbiletPendingPayment.clear();
                return;
            }
        } catch (e) {
            return;
        }
        const wrap = document.createElement('div');
        wrap.className = 'p-6 mb-6 text-left border rounded-2xl border-border bg-surface';
        wrap.innerHTML = `
            <h3 class="mb-1 text-lg font-bold text-secondary">Plata nu a fost finalizată</h3>
            <p class="mb-4 text-muted">Comanda ${num} te așteaptă, iar locurile sunt încă rezervate pentru tine.</p>
            <button type="button" id="resumePaymentBtn" class="inline-flex items-center gap-2 px-6 py-3 font-bold text-white btn-primary bg-primary rounded-xl">
                Continuă plata${p.total ? ' ' + AmbiletUtils.formatCurrency(p.total) : ''}
            </button>`;
        box.prepend(wrap);
        const btn = wrap.querySelector('#resumePaymentBtn');
        btn.addEventListener('click', async () => {
            btn.disabled = true;
            btn.textContent = 'Se redirecționează către plată...';
            try {
                await AmbiletPendingPayment.resume(p);
            } catch (e) {
                wrap.innerHTML = '<p class="text-muted">Rezervarea pentru comanda ' + num + ' nu mai e activă. Alege din nou biletele.</p>';
            }
        });
    },

    async init() {
        // A cart handed over from an in-app browser (see InAppHandoff) must
        // land in localStorage before anything reads the cart.
        await InAppHandoff.restore();
        this.items = AmbiletCart.getItems();
        this.loadTaxes();

        if (this.items.length === 0) {
            document.getElementById('checkout-loading').classList.add('hidden');
            document.getElementById('empty-cart').classList.remove('hidden');
            this.offerPendingPayment();
            return;
        }

        // CAPI InitiateCheckout (Layer B bridge). Fires once when the
        // checkout page loads with at least one item.
        try {
            if (window.EPASTracking && typeof EPASTracking.trackBeginCheckout === 'function') {
                const totalValue = this.items.reduce(
                    (sum, item) => sum + ((item.ticketType?.price || 0) * AmbiletCart.paidQuantity(item)),
                    0
                );
                const firstEventId = this.items[0]?.eventId || null;
                if (firstEventId) {
                    EPASTracking.trackBeginCheckout(firstEventId, totalValue, 'RON', {
                        marketplace_event_id: firstEventId,
                        num_items: this.items.reduce((s, i) => s + (i.quantity || 0), 0),
                    });
                }
            }
        } catch (e) {
            // Tracking must never break checkout
        }

        // Load checkout features (insurance, etc.)
        await this.loadCheckoutFeatures();

        this.setupTimer();
        this.setupPaymentOptions();
        this.setupTermsCheckbox();
        this.setupInsuranceCheckbox();
        this.setupGiftCard();
        this.prefillBuyerInfo();
        this.renderBeneficiaries();
        this.renderSummary();

        document.getElementById('checkout-loading').classList.add('hidden');
        document.getElementById('checkout-form').classList.remove('hidden');
        document.getElementById('summary-section').classList.remove('hidden');

        // The cart drawer (header.js) can change quantities while the
        // user is on /finalizare. Each mutation triggers AmbiletCart's
        // revalidate, which fires `ambilet:cart:promo` (and the cart
        // itself fires `ambilet:cart:update`). Refresh items + summary
        // so the price box stays in sync without requiring a full
        // page reload.
        const refresh = () => {
            this._awaitingTotalConfirm = null; // the cart changed: a held total no longer applies
            this.items = AmbiletCart.getItems();
            this.renderBeneficiaries();
            this.renderSummary();
        };
        window.addEventListener('ambilet:cart:update', refresh);
        window.addEventListener('ambilet:cart:promo', refresh);

        InAppHandoff.showBanner(this.items);
    },

    async loadCheckoutFeatures() {
        try {
            const response = await AmbiletAPI.get('/checkout.features');
            if (response.success && response.data) {
                // Marketplace VAT (added to the on-top commission and the insurance fee); 0 = none
                this.vatRate = parseFloat(response.data.marketplace_vat_rate) || 0;
                if (typeof AmbiletCart !== 'undefined' && AmbiletCart.setVatRate) AmbiletCart.setVatRate(this.vatRate);
                if (this.vatRate > 0 && this.items?.length) this.renderSummary();

                // Factură pe persoană juridică
                if (response.data.company_invoice && response.data.company_invoice.enabled) {
                    this.setupCompanyInvoice();
                }

                // Handle cultural card settings
                if (response.data.cultural_card && response.data.cultural_card.enabled) {
                    this.culturalCardEnabled = true;
                    this.culturalCardSurchargeRate = response.data.cultural_card.surcharge_percent || 4;
                    const rateEl = document.getElementById('cultural-card-rate');
                    if (rateEl) rateEl.textContent = String(this.culturalCardSurchargeRate).replace('.', ',') + '%';
                    this.showCulturalCardOption();
                }

                // Handle ticket insurance
                if (response.data.ticket_insurance && response.data.ticket_insurance.enabled && response.data.ticket_insurance.show_in_checkout) {
                    this.insurance = response.data.ticket_insurance;

                    // Determine eligible items based on apply_to setting
                    const applyTo = this.insurance.apply_to || 'all';
                    let eligibleItems, ineligibleItems;

                    if (applyTo === 'refundable_only') {
                        // Only refundable tickets qualify
                        eligibleItems = this.items.filter(item => item.ticketType?.is_refundable);
                        ineligibleItems = this.items.filter(item => !item.ticketType?.is_refundable);
                    } else {
                        // All tickets qualify
                        eligibleItems = [...this.items];
                        ineligibleItems = [];
                    }

                    const hasEligible = eligibleItems.length > 0;
                    const isMixed = hasEligible && ineligibleItems.length > 0;

                    // Only show insurance if cart has at least one eligible ticket
                    if (!hasEligible) {
                        this.insurance = null;
                        return;
                    }

                    // Store eligibility info for calculation
                    this.insurance._refundableItems = eligibleItems;
                    this.insurance._isMixed = isMixed;

                    this.setupInsuranceUI();
                }
            }
        } catch (error) {
            // Features endpoint optional — fall through silently
        }
    },

    // ==================== FACTURĂ PE PERSOANĂ JURIDICĂ ====================
    company: null,

    // Card cadou: cod + PIN verificate pe server; suma se scade din total la plată
    giftCard: null,

    setupGiftCard() {
        const toggle = document.getElementById('gift-card-toggle');
        if (!toggle) return;
        const form = document.getElementById('gift-card-form');
        const msg = document.getElementById('gift-card-msg');
        const code = document.getElementById('gift-card-code');
        const pin = document.getElementById('gift-card-pin');
        const apply = document.getElementById('gift-card-apply');

        toggle.addEventListener('click', () => {
            const open = form.classList.toggle('hidden') === false;
            toggle.setAttribute('aria-expanded', String(open));
            if (open) code.focus();
        });

        const run = async () => {
            const c = code.value.trim().toUpperCase();
            const p = pin.value.trim();
            if (!c || !p) {
                msg.className = 'text-xs text-error';
                msg.textContent = 'Scrie codul și PIN-ul din emailul cardului.';
                return;
            }
            apply.disabled = true;
            apply.textContent = 'Se verifică...';
            msg.textContent = '';
            try {
                const res = await AmbiletAPI.post('/customer/gift-cards/check-balance', { code: c, pin: p });
                const d = res && res.data;
                if (!res || !res.success || !d) throw new Error(res && res.message);
                if (!d.is_usable || !(Number(d.balance) > 0)) {
                    throw new Error(d.status === 'expired' ? 'Cardul cadou a expirat.' : 'Pe acest card nu mai e nicio sumă de folosit.');
                }
                this.giftCard = { code: c, pin: p, balance: Number(d.balance) };
                form.classList.add('hidden');
                toggle.classList.add('hidden');
                document.getElementById('gift-card-applied').classList.remove('hidden');
                document.getElementById('gift-card-applied-code').textContent = d.code || c;
                this.renderSummary();
            } catch (e) {
                msg.className = 'text-xs text-error';
                msg.textContent = (e && e.message && !/Invalid|not found|Too Many/i.test(e.message))
                    ? e.message
                    : 'Codul sau PIN-ul nu e corect. Verifică emailul cardului.';
            } finally {
                apply.disabled = false;
                apply.textContent = 'Folosește cardul';
            }
        };
        apply.addEventListener('click', run);
        [code, pin].forEach((el) => el.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); run(); } }));

        document.getElementById('gift-card-remove').addEventListener('click', () => {
            this.giftCard = null;
            document.getElementById('gift-card-applied').classList.add('hidden');
            toggle.classList.remove('hidden');
            this.renderSummary();
            this.offerOwnGiftCard();
        });

        this.runGiftCard = run;
        this.offerOwnGiftCard();
    },

    // Cardul cadou primit de clientul logat (pe emailul lui sau salvat în cont):
    // îl propunem cu soldul, fără să mai scrie codul și PIN-ul.
    ownGiftCard: null,
    async offerOwnGiftCard() {
        const box = document.getElementById('gift-card-offer');
        if (!box || this.giftCard) { if (box) box.style.display = 'none'; return; }
        try {
            if (typeof AmbiletAuth === 'undefined' || !AmbiletAuth.isLoggedIn()) return;
            if (!this.ownGiftCard) {
                const res = await fetch('/api/proxy.php?action=gift-cards.my', {
                    headers: { 'Accept': 'application/json', 'Authorization': 'Bearer ' + AmbiletAuth.getToken() },
                    credentials: 'same-origin'
                }).then((r) => (r.ok ? r.json() : null));
                const cards = ((res && res.data && res.data.gift_cards) || [])
                    .filter((c) => c.type === 'received' && c.is_usable && Number(c.balance) > 0 && c.code && c.pin)
                    .sort((a, b) => Number(b.balance) - Number(a.balance));
                if (!cards.length) return;
                this.ownGiftCard = cards[0];
                document.getElementById('gift-card-offer-use').addEventListener('click', () => {
                    document.getElementById('gift-card-code').value = this.ownGiftCard.code;
                    document.getElementById('gift-card-pin').value = this.ownGiftCard.pin;
                    box.style.display = 'none';
                    if (this.runGiftCard) this.runGiftCard();
                });
            }
            const c = this.ownGiftCard;
            const lei = Number(c.balance).toLocaleString('ro-RO', { maximumFractionDigits: 2 });
            document.getElementById('gift-card-offer-text').innerHTML = 'Ai <b>' + lei + ' lei</b> pe cardul cadou'
                + (c.purchaser_name ? ' de la ' + String(c.purchaser_name).replace(/[&<>"']/g, '') : '') + '.';
            box.style.display = 'flex';
        } catch (e) { /* fără card propus, formularul rămâne */ }
    },

    setupCompanyInvoice() {
        const section = document.getElementById('company-invoice-section');
        if (!section) return;
        section.classList.remove('hidden');
        const input = document.getElementById('company-cui');
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') { e.preventDefault(); this.lookupCompany(); }
        });
        input.addEventListener('input', () => {
            // alt CUI = trebuie verificat din nou
            if (this.company && input.value.replace(/\s/g, '').toUpperCase().replace(/^RO/, '') !== String(this.company.cui)) {
                this.company = null;
                document.getElementById('company-card').classList.add('hidden');
                document.getElementById('company-pf-note').classList.add('hidden');
            }
        });
        // CUI-ul salvat în profil la o comandă anterioară
        const user = typeof AmbiletAuth !== 'undefined' ? AmbiletAuth.getUser() : null;
        const savedCui = user?.settings?.company_billing?.cui;
        if (savedCui) input.value = savedCui;
        document.getElementById('createAccountCheckbox')?.addEventListener('change', () => this.updateCompanyAccountNudge());
    },

    // Vizitator fără cont care cere factură pe firmă: îl îndemnăm să-și facă cont,
    // ca să-și regăsească facturile în Contul meu → Facturi.
    updateCompanyAccountNudge() {
        const nudge = document.getElementById('company-account-nudge');
        if (!nudge) return;
        const user = typeof AmbiletAuth !== 'undefined' ? AmbiletAuth.getUser() : null;
        const on = document.getElementById('companyInvoiceCheckbox')?.checked;
        const box = document.getElementById('createAccountCheckbox');
        nudge.classList.toggle('hidden', !on || !!user || !box);
        const done = !!box?.checked;
        document.getElementById('company-account-btn').classList.toggle('hidden', done);
        document.getElementById('company-account-done').classList.toggle('hidden', !done);
    },

    enableAccountForInvoices() {
        const box = document.getElementById('createAccountCheckbox');
        if (!box) return;
        box.checked = true;
        this.updateCompanyAccountNudge();
    },

    toggleCompanyInvoice() {
        const on = document.getElementById('companyInvoiceCheckbox').checked;
        document.getElementById('company-invoice-fields').classList.toggle('hidden', !on);
        this.updateCompanyAccountNudge();
        if (on) {
            const input = document.getElementById('company-cui');
            if (input.value.trim() && !this.company) this.lookupCompany();
            else input.focus();
        }
    },

    async lookupCompany() {
        const input = document.getElementById('company-cui');
        const btn = document.getElementById('company-cui-btn');
        const err = document.getElementById('company-cui-error');
        const card = document.getElementById('company-card');
        const pfNote = document.getElementById('company-pf-note');
        const cui = input.value.trim();
        err.classList.add('hidden');
        if (!cui) { input.focus(); return; }

        btn.disabled = true;
        const label = btn.textContent;
        btn.textContent = '...';
        try {
            const eventIds = [...new Set(this.items.map(i => parseInt(i.eventId || i.event?.id, 10)).filter(Boolean))];
            const res = await AmbiletAPI.post('/customer/company-invoice/lookup', { cui, event_ids: eventIds });
            const c = res.data.company;
            this.company = c;
            const esc = (v) => String(v || '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
            card.innerHTML = `<p class="font-semibold text-secondary">${esc(c.name)}</p>`
                + `<p class="mt-1 text-muted">CUI ${esc(c.fiscal_code)}${c.reg_com ? ' · ' + esc(c.reg_com) : ''}</p>`
                + `<p class="text-muted">${esc(c.address)}</p>`;
            card.classList.remove('hidden');

            const pf = res.data.organizers_without_invoice || [];
            if (pf.length) {
                const tpl = document.getElementById('company-invoice-section').dataset.pfNote || '%s';
                pfNote.textContent = tpl.replace('%s', pf.join(', '));
                pfNote.classList.remove('hidden');
            } else {
                pfNote.classList.add('hidden');
            }
        } catch (e) {
            this.company = null;
            card.classList.add('hidden');
            pfNote.classList.add('hidden');
            err.textContent = e.message || 'CUI-ul nu a putut fi verificat.';
            err.classList.remove('hidden');
        } finally {
            btn.disabled = false;
            btn.textContent = label;
        }
    },

    showCulturalCardOption() {
        const culturalOption = document.getElementById('cultural-card-option');
        if (culturalOption) {
            culturalOption.classList.remove('hidden');
        }
    },

    setupInsuranceUI() {
        if (!this.insurance) return;

        const section = document.getElementById('insurance-section');
        if (!section) return;

        // Show the insurance section
        section.classList.remove('hidden');

        // Update labels and content
        document.getElementById('insurance-label').textContent = this.insurance.label || 'Taxa de retur';
        document.getElementById('insurance-title').textContent = this.insurance.label || 'Protecție returnare bilete';
        document.getElementById('insurance-description').textContent = this.insurance.description || '';

        // Insurance always applies only to refundable tickets
        const isMixed = this.insurance._isMixed;
        const refundableItems = this.insurance._refundableItems || [];

        // Calculate applicable tickets count (only refundable)
        const applicableTickets = refundableItems.reduce((sum, item) => sum + (AmbiletCart.paidQuantity(item) || 1), 0);

        const insuranceAmount = this.calculateInsuranceAmount();

        // Show price per ticket info
        if (this.insurance.price_type === 'fixed') {
            const pricePerTicket = this.withVat(this.insurance.price || 0);
            document.getElementById('insurance-price').textContent = AmbiletUtils.formatCurrency(pricePerTicket) + '/bilet' + (this.vatRate > 0 ? ' (TVA inclus)' : '');
        } else {
            document.getElementById('insurance-price').textContent = this.insurance.price_percentage + '% din total' + (this.vatRate > 0 ? ' + TVA ' + this.vatRate + '%' : '');
        }

        // Show partial note for mixed carts (some eligible, some not)
        const partialNote = document.getElementById('insurance-partial-note');
        if (partialNote && isMixed) {
            const eligibleNames = refundableItems.map(item => {
                const ticketName = item.ticketType?.name || 'Bilet';
                const eventName = item.event?.title || item.event?.name || item.event_title || '';
                const eventDate = item.event?.date || item.event_date || '';
                const city = item.event?.city?.name || item.event?.city || item.event?.venue?.city || '';
                const details = [eventName, eventDate ? AmbiletUtils.formatDate(eventDate) : '', city].filter(Boolean).join(' · ');
                return details ? ticketName + ' (' + details + ')' : ticketName;
            }).join(', ');
            partialNote.textContent = 'Se aplică doar pentru biletele returnabile: ' + eligibleNames;
            partialNote.classList.remove('hidden');
        }

        // Show terms link if available
        if (this.insurance.terms_url) {
            const termsLink = document.getElementById('insurance-terms-link');
            termsLink.href = this.insurance.terms_url;
            termsLink.classList.remove('hidden');
        }

        // Pre-check if configured
        const checkbox = document.getElementById('insuranceCheckbox');
        if (this.insurance.pre_checked) {
            checkbox.checked = true;
            this.insuranceSelected = true;
        }

        // Update row label in summary to show ticket count
        document.getElementById('insurance-row-label').textContent = (this.insurance.label || 'Taxa de retur') + ' (' + applicableTickets + ' bilete)';
    },

    setupInsuranceCheckbox() {
        const checkbox = document.getElementById('insuranceCheckbox');
        if (!checkbox) return;

        checkbox.addEventListener('change', () => {
            this.insuranceSelected = checkbox.checked;

            // Update option styling
            const option = document.getElementById('insurance-option');
            if (option) {
                if (this.insuranceSelected) {
                    option.classList.add('border-success', 'bg-success/5');
                    option.classList.remove('border-border');
                } else {
                    option.classList.remove('border-success', 'bg-success/5');
                    option.classList.add('border-border');
                }
            }

            this.renderSummary();
        });

        // Trigger initial state if pre-checked
        if (this.insuranceSelected) {
            const option = document.getElementById('insurance-option');
            if (option) {
                option.classList.add('border-success', 'bg-success/5');
                option.classList.remove('border-border');
            }
        }
    },

    /** Marketplace VAT on a net amount (0 when the marketplace isn't a VAT payer). */
    vatOn(net) {
        const rate = this.vatRate || 0;
        return rate > 0 ? Math.round(net * rate) / 100 : 0;
    },

    withVat(net) {
        return Math.round((net + this.vatOn(net)) * 100) / 100;
    },

    /** NET insurance fee (what the server receives; it adds the VAT). */
    calculateInsuranceAmount() {
        if (!this.insurance) return 0;

        // Insurance always applies only to refundable tickets
        const applicableItems = this.insurance._refundableItems || [];

        if (applicableItems.length === 0) return 0;

        // Calculate total number of applicable tickets
        const applicableTickets = applicableItems.reduce((sum, item) => sum + (AmbiletCart.paidQuantity(item) || 1), 0);

        if (this.insurance.price_type === 'percentage') {
            // Calculate based on subtotal of applicable items only
            const subtotal = applicableItems.reduce((sum, item) => {
                const price = item.ticketType?.price || item.price || 0;
                return sum + (price * (AmbiletCart.paidQuantity(item) || 1));
            }, 0);
            return Math.round(subtotal * (this.insurance.price_percentage / 100) * 100) / 100;
        }

        // Fixed price per ticket x number of applicable tickets
        const pricePerTicket = this.insurance.price || 0;
        return Math.round(pricePerTicket * applicableTickets * 100) / 100;
    },

    setupTimer() {
        const savedEndTime = localStorage.getItem('cart_end_time');
        const timerBar = document.getElementById('timer-bar');

        if (savedEndTime && parseInt(savedEndTime) > Date.now()) {
            this.endTime = parseInt(savedEndTime);
            timerBar.classList.remove('hidden');
            this.updateCountdown();
            this.timerInterval = setInterval(() => this.updateCountdown(), 1000);
        } else if (this.items.length > 0) {
            // Start a new timer if cart has items but no saved time
            this.endTime = Date.now() + (15 * 60 * 1000); // 15 minutes
            localStorage.setItem('cart_end_time', this.endTime);
            timerBar.classList.remove('hidden');
            this.updateCountdown();
            this.timerInterval = setInterval(() => this.updateCountdown(), 1000);
        }
    },

    updateCountdown() {
        const remaining = Math.max(0, this.endTime - Date.now());
        const minutes = Math.floor(remaining / 60000);
        const seconds = Math.floor((remaining % 60000) / 1000);

        const countdownEl = document.getElementById('countdown');
        if (!countdownEl) return;

        countdownEl.textContent = `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;

        if (remaining <= 0) {
            clearInterval(this.timerInterval);
            countdownEl.textContent = '00:00';
            countdownEl.classList.remove('text-warning');
            countdownEl.classList.add('text-primary');
            AmbiletCart.clear();
            localStorage.removeItem('cart_end_time');
            if (typeof AmbiletNotifications !== 'undefined') {
                AmbiletNotifications.warning('Timpul de rezervare a expirat. Biletele au fost eliberate.');
            }
            // Redirect to cart page after short delay
            setTimeout(() => {
                window.location.href = '/cos';
            }, 2000);
        } else if (remaining < 60000) {
            // Less than 1 minute - make it red
            countdownEl.classList.remove('text-warning');
            countdownEl.classList.add('text-primary');
        }
    },

    setupPaymentOptions() {
        document.querySelectorAll('.payment-option').forEach(option => {
            option.addEventListener('click', function() {
                document.querySelectorAll('.payment-option').forEach(o => o.classList.remove('selected'));
                this.classList.add('selected');
                this.querySelector('input[type="radio"]').checked = true;

                const value = this.querySelector('input').value;
                const cardForm = document.getElementById('cardForm');
                cardForm.style.display = value === 'card' ? 'block' : 'none';
                const culturalInfo = document.getElementById('culturalCardInfo');
                if (culturalInfo) culturalInfo.style.display = value === 'card_cultural' ? 'block' : 'none';

                // Re-render summary to update cultural card surcharge
                CheckoutPage.renderSummary();
            });
        });
    },

    setupTermsCheckbox() {
        document.getElementById('termsCheckbox').addEventListener('change', function() {
            document.getElementById('payBtn').disabled = !this.checked;
        });
    },

    loadTaxes() {
        // Load ALL taxes from cart items (both included in price and added on top)
        if (this.items.length > 0 && this.items[0].event?.taxes?.length > 0) {
            this.taxes = this.items[0].event.taxes.filter(t => t.is_active !== false);
        } else {
            this.taxes = [];
        }
    },

    prefillBuyerInfo() {
        const user = typeof AmbiletAuth !== 'undefined' ? AmbiletAuth.getUser() : null;
        const loginBtn = document.getElementById('guest-login-btn');
        const createAccountRow = document.getElementById('create-account-row');

        if (user) {
            // User is logged in - prefill fields
            document.getElementById('buyer-first-name').value = user.first_name || '';
            document.getElementById('buyer-last-name').value = user.last_name || user.name || '';
            document.getElementById('buyer-email').value = user.email || '';
            document.getElementById('buyer-email-confirm').value = user.email || '';
            document.getElementById('buyer-phone').value = user.phone || '';
            // Hide login button and create account checkbox
            if (loginBtn) loginBtn.classList.add('hidden');
            loginBtn?.classList.remove('flex');
            if (createAccountRow) createAccountRow.classList.add('hidden');
        } else {
            // Guest - show login button and create account checkbox
            if (loginBtn) {
                loginBtn.classList.remove('hidden');
                loginBtn.classList.add('flex');
            }
            if (createAccountRow) createAccountRow.classList.remove('hidden');
        }

        // Add email confirmation validation on blur
        const emailConfirm = document.getElementById('buyer-email-confirm');
        emailConfirm.addEventListener('blur', () => this.validateEmailMatch());
        document.getElementById('buyer-email').addEventListener('blur', () => this.validateEmailMatch());
    },

    showLoginModal() {
        const modal = document.getElementById('login-modal');
        if (modal) {
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            document.getElementById('login-email').focus();
        }
    },

    hideLoginModal() {
        const modal = document.getElementById('login-modal');
        if (modal) {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
    },

    async handleLogin(event) {
        event.preventDefault();

        const email = document.getElementById('login-email').value;
        const password = document.getElementById('login-password').value;
        const submitBtn = document.getElementById('login-submit-btn');
        const btnText = document.getElementById('login-btn-text');

        // Disable button and show loading
        submitBtn.disabled = true;
        btnText.innerHTML = '<svg class="inline w-5 h-5 mr-2 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg> Se conectează...';

        try {
            const result = await AmbiletAuth.login(email, password, true);
            if (result.success) {
                AmbiletNotifications.success('Conectare reușită!');
                this.hideLoginModal();

                // Prefill buyer info with new user data
                const user = AmbiletAuth.getUser();
                if (user) {
                    document.getElementById('buyer-first-name').value = user.first_name || '';
                    document.getElementById('buyer-last-name').value = user.last_name || user.name || '';
                    document.getElementById('buyer-email').value = user.email || '';
                    document.getElementById('buyer-email-confirm').value = user.email || '';
                    document.getElementById('buyer-phone').value = user.phone || '';
                }

                // Hide login button and create account checkbox
                const loginBtn = document.getElementById('guest-login-btn');
                if (loginBtn) {
                    loginBtn.classList.add('hidden');
                    loginBtn.classList.remove('flex');
                }
                const createAccountRow = document.getElementById('create-account-row');
                if (createAccountRow) createAccountRow.classList.add('hidden');
                CheckoutPage.updateCompanyAccountNudge();
            } else {
                AmbiletNotifications.error(result.message || 'Email sau parola incorectă');
            }
        } catch (error) {
            AmbiletNotifications.error('Eroare la conectare. Încearcă din nou.');
        } finally {
            submitBtn.disabled = false;
            btnText.textContent = 'Conectează-te';
        }

        return false;
    },

    validateEmailMatch() {
        const email = document.getElementById('buyer-email').value.trim();
        const emailConfirm = document.getElementById('buyer-email-confirm').value.trim();
        const errorEl = document.getElementById('email-mismatch-error');
        const confirmInput = document.getElementById('buyer-email-confirm');

        if (emailConfirm && email !== emailConfirm) {
            errorEl.classList.remove('hidden');
            confirmInput.classList.add('border-primary');
            return false;
        } else {
            errorEl.classList.add('hidden');
            confirmInput.classList.remove('border-primary');
            return true;
        }
    },

    renderBeneficiaries() {
        const container = document.getElementById('beneficiariesList');
        let html = '';
        let ticketNum = 0;

        this.items.forEach((item, itemIndex) => {
            // Offer lines also issue the free "Invitatie" tickets (same order
            // as the server: paid first, then free).
            const paidQty = AmbiletCart.paidQuantity(item);
            const qty = (paidQty + AmbiletCart.freeQuantity(item)) || 1;
            for (let i = 0; i < qty; i++) {
                ticketNum++;
                // Handle both AmbiletCart format and legacy format
                const price = item.ticketType?.price || item.price || 0;
                const originalPrice = item.ticketType?.originalPrice || item.original_price || 0;
                const ticketTypeName = i >= paidQty && AmbiletCart.offerOf(item)
                    ? AmbiletCart.offerFreeLabel(item)
                    : (item.ticketType?.name || item.ticket_type_name || 'Bilet');
                const eventTitle = item.event?.title || item.event_title || 'Eveniment';
                const hasDiscount = originalPrice && originalPrice > price;
                const discountPercent = hasDiscount ? Math.round((1 - price / originalPrice) * 100) : 0;

                html += `
                    <div class="p-4 border-2 beneficiary-card border-border rounded-xl">
                        <div class="flex items-center justify-between mb-4">
                            <div class="flex items-center gap-3">
                                <div class="flex items-center justify-center w-10 h-10 font-bold text-white rounded-lg date-badge">${ticketNum}</div>
                                <div>
                                    <p class="font-semibold text-secondary">${ticketTypeName}</p>
                                    <p class="text-xs text-muted">${eventTitle}</p>
                                </div>
                            </div>
                        </div>
                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <label class="block mb-2 text-sm font-medium text-secondary">Nume beneficiar *</label>
                                <input type="text" placeholder="Nume complet" class="w-full px-4 py-3 border-2 beneficiary-input beneficiary-name input-field border-border rounded-xl focus:outline-none" data-item="${itemIndex}" data-index="${i}">
                            </div>
                            <div>
                                <label class="block mb-2 text-sm font-medium text-secondary">Email beneficiar *</label>
                                <input type="email" placeholder="email@exemplu.com" class="w-full px-4 py-3 border-2 beneficiary-input beneficiary-email input-field border-border rounded-xl focus:outline-none" data-item="${itemIndex}" data-index="${i}">
                            </div>
                        </div>
                    </div>
                `;
            }
        });

        container.innerHTML = html;
        document.getElementById('beneficiaries-count').textContent = `${ticketNum} bilete`;
    },

    toggleBeneficiaries() {
        const checkbox = document.getElementById('differentBeneficiaries');
        const beneficiariesList = document.getElementById('beneficiariesList');
        const allTicketsToEmail = document.getElementById('allTicketsToEmail');

        if (checkbox.checked) {
            // Show beneficiaries form
            beneficiariesList.classList.remove('hidden');
            allTicketsToEmail.classList.add('hidden');
        } else {
            // Hide beneficiaries form - use buyer data for all
            beneficiariesList.classList.add('hidden');
            allTicketsToEmail.classList.remove('hidden');
        }
    },

    renderSummary() {
        // Group items by event
        const eventGroups = {};
        let baseSubtotal = 0;
        let totalCommission = 0;
        let totalCommissionVat = 0;
        let savings = 0;
        let totalQty = 0;
        let hasAddedOnTopCommission = false;

        this.items.forEach(item => {
            const eventId = item.eventId || item.event?.id || 'unknown';
            const eventTitle = item.event?.title || item.event?.name || item.event_title || 'Eveniment';
            const eventImage = item.event?.image || item.event_image || '/assets/images/default-event.jpg';
            const eventDate = item.event?.date || item.event_date || '';
            const venueName = item.event?.venue?.name || (typeof item.event?.venue === 'string' ? item.event.venue : '') || item.venue_name || '';

            const cityName = item.event?.city?.name || item.event?.city || item.event?.venue?.city || '';

            if (!eventGroups[eventId]) {
                eventGroups[eventId] = {
                    title: eventTitle,
                    image: eventImage,
                    date: eventDate,
                    venue: venueName,
                    city: cityName,
                    tickets: [],
                    subtotal: 0,
                    commission: 0
                };
            }

            const price = item.ticketType?.price || item.price || 0;
            const originalPrice = item.ticketType?.originalPrice || item.original_price || 0;
            const ticketTypeName = item.ticketType?.name || item.ticket_type_name || 'Bilet';
            const qty = item.quantity || 1;

            // Calculate per-ticket commission using cart helper
            const commission = AmbiletCart.calculateItemCommission(item);
            let itemCommission = 0;
            if (commission.mode === 'added_on_top') {
                itemCommission = commission.amount;
                hasAddedOnTopCommission = true;
            }

            // "Cumperi X primești Y gratis": only the paid tickets cost money.
            const paidQty = AmbiletCart.paidQuantity(item);
            const freeQty = AmbiletCart.freeQuantity(item);
            const itemTotal = price * paidQty;
            const commissionTotal = itemCommission * paidQty;

            baseSubtotal += itemTotal;
            totalCommission += commissionTotal;
            // VAT per cart line, as the server rounds it (per ticket type)
            totalCommissionVat += this.vatOn(Math.round(commissionTotal * 100) / 100);
            totalQty += paidQty + freeQty;
            eventGroups[eventId].subtotal += itemTotal;
            eventGroups[eventId].commission += commissionTotal;

            const hasDiscount = originalPrice && originalPrice > price;
            if (hasDiscount) {
                savings += (originalPrice - price) * paidQty;
            }

            if (freeQty > 0) {
                eventGroups[eventId].tickets.push({
                    name: AmbiletCart.offerFreeLabel(item),
                    qty: freeQty,
                    price: 0,
                    lineTotal: 0,
                    isFreeWithCode: true,
                    hasDiscount: false,
                    originalPrice: 0,
                });
            }

            eventGroups[eventId].tickets.push({
                name: ticketTypeName,
                qty: paidQty,
                price: price,
                lineTotal: itemTotal,
                isFreeWithCode: !!item.ticketType?.is_free_with_code,
                hasDiscount: hasDiscount,
                originalPrice: originalPrice,
                visitDate: item.meta?.visit_date || item.event?.visit_date || null,
                vehicleInfo: item.meta?.vehicle_info || null,
                isParking: item.ticketType?.is_parking || false,
                requiresVehicleInfo: item.ticketType?.requires_vehicle_info || false,
                // Leisure guide bonus flags (persistate din leisure-venue addToCart) -
                // folosite pentru rendering "+1 Ghid grup gratuit" in preview.
                isGroupTicket: item.ticketType?.is_group_ticket || false,
                groupIncludesGuide: item.ticketType?.group_includes_guide || false,
                groupGuideLabel: item.ticketType?.group_guide_label || null,
                minPerOrder: item.ticketType?.min_per_order || 1,
            });
        });

        const eventIds = Object.keys(eventGroups);
        const hasMultipleEvents = eventIds.length > 1;

        // Event info - only show for single event
        const eventInfo = document.getElementById('event-info');
        if (hasMultipleEvents) {
            eventInfo.style.display = 'none';
        } else {
            eventInfo.style.display = '';
            const firstGroup = eventGroups[eventIds[0]];
            eventInfo.innerHTML = `
                <img src="${firstGroup.image}" alt="Event" class="object-cover w-20 h-20 rounded-xl" loading="lazy">
                <div>
                    <h3 class="font-bold text-secondary">${firstGroup.title}</h3>
                    <p class="text-sm text-muted">${firstGroup.date ? AmbiletUtils.formatDate(firstGroup.date) : ''}</p>
                    <p class="text-sm text-muted">${firstGroup.venue}</p>
                </div>
            `;
        }

        // Items summary - grouped by event
        const itemsSummary = document.getElementById('items-summary');
        let itemsHtml = '';

        eventIds.forEach((eventId, eventIndex) => {
            const group = eventGroups[eventId];

            // Show event title as header if multiple events
            if (hasMultipleEvents) {
                if (eventIndex > 0) {
                    itemsHtml += '<div class="pt-3 mt-3 border-t border-border"></div>';
                }
                // Build event info string: title (date, venue, city)
                let eventDetails = [];
                if (group.date) eventDetails.push(AmbiletUtils.formatDate(group.date, 'short'));
                if (group.venue) eventDetails.push(group.venue);
                const city = group.city || '';
                if (city && city !== group.venue) eventDetails.push(city);
                const detailsStr = eventDetails.length > 0 ? ` <span class="font-normal text-muted">(${eventDetails.join(', ')})</span>` : '';
                itemsHtml += `<div class="mb-2 text-sm font-bold text-secondary">${group.title}${detailsStr}</div>`;
            }

            // Show tickets for this event
            group.tickets.forEach(ticket => {
                const visitDateHtml = ticket.visitDate ? `<div class="text-xs text-gray-400 mt-0.5">Data vizită: ${AmbiletUtils.formatDate(ticket.visitDate)}</div>` : '';
                const vehiclePlates = ticket.vehicleInfo?.license_plates?.filter(p => p)?.join(', ') || '';
                const vehicleHtml = vehiclePlates ? `<div class="text-xs text-gray-400">Nr. înmatriculare: ${vehiclePlates}</div>` : '';
                itemsHtml += `
                    <div class="flex justify-between text-sm">
                        <div>
                            <span class="text-muted">${ticket.qty}x ${ticket.name}</span>
                            ${visitDateHtml}
                            ${vehicleHtml}
                        </div>
                        <div class="text-right shrink-0">
                            ${ticket.hasDiscount ? `<span class="mr-2 text-xs line-through text-muted">${AmbiletUtils.formatCurrency(ticket.originalPrice * ticket.qty)}</span>` : ''}
                            <span class="font-medium">${ticket.isFreeWithCode ? 'Gratuit' : AmbiletUtils.formatCurrency(ticket.lineTotal)}</span>
                        </div>
                    </div>
                `;
                // Leisure guide bonus: 1 bilet ghid gratuit per bilet grup daca qty >= min_per_order.
                // Mirror backend CheckoutController@1270 - user vede bonusul in preview.
                if (ticket.isGroupTicket && ticket.groupIncludesGuide) {
                    const minPerGroup = Math.max(1, parseInt(ticket.minPerOrder, 10) || 1);
                    if (ticket.qty >= minPerGroup) {
                        const guideLabel = (ticket.groupGuideLabel || '').toString().trim() || 'Ghid grup';
                        itemsHtml += `
                            <div class="flex justify-between text-sm text-amber-700 pl-3">
                                <span class="inline-flex items-center gap-1">${ambIcon('gift','w-4 h-4')} +1 × ${guideLabel} <span class="text-gray-500 text-xs">(gratuit)</span></span>
                                <span class="font-medium text-emerald-600">0,00 RON</span>
                            </div>
                        `;
                    }
                }
            });
        });

        itemsSummary.innerHTML = itemsHtml;

        // Calculate insurance if selected (net, then the gross the customer pays)
        let insuranceAmount = 0;
        let insuranceGross = 0;
        if (this.insuranceSelected && this.insurance) {
            insuranceAmount = this.calculateInsuranceAmount();
            insuranceGross = this.withVat(insuranceAmount);
        }
        totalCommissionVat = Math.round(totalCommissionVat * 100) / 100;

        // Promo code discount
        const promoDiscount = AmbiletCart.getPromoDiscount();

        // Total = base prices + commission + insurance - discount
        const subtotalWithCommission = baseSubtotal + totalCommission;
        const baseTotal = Math.max(0, subtotalWithCommission + totalCommissionVat + insuranceGross - promoDiscount);

        // Cultural card surcharge (applied on entire total including insurance)
        const paymentMethod = document.querySelector('input[name="payment"]:checked')?.value || 'card';
        // NET surcharge (sent to the server, which adds the VAT) and the gross paid
        let culturalCardSurcharge = 0;
        if (paymentMethod === 'card_cultural') {
            culturalCardSurcharge = Math.round(baseTotal * (this.culturalCardSurchargeRate / 100) * 100) / 100;
        }
        const culturalCardGross = this.withVat(culturalCardSurcharge);

        const fullTotal = baseTotal + culturalCardGross;
        // Card cadou: cât acoperă din total (restul se plătește cu cardul bancar)
        const giftApplied = this.giftCard ? Math.min(this.giftCard.balance, fullTotal) : 0;
        const total = Math.round((fullTotal - giftApplied) * 100) / 100;
        const points = Math.floor(total / 10);

        this.totals = { subtotal: subtotalWithCommission, tax: totalCommissionVat, discount: promoDiscount, insurance: insuranceAmount, insuranceGross, culturalCardSurcharge, total, savings };

        // Update DOM
        document.getElementById('summary-items').textContent = totalQty;
        document.getElementById('summary-subtotal').textContent = AmbiletUtils.formatCurrency(subtotalWithCommission);

        // Render commission as "Taxe procesare" in taxes container
        const taxesContainer = document.getElementById('taxes-container');
        if (taxesContainer) {
            if (hasAddedOnTopCommission && totalCommission > 0) {
                taxesContainer.innerHTML = '<div class="flex justify-between text-sm">' +
                    '<span class="text-muted">Taxe procesare</span>' +
                    '<span class="font-medium">' + AmbiletUtils.formatCurrency(totalCommission) + '</span>' +
                '</div>' +
                (totalCommissionVat > 0
                    ? '<div class="flex justify-between text-sm">' +
                        '<span class="text-muted">TVA taxe procesare (' + this.vatRate + '%)</span>' +
                        '<span class="font-medium">' + AmbiletUtils.formatCurrency(totalCommissionVat) + '</span>' +
                      '</div>'
                    : '');
            } else {
                taxesContainer.innerHTML = '';
            }
        }

        // Show/hide insurance row
        const insuranceRow = document.getElementById('insurance-row');
        if (insuranceRow) {
            if (this.insuranceSelected && insuranceAmount > 0) {
                insuranceRow.classList.remove('hidden');
                document.getElementById('insurance-row-amount').textContent = '+' + AmbiletUtils.formatCurrency(insuranceGross)
                    + (this.vatRate > 0 ? ' (incl. TVA ' + AmbiletUtils.formatCurrency(insuranceGross - insuranceAmount) + ')' : '');
            } else {
                insuranceRow.classList.add('hidden');
            }
        }

        // Show/hide cultural card surcharge row
        const culturalCardRow = document.getElementById('cultural-card-row');
        if (culturalCardRow) {
            if (culturalCardSurcharge > 0) {
                culturalCardRow.classList.remove('hidden');
                document.getElementById('cultural-card-amount').textContent = '+' + AmbiletUtils.formatCurrency(culturalCardGross);
            } else {
                culturalCardRow.classList.add('hidden');
            }
        }

        // Show/hide discount row (promo code)
        const discountRow = document.getElementById('discount-row');
        if (discountRow) {
            if (promoDiscount > 0) {
                const promo = AmbiletCart.getPromoCode();
                discountRow.classList.remove('hidden');
                document.getElementById('discount-label').textContent = 'Reducere' + (promo ? ' (' + promo.code + ')' : '');
                document.getElementById('discount-amount').textContent = '-' + AmbiletUtils.formatCurrency(promoDiscount);
            } else {
                discountRow.classList.add('hidden');
            }
        }

        const giftRow = document.getElementById('gift-card-row');
        if (giftRow) {
            giftRow.classList.toggle('hidden', !(giftApplied > 0));
            document.getElementById('gift-card-row-amount').textContent = '-' + AmbiletUtils.formatCurrency(giftApplied);
            const note = document.getElementById('gift-card-applied-note');
            if (note && this.giftCard) {
                const left = Math.max(0, this.giftCard.balance - giftApplied);
                note.textContent = 'Folosești ' + AmbiletUtils.formatCurrency(giftApplied) + ' din card' + (left > 0 ? '; rămân ' + AmbiletUtils.formatCurrency(left) + ' pe card.' : '.');
            }
        }

        document.getElementById('summary-total').textContent = AmbiletUtils.formatCurrency(total);
        document.getElementById('pay-btn-text').textContent = (giftApplied > 0 && total <= 0)
            ? 'Plătește cu cardul cadou'
            : `Plătește ${AmbiletUtils.formatCurrency(total)}`;
        document.getElementById('points-earned').textContent = `${points} puncte`;

        // Savings
        if (savings > 0) {
            document.getElementById('savings-text').classList.remove('hidden');
            document.getElementById('savings-amount').textContent = `Economisești ${AmbiletUtils.formatCurrency(savings)}!`;
        }
    },

    validateForm() {
        const buyerFirstName = document.getElementById('buyer-first-name').value.trim();
        const buyerLastName = document.getElementById('buyer-last-name').value.trim();
        const buyerEmail = document.getElementById('buyer-email').value.trim();
        const buyerEmailConfirm = document.getElementById('buyer-email-confirm').value.trim();
        const buyerPhone = document.getElementById('buyer-phone').value.trim();

        if (!buyerFirstName || !buyerLastName || !buyerEmail || !buyerEmailConfirm || !buyerPhone) {
            if (typeof AmbiletNotifications !== 'undefined') {
                AmbiletNotifications.error('Completează toate câmpurile obligatorii');
            }
            return false;
        }

        // Validate email match
        if (buyerEmail !== buyerEmailConfirm) {
            if (typeof AmbiletNotifications !== 'undefined') {
                AmbiletNotifications.error('Adresele de email nu coincid');
            }
            document.getElementById('buyer-email-confirm').focus();
            return false;
        }

        // Different holder per ticket: the fields are marked required, so they are. Empty ones used
        // to fall back silently to the buyer, so the ticket went to someone else than intended.
        if (document.getElementById('differentBeneficiaries')?.checked) {
            const emailOk = (v) => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v);
            let firstBad = null;
            document.querySelectorAll('.beneficiary-name, .beneficiary-email').forEach((input) => {
                const v = input.value.trim();
                const bad = input.classList.contains('beneficiary-email') ? !emailOk(v) : v.length < 2;
                input.setAttribute('aria-invalid', bad ? 'true' : 'false');
                input.style.borderColor = bad ? '#EF4444' : '';
                if (bad && !firstBad) firstBad = input;
            });
            if (firstBad) {
                if (typeof AmbiletNotifications !== 'undefined') {
                    AmbiletNotifications.error(firstBad.classList.contains('beneficiary-email')
                        ? 'Scrie un email valid pentru fiecare bilet sau debifează „Folosește date diferite pentru fiecare bilet”.'
                        : 'Scrie numele pentru fiecare bilet sau debifează „Folosește date diferite pentru fiecare bilet”.');
                }
                firstBad.focus();
                return false;
            }
        }

        if (!document.getElementById('termsCheckbox').checked) {
            if (typeof AmbiletNotifications !== 'undefined') {
                AmbiletNotifications.error('Trebuie să accepți termenii și condițiile');
            }
            return false;
        }

        // Factură pe firmă bifată: CUI-ul trebuie verificat
        const companyBox = document.getElementById('companyInvoiceCheckbox');
        if (companyBox && companyBox.checked && !this.company) {
            const msg = document.getElementById('company-invoice-section')?.dataset.required || 'Verifică CUI-ul firmei.';
            if (typeof AmbiletNotifications !== 'undefined') AmbiletNotifications.error(msg);
            document.getElementById('company-cui')?.focus();
            return false;
        }

        return true;
    },

    getBeneficiaries() {
        const beneficiaries = [];
        const useDifferentBeneficiaries = document.getElementById('differentBeneficiaries').checked;
        const buyerFirstName = document.getElementById('buyer-first-name').value.trim();
        const buyerLastName = document.getElementById('buyer-last-name').value.trim();
        const buyerName = `${buyerLastName} ${buyerFirstName}`.trim();
        const buyerEmail = document.getElementById('buyer-email').value.trim();

        // Count total tickets
        let ticketIndex = 0;
        this.items.forEach((item, itemIndex) => {
            // Must match renderBeneficiaries(): offer lines carry the free tickets too.
            const qty = (AmbiletCart.paidQuantity(item) + AmbiletCart.freeQuantity(item)) || 1;
            for (let i = 0; i < qty; i++) {
                if (useDifferentBeneficiaries) {
                    // Get values from beneficiary form
                    const nameInput = document.querySelector(`.beneficiary-name[data-item="${itemIndex}"][data-index="${i}"]`);
                    const emailInput = document.querySelector(`.beneficiary-email[data-item="${itemIndex}"][data-index="${i}"]`);
                    beneficiaries.push({
                        name: nameInput?.value.trim() || buyerName,
                        email: emailInput?.value.trim() || buyerEmail,
                        item_index: itemIndex,
                        ticket_index: i
                    });
                } else {
                    // Use buyer data for all tickets
                    beneficiaries.push({
                        name: buyerName,
                        email: buyerEmail,
                        item_index: itemIndex,
                        ticket_index: i
                    });
                }
                ticketIndex++;
            }
        });

        return beneficiaries;
    },

    async submit() {
        if (!this.validateForm()) return;

        const payBtn = document.getElementById('payBtn');
        const payBtnText = document.getElementById('pay-btn-text');

        payBtn.disabled = true;
        payBtnText.innerHTML = `
            <svg class="inline w-5 h-5 mr-2 animate-spin" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
            Se procesează...
        `;

        // Build customer data (backend expects 'customer' not 'buyer')
        const customer = {
            first_name: document.getElementById('buyer-first-name').value.trim(),
            last_name: document.getElementById('buyer-last-name').value.trim(),
            email: document.getElementById('buyer-email').value.trim(),
            phone: document.getElementById('buyer-phone').value.trim()
        };

        // Auto-create account if checkbox is checked (guest only)
        const createAccountCheckbox = document.getElementById('createAccountCheckbox');
        if (createAccountCheckbox && createAccountCheckbox.checked) {
            // Generate a random 12-char password
            const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789!@#$';
            let password = '';
            for (let i = 0; i < 12; i++) password += chars.charAt(Math.floor(Math.random() * chars.length));
            customer.password = password;
        }

        const beneficiaries = this.getBeneficiaries();
        const paymentMethod = document.querySelector('input[name="payment"]:checked')?.value || 'card';
        const newsletter = document.getElementById('newsletterCheckbox').checked;
        const acceptTerms = document.getElementById('termsCheckbox').checked;

        // Payment step of the funnel (Meta Pixel + CAPI AddPaymentInfo): the form is
        // valid and the buyer is being sent to pay.
        try {
            const firstEventId = this.items[0]?.eventId || null;
            if (firstEventId && window.EPASTracking && typeof EPASTracking.trackAddPaymentInfo === 'function') {
                const identity = {};
                if (/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(customer.email)) {
                    identity.email = customer.email;
                    identity.customer_email = customer.email;
                }
                const fullName = (customer.first_name + ' ' + customer.last_name).trim();
                if (fullName) identity.customer_name = fullName.substring(0, 255);
                if (customer.phone) identity.customer_phone = customer.phone.substring(0, 50);
                EPASTracking.trackAddPaymentInfo(
                    firstEventId,
                    this.items.reduce((sum, item) => sum + ((item.ticketType?.price || 0) * AmbiletCart.paidQuantity(item)), 0),
                    'RON',
                    { num_items: this.items.reduce((s, i) => s + (i.quantity || 0), 0), ...identity }
                );
            }
        } catch (e) {
            // Tracking must never break checkout
        }

        try {
            // B6: include locale-ul daca a fost setat pe pagina leisure_venue
            // (cookie scoped `ambilet_locale_leisure` setat de leisure-venue.php).
            // Pentru flow-urile non-leisure, cookie-ul nu exista → locale ramane
            // implicit pe backend (NULL), comportament identic cu inainte.
            let leisureLocale = null;
            try {
                const m = document.cookie.match(/(?:^|; )ambilet_locale_leisure=([^;]+)/);
                if (m && ['ro', 'hu', 'en'].includes(m[1])) leisureLocale = m[1];
            } catch (e) { /* ignore */ }

            // Step 1: Create order via checkout
            const checkoutData = {
                customer,
                beneficiaries,
                items: this.items,
                payment_method: paymentMethod,
                newsletter,
                accept_terms: acceptTerms,
                ...(leisureLocale ? { locale: leisureLocale } : {}),
            };

            // Factură pe persoană juridică (firma verificată la ANAF)
            if (this.company && document.getElementById('companyInvoiceCheckbox')?.checked) {
                checkoutData.invoice_company = { cui: String(this.company.cui) };
            }

            // Card cadou (serverul verifică din nou codul, PIN-ul și soldul)
            if (this.giftCard) {
                checkoutData.gift_card = { code: this.giftCard.code, pin: this.giftCard.pin };
            }

            // Add promo code if applied
            const promo = AmbiletCart.getPromoCode();
            if (promo && promo.code) {
                checkoutData.promo_code = promo.code;
            }

            // "Bilet gratuit cu cod": send the flyer code per event so the
            // backend can validate and grant the free companion tickets. Only
            // present when the cart actually holds free-with-code lines
            // (getFreeCodes prunes events without them). Violations come back
            // as 422 with a Romanian `message`, shown by the catch below.
            try {
                const freeCodes = (typeof AmbiletCart.getFreeCodes === 'function') ? AmbiletCart.getFreeCodes() : {};
                if (freeCodes && Object.keys(freeCodes).length > 0) {
                    checkoutData.free_codes = freeCodes;
                }
            } catch (e) { /* never block checkout on this */ }

            // Add ticket insurance if selected
            if (this.insuranceSelected && this.totals.insurance > 0) {
                checkoutData.ticket_insurance = true;
                checkoutData.ticket_insurance_amount = this.totals.insurance;
            }

            // Add cultural card surcharge if applicable
            if (paymentMethod === 'card_cultural' && this.totals.culturalCardSurcharge > 0) {
                checkoutData.cultural_card_surcharge = this.totals.culturalCardSurcharge;
            }

            // Add preview token if any cart item has one (test order mode)
            const previewToken = this.items.find(i => i.event?.preview_token)?.event?.preview_token;
            if (previewToken) {
                checkoutData.preview_token = previewToken;
            }

            // Newsletter attribution — populated from the `nl=` URL
            // param dropped by the platform's click redirect (stored
            // in localStorage with 30-day TTL by
            // newsletter-attribution.js). Spread when present so the
            // backend can credit the campaign on paid status.
            if (window.AmbiletNewsletterAttribution) {
                Object.assign(checkoutData, window.AmbiletNewsletterAttribution.getPayload());
            }

            // Second click after a total change: pay the order already created, at the total shown.
            const reused = this._awaitingTotalConfirm || null;
            this._awaitingTotalConfirm = null;
            const response = reused || await AmbiletAPI.post('/checkout', checkoutData);

            if (!response.success) {
                throw new Error(response.message || 'Eroare la procesarea comenzii');
            }

            // Get order from response
            const order = response.data.orders?.[0];
            if (!order) {
                throw new Error('Nu s-a putut crea comanda');
            }

            // The server's total is what the processor charges. If it is higher than the total
            // the page showed, stop before the payment page and show the real total first.
            const shownTotal = Number(this.totals.total) || 0;
            if (!reused && response.data.payment_required && Number(order.total) - shownTotal > 0.01) {
                this._awaitingTotalConfirm = response;
                const fmt = (v) => AmbiletUtils.formatCurrency(v);
                if (typeof AmbiletNotifications !== 'undefined') {
                    AmbiletNotifications.warning(`Totalul comenzii este ${fmt(order.total)}, nu ${fmt(shownTotal)} cât apărea pe pagină. Apasă din nou ca să plătești ${fmt(order.total)}.`);
                }
                payBtn.disabled = false;
                payBtnText.textContent = `Plătește ${fmt(order.total)}`;
                return;
            }

            // Step 2: Check if payment is required
            if (response.data.payment_required && order.total > 0) {
                // Initiate payment
                payBtnText.innerHTML = `
                    <svg class="inline w-5 h-5 mr-2 animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    Se redirecționează către plată...
                `;

                // Preserva locale-ul (leisureLocale) in URL-ul de return spre /multumim
                // ca pagina de multumire sa fie in aceeasi limba ca restul checkout-ului.
                const langSuffix = leisureLocale ? '&lang=' + encodeURIComponent(leisureLocale) : '';
                const keySuffix = order.download_key ? '&k=' + encodeURIComponent(order.download_key) : '';
                const payResponse = await AmbiletAPI.post(`/orders/${order.id}/pay`, {
                    return_url: window.location.origin + '/multumim?order=' + order.order_number + keySuffix + langSuffix,
                    // /checkout is a 404; a cancelled payment lands on its order page, shown as not completed
                    cancel_url: window.location.origin + '/multumim?order=' + order.order_number + keySuffix + langSuffix + '&anulat=1'
                });

                if (payResponse.success && payResponse.data.payment_url) {
                    if (window.AmbiletPendingPayment) {
                        AmbiletPendingPayment.save(order, {
                            return_url: window.location.origin + '/multumim?order=' + order.order_number + keySuffix + langSuffix,
                            cancel_url: window.location.origin + '/multumim?order=' + order.order_number + keySuffix + langSuffix + '&anulat=1',
                        });
                    }
                    AmbiletCart.clear({ skipRelease: true });
                    localStorage.removeItem('cart_end_time');

                    // Check if payment requires POST form submission (e.g., Netopia)
                    if (payResponse.data.method === 'POST' && payResponse.data.form_data) {
                        // Create and submit a form
                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.action = payResponse.data.payment_url;

                        for (const [key, value] of Object.entries(payResponse.data.form_data)) {
                            const input = document.createElement('input');
                            input.type = 'hidden';
                            input.name = key;
                            input.value = value;
                            form.appendChild(input);
                        }

                        document.body.appendChild(form);
                        form.submit();
                    } else {
                        // Standard redirect for other processors
                        window.location.href = payResponse.data.payment_url;
                    }
                } else {
                    throw new Error(payResponse.message || 'Nu s-a putut iniția plata');
                }
            } else {
                // No payment required (free tickets or zero total)
                AmbiletCart.clear({ skipRelease: true });
                localStorage.removeItem('cart_end_time');
                const langSuffix = leisureLocale ? '&lang=' + encodeURIComponent(leisureLocale) : '';
                const keySuffix = order.download_key ? '&k=' + encodeURIComponent(order.download_key) : '';
                window.location.href = '/multumim?order=' + order.order_number + keySuffix + langSuffix;
            }
        } catch (error) {
            // The code entered no longer applies: take it out so the page shows the real total.
            if (error && error.errors && error.errors.code === 'promo_invalid' && typeof AmbiletCart.removePromoCode === 'function') {
                AmbiletCart.removePromoCode();
                this.items = AmbiletCart.getItems();
                this.renderSummary();
            }
            if (typeof AmbiletNotifications !== 'undefined') {
                AmbiletNotifications.error(error.message || 'Eroare la procesare. Încearcă din nou.');
            }
            payBtn.disabled = false;
            payBtnText.textContent = `Plătește ${AmbiletUtils.formatCurrency(this.totals.total)}`;
        }
    }
};

/**
 * In-app browsers (Facebook, Instagram, TikTok ...) often lose the payment
 * at the bank's 3DS step, so the checkout offers to continue in Safari /
 * Chrome. The cart lives in this browser's localStorage, so it travels in
 * the link (?cos=, base64url JSON) and restore() unpacks it on the
 * other side. Seated carts are left alone: their seat holds belong to this
 * browser's session and would not follow.
 */
const InAppHandoff = {
    PARAM: 'cos',
    MAX_URL_LENGTH: 7000,
    DISMISS_KEY: 'ambilet_inapp_dismissed',

    detectApp() {
        const ua = navigator.userAgent || '';
        if (/Instagram/i.test(ua)) return 'Instagram';
        if (/FBAN|FBAV|FB_IAB|FBIOS|FB4A/.test(ua)) return 'Facebook';
        if (/musical_ly|Bytedance|TikTok|trill_/i.test(ua)) return 'TikTok';
        if (/LinkedInApp/i.test(ua)) return 'LinkedIn';
        if (/Snapchat/i.test(ua)) return 'Snapchat';
        if (/Pinterest/i.test(ua)) return 'Pinterest';
        return null;
    },

    isIOS() {
        return /iPhone|iPad|iPod/.test(navigator.userAgent || '')
            || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    },

    toBase64Url(bytes) {
        let binary = '';
        bytes.forEach(b => { binary += String.fromCharCode(b); });
        return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    },

    fromBase64Url(str) {
        const binary = atob(str.replace(/-/g, '+').replace(/_/g, '/'));
        return Uint8Array.from(binary, c => c.charCodeAt(0));
    },

    // 'j' prefix = base64url JSON; leaves room for another format later.
    encode(data) {
        return 'j' + this.toBase64Url(new TextEncoder().encode(JSON.stringify(data)));
    },

    decode(payload) {
        if (payload[0] !== 'j') throw new Error('Unknown cart payload format');
        return JSON.parse(new TextDecoder().decode(this.fromBase64Url(payload.slice(1))));
    },

    async restore() {
        let params;
        try { params = new URLSearchParams(window.location.search); } catch (e) { return; }
        const payload = params.get(this.PARAM);
        if (!payload) return;

        try {
            const data = await this.decode(payload);
            if (data && Array.isArray(data.items) && data.items.length > 0) {
                const setOrRemove = (key, value) => {
                    if (value) localStorage.setItem(key, value); else localStorage.removeItem(key);
                };
                setOrRemove(AmbiletCart.PROMO_KEY, data.promo);
                setOrRemove(AmbiletCart.FREE_CODES_KEY, data.freeCodes);

                const endTime = parseInt(data.endTime, 10);
                if (endTime > Date.now()) {
                    localStorage.setItem('cart_end_time', String(endTime));
                    localStorage.setItem(AmbiletCart.RESERVATION_KEY, new Date(endTime).toISOString());
                } else {
                    AmbiletCart.startReservationTimer();
                }

                AmbiletCart.saveCart({ items: data.items });
            }
        } catch (e) {
            // Unreadable link: keep whatever cart this browser already has.
        }

        // Drop the payload from the address bar so a refresh / share doesn't replay it.
        params.delete(this.PARAM);
        const qs = params.toString();
        window.history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : '') + window.location.hash);
    },

    async buildLink(lang) {
        const cart = AmbiletCart.getCart();
        if (!cart.items || cart.items.length === 0) return null;

        const params = new URLSearchParams();
        if (lang && lang !== 'ro') params.set('lang', lang);
        params.set(this.PARAM, await this.encode({
            items: cart.items,
            promo: localStorage.getItem(AmbiletCart.PROMO_KEY),
            freeCodes: localStorage.getItem(AmbiletCart.FREE_CODES_KEY),
            endTime: localStorage.getItem('cart_end_time'),
        }));

        const url = window.location.origin + '/finalizare?' + params.toString();
        return url.length <= this.MAX_URL_LENGTH ? url : null;
    },

    async showBanner(items) {
        const app = this.detectApp();
        const banner = document.getElementById('inapp-banner');
        if (!app || !banner) return;
        try { if (sessionStorage.getItem(this.DISMISS_KEY)) return; } catch (e) { /* storage blocked */ }
        if (items.some(item => (item.seat_uids && item.seat_uids.length > 0) || item.event_seating_id)) return;

        const ios = this.isIOS();
        const openBtn = document.getElementById('inapp-open');
        const copyBtn = document.getElementById('inapp-copy');
        const linkInput = document.getElementById('inapp-link');
        const body = document.getElementById('inapp-body');
        const hint = document.getElementById('inapp-hint');
        let currentUrl = null;
        let dismissed = false;

        const refreshLink = async () => {
            if (dismissed) return;
            try { currentUrl = await this.buildLink(banner.dataset.lang); } catch (e) { currentUrl = null; }
            if (!currentUrl) {
                banner.classList.add('hidden');
                return;
            }
            openBtn.href = ios
                // iOS 17+ opens x-safari-https:// links in Safari from in-app browsers.
                ? 'x-safari-' + currentUrl
                : 'intent://' + currentUrl.replace(/^https?:\/\//, '')
                    + '#Intent;scheme=https;package=com.android.chrome;S.browser_fallback_url='
                    + encodeURIComponent(currentUrl) + ';end';
            linkInput.value = currentUrl;
            banner.classList.remove('hidden');
        };

        body.textContent = (body.dataset.template || '').replace('%s', app);
        openBtn.textContent = ios ? openBtn.dataset.labelIos : openBtn.dataset.labelAndroid;
        hint.textContent = ios ? hint.dataset.hintIos : hint.dataset.hintAndroid;

        copyBtn.addEventListener('click', () => {
            if (!currentUrl) return;
            const showManual = () => {
                linkInput.classList.remove('hidden');
                linkInput.focus();
                linkInput.select();
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(currentUrl)
                    .then(() => { copyBtn.textContent = copyBtn.dataset.copied; })
                    .catch(showManual);
            } else {
                showManual();
            }
        });

        document.getElementById('inapp-dismiss').addEventListener('click', () => {
            dismissed = true;
            banner.classList.add('hidden');
            try { sessionStorage.setItem(this.DISMISS_KEY, '1'); } catch (e) { /* storage blocked */ }
        });

        // Quantities can still change from the cart drawer; keep the link current.
        window.addEventListener('ambilet:cart:update', refreshLink);
        window.addEventListener('ambilet:cart:promo', refreshLink);
        await refreshLink();
    },
};

document.addEventListener('DOMContentLoaded', () => CheckoutPage.init());

// Back from the payment page: the browser may restore this page from its cache with the pay
// button still "redirecting" and the cart already emptied. Load it fresh instead.
window.addEventListener('pageshow', (e) => {
    if (e.persisted) window.location.reload();
});
