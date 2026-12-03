/**
 * Ambilet.ro - Event Single Page Controller
 * Handles event detail page with ticket selection, cart, and related events
 *
 * Dependencies: AmbiletAPI, AmbiletCart, AmbiletEventCard, AmbiletDataTransformer
 */

const EventPage = {
    // State
    slug: '',
    event: null,
    quantities: {},
    ticketTypes: [],
    isInterested: false,
    shareMenuOpen: false,
    seatingLayout: null,
    selectedSeats: {},  // ticketTypeId -> [seatId, ...]
    seatSelectionModal: null,
    sectionToTicketTypeMap: {},  // sectionId -> [ticketType, ...]
    rowToTicketTypeMap: {},      // rowId -> [ticketType, ...]

    // "Bilet gratuit cu cod" — a flyer code unlocks a hidden free ticket type
    // (e.g. "Copil însoțit"). Everything below stays inert unless the API
    // flags the event with has_free_code_tickets.
    freeCode: null,              // { code, valid, message } of the last apply attempt
    freeCodeTypes: [],           // normalized is_free_with_code types unlocked by the code
    freeTargets: {},             // seated free type id -> count chosen in "Câte bilete ... dorești?"
    _freeCodeDraft: '',
    _freeCodeBusy: false,
    _freeCodeAutoTried: false,

    // Default color palette when ticket type has no color set
    _colorPalette: ['#3B82F6', '#EF4444', '#10B981', '#F59E0B', '#8B5CF6', '#EC4899', '#06B6D4', '#F97316'],

    /**
     * Get display color for a ticket type (with fallback to palette)
     */
    getTicketTypeColor(tt) {
        if (tt.color) return tt.color;
        var idx = this.ticketTypes.indexOf(tt);
        if (idx < 0) {
            for (var i = 0; i < this.ticketTypes.length; i++) {
                if (this.ticketTypes[i].id === tt.id) { idx = i; break; }
            }
        }
        if (idx < 0) idx = 0;
        return this._colorPalette[idx % this._colorPalette.length];
    },

    /**
     * Calculate commission for a ticket type
     * @param {Object} ticketType - The ticket type object
     * @param {number} basePrice - The base price of the ticket
     * @returns {Object} { amount: number, rate: number|null, fixed: number|null, mode: string, type: string }
     */
    calculateTicketCommission(ticketType, basePrice) {
        // Free companion tickets ("bilet gratuit cu cod") never carry a fee.
        if (ticketType && ticketType.is_free_with_code) {
            return { amount: 0, rate: 0, fixed: 0, mode: 'included', type: 'percentage' };
        }

        // Organizer minimum per ticket, as checkout charges it (0 when it does not apply)
        const floor = Number(ticketType.commission_floor) || 0;
        const withFloor = function (result) {
            if (floor > 0 && result.amount < floor) {
                result.amount = floor;
                result.floor_applied = true;
                result.floor = floor;
            }
            return result;
        };

        // Check if ticket has custom commission settings
        if (ticketType.commission && ticketType.commission.type) {
            const comm = ticketType.commission;
            let amount = 0;

            switch (comm.type) {
                case 'percentage':
                    amount = basePrice * (comm.rate / 100);
                    break;
                case 'fixed':
                    amount = comm.fixed || 0;
                    break;
                case 'both':
                    amount = (basePrice * (comm.rate / 100)) + (comm.fixed || 0);
                    break;
            }

            return withFloor({
                amount: Math.round(amount * 100) / 100,
                rate: comm.rate || null,
                fixed: comm.fixed || null,
                mode: comm.mode || this.event.commission_mode || 'included',
                type: comm.type
            });
        }

        // Fall back to event-level commission (percentage only)
        const rate = this.event.commission_rate || 5;
        const mode = this.event.commission_mode || 'included';
        const amount = basePrice * (rate / 100);

        return withFloor({
            amount: Math.round(amount * 100) / 100,
            rate: rate,
            fixed: null,
            mode: mode,
            type: 'percentage'
        });
    },

    // DOM element IDs
    elements: {
        loadingState: 'loading-state',
        eventContent: 'event-content',
        breadcrumbTitle: 'breadcrumb-title',
        mainImage: 'mainImage',
        eventBadges: 'event-badges',
        eventTitle: 'event-title',
        eventDay: 'event-day',
        eventMonth: 'event-month',
        eventWeekday: 'event-weekday',
        eventDateFull: 'event-date-full',
        eventTime: 'event-time',
        eventDoors: 'event-doors',
        venueName: 'venue-name',
        venueAddress: 'venue-address',
        venueLink: 'venue-link',
        interestBtn: 'interest-btn',
        interestIcon: 'interest-icon',
        eventInterested: 'event-interested',
        eventViews: 'event-views',
        shareDropdown: 'share-dropdown',
        shareMenu: 'share-menu',
        eventDescription: 'event-description',
        artistSection: 'artist-section',
        artistContent: 'artist-content',
        venue: 'venue',
        venueContent: 'venue-content',
        ticketTypes: 'ticket-types',
        cartSummary: 'cartSummary',
        emptyCart: 'emptyCart',
        subtotal: 'subtotal',
        taxesContainer: 'taxesContainer',
        totalPrice: 'totalPrice',
        pointsEarned: 'pointsEarned',
        checkoutBtn: 'checkoutBtn',
        customRelatedSection: 'custom-related-section',
        customRelatedEvents: 'custom-related-events',
        relatedEventsSection: 'related-events-section',
        relatedCategoryText: 'related-category-text',
        seeAllLink: 'see-all-link',
        relatedEvents: 'related-events',
        cartBadge: 'cartBadge',
        cartDrawerCount: 'cartDrawerCount'
    },

    /**
     * Initialize the page
     */
    async init() {
        // Get slug from URL
        const urlParams = new URLSearchParams(window.location.search);
        this.slug = urlParams.get('slug') ||
                   window.location.pathname.split('/bilete/')[1]?.split('?')[0] || '';
        this.isPreview = urlParams.get('preview') === '1';
        this.previewToken = urlParams.get('preview_token') || null;

        if (!this.slug) {
            window.location.href = '/';
            return;
        }

        await this.loadEvent();
        this.updateHeaderCart();
        // Skip analytics / interest calls in preview mode. They're meaningless for
        // an admin preview and — since preview bypasses the proxy cache — every
        // extra call hits the shared-IP backend rate limit (60/min) and can 429
        // the whole page, including the critical event load.
        if (!this.isPreview) {
            this.trackView();
            this.loadInterestStatus();
        }
        this.setupClickOutside();
        this.setupBfcacheSync();
    },

    /**
     * When the user clicks back from /cos or /checkout, the browser may
     * restore the page from bfcache — JS memory is preserved but the cart
     * in localStorage may have changed (items deleted, hold expired). Re-
     * hydrate from the cart and re-render the relevant pieces so the UI
     * always reflects the current cart state.
     */
    setupBfcacheSync() {
        var self = this;
        window.addEventListener('pageshow', function(e) {
            if (!e.persisted) return; // Only when restored from bfcache
            if (!self.event || !self.event.id) return;
            self.restoreSelectionFromCart();
            self.renderTicketTypes();
            self.renderCartSeatBanner();
            self.updateCart();
            self.updateHeaderCart();
        });
    },

    /**
     * Track page view
     */
    async trackView() {
        try {
            var response = await AmbiletAPI.trackEventView(this.slug);
            console.log('[EventPage] Track view response:', response);
        } catch (e) {
            console.error('[EventPage] View tracking failed:', e);
        }
    },

    /**
     * Load interest status for current user
     */
    async loadInterestStatus() {
        // Skip if user is not logged in - we'll use the counts from the event data
        if (typeof AmbiletAuth !== 'undefined' && !AmbiletAuth.isLoggedIn()) {
            console.log('[EventPage] User not logged in, skipping interest check');
            return;
        }

        try {
            var response = await AmbiletAPI.checkEventInterest(this.slug);
            console.log('[EventPage] Interest check response:', response);
            if (response.success && response.data) {
                this.isInterested = response.data.is_interested;
                this.updateInterestButton();
                // Update views count only (interest button now shows text, not count)
                if (response.data.views_count !== undefined) {
                    document.getElementById(this.elements.eventViews).textContent =
                        this.formatCount(response.data.views_count) + ' vizualizări';
                }
            }
        } catch (e) {
            // Silently ignore auth errors - user just isn't logged in
            if (e.status === 401 || e.status === 500 || (e.message && e.message.includes('Auth'))) {
                console.log('[EventPage] Interest check skipped - user not authenticated');
                return;
            }
            console.error('[EventPage] Interest check failed:', e);
        }
    },

    /**
     * Toggle interest for event
     */
    async toggleInterest() {
        // Check if user is logged in
        if (typeof AmbiletAuth !== 'undefined' && !AmbiletAuth.isLoggedIn()) {
            this.showLoginPrompt();
            return;
        }

        try {
            var response = await AmbiletAPI.toggleEventInterest(this.slug);
            console.log('[EventPage] Toggle interest response:', response);
            if (response.success && response.data) {
                this.isInterested = response.data.is_interested;
                this.updateInterestButton();
                // updateInterestButton now handles the text change
            }
        } catch (e) {
            console.error('[EventPage] Toggle interest failed:', e);
            // Check if it's an auth error
            if (e.status === 401 || e.status === 500 || (e.message && e.message.includes('Auth'))) {
                this.showLoginPrompt();
            }
        }
    },

    /**
     * Show login prompt modal
     */
    showLoginPrompt() {
        // Check if modal already exists
        var existingModal = document.getElementById('login-prompt-modal');
        if (existingModal) {
            existingModal.classList.remove('hidden');
            return;
        }

        // Create modal
        var modal = document.createElement('div');
        modal.id = 'login-prompt-modal';
        modal.className = 'fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm';
        modal.innerHTML =
            '<div class="w-full max-w-md p-6 bg-white shadow-2xl rounded-2xl">' +
                '<div class="flex items-center justify-center w-16 h-16 mx-auto mb-4 rounded-full bg-primary/10">' +
                    '<svg class="w-8 h-8 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">' +
                        '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/>' +
                    '</svg>' +
                '</div>' +
                '<h3 class="mb-2 text-xl font-bold text-center text-secondary">Conecteaza-te pentru a salva</h3>' +
                '<p class="mb-6 text-center text-muted">Pentru a marca acest eveniment ca fiind de interes, trebuie sa fii conectat in contul tau.</p>' +
                '<div class="flex flex-col gap-3">' +
                    '<a href="/cont/autentificare" class="flex items-center justify-center w-full gap-2 px-6 py-3 font-semibold text-white transition-colors bg-primary rounded-xl hover:bg-primary-dark">' +
                        '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/></svg>' +
                        'Conecteaza-te' +
                    '</a>' +
                    '<a href="/cont/inregistrare" class="flex items-center justify-center w-full gap-2 px-6 py-3 font-semibold transition-colors border-2 text-secondary rounded-xl border-border hover:border-primary hover:text-primary">' +
                        '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>' +
                        'Creeaza cont nou' +
                    '</a>' +
                    '<button onclick="EventPage.closeLoginPrompt()" class="w-full px-6 py-3 font-medium transition-colors text-muted hover:text-secondary" aria-label="Close login prompt">' +
                        'Inchide' +
                    '</button>' +
                '</div>' +
            '</div>';

        // Close on backdrop click
        modal.addEventListener('click', function(e) {
            if (e.target === modal) {
                EventPage.closeLoginPrompt();
            }
        });

        document.body.appendChild(modal);
    },

    /**
     * Close login prompt modal
     */
    closeLoginPrompt() {
        var modal = document.getElementById('login-prompt-modal');
        if (modal) {
            modal.classList.add('hidden');
        }
    },

    /**
     * Update interest button visual state and text
     */
    updateInterestButton() {
        var btn = document.getElementById(this.elements.interestBtn);
        var icon = document.getElementById(this.elements.interestIcon);
        var textSpan = document.getElementById(this.elements.eventInterested);
        if (this.isInterested) {
            btn.classList.add('border-primary', 'text-primary', 'bg-primary/5');
            icon.setAttribute('fill', 'currentColor');
            textSpan.textContent = 'Trecut la favorite';
        } else {
            btn.classList.remove('border-primary', 'text-primary', 'bg-primary/5');
            icon.setAttribute('fill', 'none');
            textSpan.textContent = 'Mă interesează';
        }
    },

    /**
     * Format large numbers (1k, 1M, etc.)
     */
    formatCount(num) {
        if (num >= 1000000) {
            return (num / 1000000).toFixed(1).replace(/\.0$/, '') + 'M';
        }
        if (num >= 1000) {
            return (num / 1000).toFixed(1).replace(/\.0$/, '') + 'k';
        }
        return String(num);
    },

    /**
     * Toggle share dropdown menu
     */
    toggleShareMenu() {
        var menu = document.getElementById(this.elements.shareMenu);
        this.shareMenuOpen = !this.shareMenuOpen;
        menu.classList.toggle('hidden', !this.shareMenuOpen);
    },

    /**
     * Setup click outside handler for share menu
     */
    setupClickOutside() {
        var self = this;
        document.addEventListener('click', function(e) {
            var dropdown = document.getElementById(self.elements.shareDropdown);
            if (dropdown && !dropdown.contains(e.target) && self.shareMenuOpen) {
                self.shareMenuOpen = false;
                document.getElementById(self.elements.shareMenu).classList.add('hidden');
            }
        });
    },

    /**
     * Share on social platform
     */
    shareOn(platform) {
        var url = window.location.href;
        var title = this.event ? this.event.title : document.title;
        var shareUrl = '';

        switch (platform) {
            case 'facebook':
                shareUrl = 'https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(url);
                break;
            case 'whatsapp':
                shareUrl = 'https://wa.me/?text=' + encodeURIComponent(title + ' - ' + url);
                break;
            case 'email':
                shareUrl = 'mailto:?subject=' + encodeURIComponent(title) + '&body=' + encodeURIComponent('Uita-te la acest eveniment: ' + url);
                window.location.href = shareUrl;
                this.toggleShareMenu();
                return;
        }

        if (shareUrl) {
            window.open(shareUrl, '_blank', 'width=600,height=400');
        }
        this.toggleShareMenu();
    },

    /**
     * Copy event link to clipboard
     */
    async copyLink() {
        try {
            await navigator.clipboard.writeText(window.location.href);
            // Show brief success message
            var btn = document.querySelector('[onclick*="copyLink"]');
            var originalText = btn.innerHTML;
            btn.innerHTML = '<svg class="w-5 h-5 text-success" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg> Copiat!';
            setTimeout(function() {
                btn.innerHTML = originalText;
            }, 2000);
        } catch (e) {
            console.error('Copy failed:', e);
        }
        this.toggleShareMenu();
    },

    /**
     * Load event data from API
     */
    async loadEvent() {
        // Use server-injected data if available (eliminates browser→API roundtrip)
        if (window.__EVENT_PRELOAD__ && !this.isPreview) {
            try {
                const preloadData = window.__EVENT_PRELOAD__;
                window.__EVENT_PRELOAD__ = null;
                this.event = this.withSoldOut(this.transformApiData(preloadData));

                // Check password protection before rendering
                if (this.event.is_password_protected && !this.isEventUnlocked()) {
                    this.showPasswordGate();
                    return;
                }

                this.render();
                if (this.event.organizer && this.event.organizer.id) {
                    this.loadOrganizerTracking(this.event.organizer.id);
                }
                // If preload data lacks ticket_types, fetch full data in background
                if (!preloadData.ticket_types || !preloadData.ticket_types.length) {
                    this.refreshFromApi();
                }
                return;
            } catch (e) {
                console.warn('[EventPage] Preload data failed, falling back to API:', e);
            }
        }

        try {
            const params = this.isPreview ? { preview: true } : {};
            const response = await AmbiletAPI.getEvent(this.slug, params);
            if (response.success && response.data) {
                this.event = this.withSoldOut(this.transformApiData(response.data));

                // Check password protection before rendering
                if (this.event.is_password_protected && !this.isEventUnlocked()) {
                    this.showPasswordGate();
                    return;
                }

                this.render();
                if (this.event.organizer && this.event.organizer.id) {
                    this.loadOrganizerTracking(this.event.organizer.id);
                }
            } else {
                this.showError('Eveniment negăsit');
            }
        } catch (error) {
            console.error('Failed to load event:', error);
            if (error.status === 410 && error.data && error.data.ended) {
                this.showEndedPerformance(error.data);
            } else if (error.status === 404) {
                this.showError('Eveniment negăsit');
            } else {
                this.showError('Eroare la încărcarea evenimentului');
            }
        }
    },

    /**
     * Check if event is unlocked via sessionStorage
     */
    isEventUnlocked() {
        try {
            return sessionStorage.getItem('event_unlocked_' + this.event.id) === '1';
        } catch (e) {
            return false;
        }
    },

    /**
     * Show password gate instead of event content
     */
    showPasswordGate() {
        const el = document.getElementById(this.elements.loadingState);
        const eventContent = document.getElementById('event-content');
        const mobileBtn = document.getElementById('mobileTicketBtn');

        if (eventContent) eventContent.style.display = 'none';
        if (mobileBtn) mobileBtn.style.display = 'none';

        const title = this.event?.title || 'Eveniment protejat';

        el.className = 'flex flex-col items-center gap-8';
        el.innerHTML =
            '<div class="w-full max-w-md mx-auto py-16 px-4 text-center">' +
                '<div class="mb-8">' +
                    '<div class="w-20 h-20 mx-auto mb-6 flex items-center justify-center rounded-full bg-primary/10">' +
                        '<svg class="w-10 h-10 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>' +
                    '</div>' +
                    '<h1 class="mb-2 text-2xl font-bold text-secondary">' + title + '</h1>' +
                    '<p class="text-muted">Acest eveniment este protejat cu parolă. Introdu parola pentru a accesa pagina.</p>' +
                '</div>' +
                '<div id="password-gate-form">' +
                    '<div class="flex gap-2">' +
                        '<input type="password" id="event-password-input" placeholder="Introdu parola" ' +
                            'class="flex-1 px-4 py-3 text-base border border-border rounded-xl focus:outline-none focus:ring-2 focus:ring-primary/50 focus:border-primary" ' +
                            'autocomplete="off">' +
                        '<button onclick="EventPage.submitPassword()" id="password-submit-btn" ' +
                            'class="px-6 py-3 text-base font-semibold text-white bg-primary rounded-xl hover:bg-primary/90 transition-colors">' +
                            'Accesează' +
                        '</button>' +
                    '</div>' +
                    '<p id="password-error" class="mt-3 text-sm text-red-600 hidden">Parolă incorectă. Încearcă din nou.</p>' +
                '</div>' +
            '</div>';

        // Focus input and handle Enter key
        const input = document.getElementById('event-password-input');
        if (input) {
            input.focus();
            input.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    EventPage.submitPassword();
                }
            });
        }
    },

    /**
     * Submit password for verification
     */
    async submitPassword() {
        const input = document.getElementById('event-password-input');
        const errorEl = document.getElementById('password-error');
        const btn = document.getElementById('password-submit-btn');
        const password = input?.value?.trim();

        if (!password) {
            input?.focus();
            return;
        }

        // Disable button while checking
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Se verifică...';
        }
        if (errorEl) errorEl.classList.add('hidden');

        try {
            const response = await AmbiletAPI.verifyEventPassword(this.slug, password);
            if (response.success) {
                // Store unlock in sessionStorage
                try {
                    sessionStorage.setItem('event_unlocked_' + this.event.id, '1');
                } catch (e) {}

                // Re-render the page normally
                const el = document.getElementById(this.elements.loadingState);
                el.className = 'flex flex-col gap-8 lg:flex-row';
                el.style.display = 'none';

                const eventContent = document.getElementById('event-content');
                if (eventContent) eventContent.style.display = '';

                // The gate hid the mobile purchase bar inline; hand it back to
                // its CSS (lg:hidden) before render(), which re-hides it for
                // ended events.
                const mobileBtn = document.getElementById('mobileTicketBtn');
                if (mobileBtn) mobileBtn.style.display = '';

                this.render();
                if (this.event.organizer && this.event.organizer.id) {
                    this.loadOrganizerTracking(this.event.organizer.id);
                }
                if (!this.event.ticketTypes?.length) {
                    this.refreshFromApi();
                }
            }
        } catch (error) {
            if (errorEl) errorEl.classList.remove('hidden');
            if (input) {
                input.value = '';
                input.focus();
            }
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.textContent = 'Accesează';
            }
        }
    },

    /**
     * Refresh event data from API in background (for ticket types etc.)
     */
    async refreshFromApi() {
        try {
            const params = this.isPreview ? { preview: true } : {};
            const response = await AmbiletAPI.getEvent(this.slug, params);
            if (response.success && response.data) {
                this.event = this.withSoldOut(this.transformApiData(response.data));
                // A plain (code-less) payload never carries the free-with-code
                // types — keep the ones already unlocked on this page.
                if (this.freeCodeTypes && this.freeCodeTypes.length) {
                    this._mergeFreeCodeTypes();
                }
                // Re-render only ticket section with fresh data
                if (this.event.ticketTypes && this.event.ticketTypes.length) {
                    this.renderTicketTypes();
                }
            }
        } catch (e) {
            console.warn('[EventPage] Background API refresh failed:', e);
        }
    },

    /**
     * Transform API response to expected format
     */
    /**
     * Toate tipurile de bilete epuizate = evenimentul e sold-out, chiar dacă nu e
     * marcat așa în panou (eticheta, avertismentul și biletele arată „Sold Out”).
     * Nu și la evenimentele pe mai multe zile: acolo stocul ține de fiecare dată.
     */
    withSoldOut(e) {
        if (!e || e.is_sold_out || (e.performances && e.performances.length)) return e;
        var types = (e.ticket_types || []).filter(function (t) { return !t.is_free_with_code; });
        if (types.length && types.every(function (t) { return t.is_sold_out; })) e.is_sold_out = true;
        return e;
    },

    transformApiData(apiData) {
        var eventData = apiData.event || apiData;
        // Marketplace VAT on the on-top commission, shared with the cart and mini-cart
        if (typeof AmbiletCart !== 'undefined' && AmbiletCart.setVatRate) {
            AmbiletCart.setVatRate(apiData.commission_vat_rate ?? eventData.commission_vat_rate ?? 0);
        }
        var venueData = apiData.venue || null;
        var artistsData = apiData.artists || [];
        var ticketTypesData = apiData.ticket_types || [];
        // Performances are at top-level in API response, not inside event
        var performancesData = apiData.performances || eventData.performances || [];
        console.log('[EventPage] Performances data:', performancesData, 'apiData keys:', Object.keys(apiData), 'duration_mode:', eventData.duration_mode);

        // Parse starts_at to get date and time
        var startsAt = eventData.starts_at ? new Date(eventData.starts_at) : new Date();
        var doorsAt = eventData.doors_open_at ? new Date(eventData.doors_open_at) : null;

        function formatTime(date) {
            if (!date) return null;
            return String(date.getHours()).padStart(2, '0') + ':' + String(date.getMinutes()).padStart(2, '0');
        }

        // For range events, use explicit time fields; for single_day, parse from starts_at
        var durationMode = eventData.duration_mode || 'single_day';
        var resolvedStartTime = (durationMode === 'range')
            ? (eventData.range_start_time || eventData.start_time || formatTime(startsAt))
            : (eventData.start_time || formatTime(startsAt));
        var resolvedDoorsTime = eventData.doors_time || eventData.door_time || formatTime(doorsAt);
        // Skip showing 00:00 if it came from a date-only starts_at
        if (resolvedStartTime === '00:00') resolvedStartTime = null;

        // poster_url / image_url = vertical poster (mobile), cover_image_url / hero_image_url = horizontal hero (desktop)
        var posterImage = eventData.poster_url || eventData.image_url || null;
        var heroImage = eventData.hero_image_url || eventData.cover_image_url || eventData.image_url || null;

        return {
            id: eventData.id,
            title: eventData.name,
            slug: eventData.slug,
            description: eventData.description,
            content: eventData.description,
            short_description: eventData.short_description,
            facebook_url: eventData.facebook_url || null,
            event_website_url: eventData.event_website_url || null,
            image: heroImage || posterImage,
            posterImage: posterImage,
            heroImage: heroImage,
            images: [heroImage, posterImage].filter(Boolean).filter(function(v, i, a) { return a.indexOf(v) === i; }),
            category: eventData.category,
            category_slug: eventData.category_slug || (eventData.category ? eventData.category.toLowerCase().replace(/[^\w\s-]/g, '').replace(/\s+/g, '-') : null),
            tags: eventData.tags,
            // Schedule mode and dates
            duration_mode: eventData.duration_mode || 'single_day',
            start_date: eventData.starts_at,
            date: eventData.starts_at,
            end_date: eventData.ends_at,
            range_start_date: eventData.range_start_date,
            range_end_date: eventData.range_end_date,
            range_start_time: eventData.range_start_time,
            range_end_time: eventData.range_end_time,
            multi_slots: eventData.multi_slots,
            performances: performancesData,
            selectedPerformanceId: eventData.selected_performance_id || null,
            start_time: resolvedStartTime,
            end_time: eventData.end_time || (eventData.ends_at ? eventData.ends_at.substring(11, 16) : null),
            doors_time: resolvedDoorsTime,
            is_popular: eventData.is_featured,
            is_featured: eventData.is_featured,
            interested_count: eventData.interested_count || 0,
            views_count: eventData.views_count || 0,
            // Status flags
            is_password_protected: eventData.is_password_protected || false,
            is_sold_out: eventData.is_sold_out || false,
            is_cancelled: eventData.is_cancelled || false,
            cancel_reason: eventData.cancel_reason || null,
            // "Doar la intrare" — when the organizer flips this in admin,
            // every online ticket type is forced as unavailable and a banner
            // explains that tickets are available only at the venue door.
            // The POS-only ticket type is already filtered out by the API
            // (is_entry_ticket=true rows never reach this payload).
            door_sales_only: eventData.door_sales_only || false,
            is_postponed: eventData.is_postponed || false,
            postponed_reason: eventData.postponed_reason || null,
            postponed_date: eventData.postponed_date || null,
            postponed_start_time: eventData.postponed_start_time || null,
            postponed_door_time: eventData.postponed_door_time || null,
            postponed_end_time: eventData.postponed_end_time || null,
            venue: venueData ? {
                name: venueData.name,
                slug: venueData.slug,
                description: venueData.description,
                address: venueData.address,
                city: venueData.city,
                state: venueData.state,
                country: venueData.country,
                latitude: venueData.latitude,
                longitude: venueData.longitude,
                google_maps_url: venueData.google_maps_url,
                image: venueData.image,
                capacity: venueData.capacity
            } : null,
            location: venueData ? (venueData.city ? venueData.name + ', ' + venueData.city : venueData.name) : 'Locatie TBA',
            artist: artistsData.length ? {
                name: artistsData[0].name,
                image: artistsData[0].image_url,
                image_url: artistsData[0].image_url,
                slug: artistsData[0].slug,
                bio: artistsData[0].bio,
                social_links: artistsData[0].social_links,
                verified: artistsData[0].verified
            } : null,
            artists: artistsData,
            ticket_types: ticketTypesData.map(function(tt) {
                var available = tt.available_quantity !== undefined ? tt.available_quantity : (tt.available !== undefined ? tt.available : 999);
                return {
                    id: tt.id,
                    name: tt.name,
                    description: tt.description,
                    price: tt.price,
                    original_price: tt.original_price || null,
                    discount_percent: tt.discount_percent || null,
                    currency: tt.currency || 'RON',
                    color: tt.color || null,
                    available: available,
                    min_per_order: tt.min_per_order || 1,
                    max_per_order: tt.max_per_order || 10,
                    multiplier: tt.multiplier || 1,
                    status: tt.status,
                    is_sold_out: (tt.is_sold_out === true) || available <= 0,
                    has_seating: tt.has_seating || false,
                    seating_sections: tt.seating_sections || [],
                    seating_rows: tt.seating_rows || [],
                    commission: tt.commission || null,
                    commission_floor: Number(tt.commission_floor) || 0,
                    is_refundable: tt.is_refundable || false,
                    ticket_group: tt.ticket_group || null,
                    perks: tt.perks || [],
                    // "Bilet gratuit cu cod": only set on the free type a flyer
                    // code unlocks (false / [] for every regular ticket type).
                    is_free_with_code: tt.is_free_with_code === true,
                    free_trigger_ticket_type_ids: Array.isArray(tt.free_trigger_ticket_type_ids) ? tt.free_trigger_ticket_type_ids : [],
                    // "Cumperi X primești Y gratis" ({buy, get, label} or null)
                    offer: (tt.offer && tt.offer.buy > 0 && tt.offer.get > 0) ? tt.offer : null
                };
            }),
            seating_layout: apiData.seating_layout || null,
            max_tickets_per_order: eventData.max_tickets_per_order || 10,
            target_price: eventData.target_price || null,
            commission_rate: apiData.commission_rate || 5,
            commission_mode: apiData.commission_mode || 'included',
            taxes: apiData.taxes || [],
            // Organizer
            organizer: apiData.organizer || null,
            // Custom related events
            has_custom_related: eventData.has_custom_related || false,
            custom_related_event_ids: eventData.custom_related_event_ids || [],
            custom_related_events: apiData.custom_related_events || [],
            // Tour/Grouping events
            tour_name: apiData.tour_name || null,
            tour_type: apiData.tour_type || 'serie_evenimente',
            tour_events: apiData.tour_events || [],
            // Ticket terms (HTML from WYSIWYG editor)
            ticket_terms: (apiData.event && apiData.event.ticket_terms) ? apiData.event.ticket_terms : null,
            // Ticket display options
            enable_ticket_groups: apiData.enable_ticket_groups || false,
            enable_ticket_perks: apiData.enable_ticket_perks || false,
            // FOMO payload — null on events where the admin toggle is off.
            // Server-side service returns null + the PHP stripper drops the
            // key, so `apiData.fomo` is undefined for any non-opted-in event.
            fomo: apiData.fomo || null,
            // "Bilet gratuit cu cod": sibling keys of ticket_types in the
            // payload. free_code is null unless the call carried ?free_code=.
            has_free_code_tickets: (apiData.has_free_code_tickets === true) || (eventData.has_free_code_tickets === true),
            free_code: apiData.free_code || eventData.free_code || null
        };
    },

    /**
     * Show error state
     */
    showError(message) {
        const el = document.getElementById(this.elements.loadingState);
        el.className = 'flex flex-col gap-8';
        el.innerHTML =
            '<div class="w-full py-16 text-center">' +
                '<svg class="w-16 h-16 mx-auto mb-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>' +
                '<h1 class="mb-4 text-2xl font-bold text-secondary">' + message + '</h1>' +
                '<a href="/" class="inline-flex items-center gap-2 px-6 py-3 font-semibold text-white transition-colors bg-primary rounded-xl hover:bg-primary-dark">' +
                    '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>' +
                    'Înapoi acasă' +
                '</a>' +
            '</div>' +
            '<div id="error-recommended" class="mt-12 text-left"></div>';

        // Load recommended events
        this.loadErrorRecommendations();
    },

    showEndedPerformance(data) {
        var self = this;
        var months = ['Ianuarie', 'Februarie', 'Martie', 'Aprilie', 'Mai', 'Iunie', 'Iulie', 'August', 'Septembrie', 'Octombrie', 'Noiembrie', 'Decembrie'];
        var days = ['Duminică', 'Luni', 'Marți', 'Miercuri', 'Joi', 'Vineri', 'Sâmbătă'];

        var perfsHtml = '';
        var upcoming = data.upcoming_performances || [];
        if (upcoming.length > 0) {
            perfsHtml = '<div class="mt-6 text-left">' +
                '<h3 class="mb-3 text-lg font-bold text-secondary">Mai poți găsi bilete la:</h3>' +
                '<div class="space-y-2">' +
                upcoming.map(function(p) {
                    var d = new Date(p.date + 'T' + (p.start_time || '00:00'));
                    var dayName = days[d.getDay()];
                    var dayNum = d.getDate();
                    var monthName = months[d.getMonth()];
                    var year = d.getFullYear();
                    var timeRange = p.start_time + (p.end_time ? ' – ' + p.end_time : '');

                    return '<a href="/bilete/' + self.escapeHtml(data.parent_slug) + '" class="flex items-center gap-4 p-4 bg-white border rounded-xl border-border hover:border-primary hover:shadow-md transition-all">' +
                        '<div class="flex flex-col items-center justify-center w-14 h-14 rounded-xl bg-primary/10 shrink-0">' +
                            '<span class="text-lg font-bold leading-none text-primary">' + dayNum + '</span>' +
                            '<span class="text-[10px] font-semibold text-primary/70 uppercase">' + monthName.substring(0, 3) + '</span>' +
                        '</div>' +
                        '<div class="flex-1">' +
                            '<div class="font-semibold text-secondary">' + dayName + ', ' + dayNum + ' ' + monthName + ' ' + year + '</div>' +
                            '<div class="text-sm text-muted">' + timeRange + '</div>' +
                        '</div>' +
                        '<svg class="w-5 h-5 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>' +
                    '</a>';
                }).join('') +
                '</div>' +
            '</div>';
        }

        var el = document.getElementById(this.elements.loadingState);
        el.className = 'flex flex-col gap-8';
        el.innerHTML =
            '<div class="w-full py-12 text-center">' +
                '<svg class="w-16 h-16 mx-auto mb-4 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>' +
                '<h1 class="mb-2 text-2xl font-bold text-secondary">Această reprezentație s-a încheiat</h1>' +
                (data.parent_title ? '<p class="text-muted">' + self.escapeHtml(data.parent_title) + '</p>' : '') +
                perfsHtml +
                '<div class="mt-6">' +
                    '<a href="/" class="inline-flex items-center gap-2 px-6 py-3 font-semibold text-white transition-colors bg-primary rounded-xl hover:bg-primary-dark">' +
                        '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>' +
                        'Înapoi acasă' +
                    '</a>' +
                '</div>' +
            '</div>' +
            '<div id="error-recommended" class="mt-8 text-left"></div>';

        this.loadErrorRecommendations();
    },

    async loadErrorRecommendations() {
        // Don't spend backend rate-limit budget on "recommended events" while
        // previewing — it's the featured list, irrelevant to an admin preview.
        if (this.isPreview) return;
        try {
            const response = await AmbiletAPI.getFeaturedEvents(8);
            const events = response?.data?.events || response?.data || [];
            if (!Array.isArray(events) || events.length === 0) return;

            const container = document.getElementById('error-recommended');
            if (!container) return;

            container.innerHTML =
                '<h2 class="mb-6 text-xl font-bold text-secondary flex items-center gap-2.5">' +
                    '<svg class="w-6 h-6 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2" stroke-width="2"/></svg>' +
                    'Evenimente recomandate' +
                '</h2>' +
                '<div class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-4">' +
                    AmbiletEventCard.renderMany(events.slice(0, 8), {
                        urlPrefix: '/bilete/',
                        showPromotedBadge: true
                    }) +
                '</div>';
        } catch (err) {
            console.error('Failed to load recommended events:', err);
        }
    },

    /**
     * Countdown deasupra biletelor: zile (calendaristic, ora României),
     * sub 24 h ore + minute. Ascuns la anulat / amânat / încheiat.
     */
    countdownState() {
        const e = this.event;
        if (!e || e.is_cancelled || e.is_postponed || this.eventEnded) return null;
        const now = new Date();
        const mk = (d, t) => {
            if (!d) return null;
            d = String(d);
            const x = new Date(d.length > 10 ? d.replace(' ', 'T') : d + 'T' + (t || '00:00'));
            return isNaN(x.getTime()) ? null : x;
        };
        let start = null, hasTime = true, canBeLive = false;
        const pickNext = (list) => list.filter(Boolean).sort((a, b) => a - b).find(d => d > now) || null;

        if (e.performances && e.performances.length) {
            const sel = e.performances.find(p => p.id === e.selectedPerformanceId);
            const selStart = sel ? mk(sel.date, sel.start_time) : null;
            start = (selStart && selStart > now) ? selStart : pickNext(e.performances.map(p => mk(p.date, p.start_time)));
            hasTime = !!(sel ? sel.start_time : true);
        } else if (e.duration_mode === 'multi_day' && e.multi_slots && e.multi_slots.length) {
            start = pickNext(e.multi_slots.map(s => mk(s.date, s.start_time)));
        } else if (e.duration_mode === 'range') {
            start = mk(e.range_start_date, e.range_start_time);
            hasTime = !!e.range_start_time;
        } else {
            start = mk(e.start_date || e.date);
            hasTime = !!e.start_time;
            canBeLive = !!e.end_time; // fără oră de final, după start e deja „încheiat”
        }
        if (!start) return null;
        if (start <= now) return canBeLive ? { mode: 'live' } : null;

        const ymd = (d) => new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Bucharest', year: 'numeric', month: '2-digit', day: '2-digit' }).format(d);
        const days = Math.round((Date.parse(ymd(start)) - Date.parse(ymd(now))) / 86400000);
        const ms = start - now;
        const time = hasTime ? start.toLocaleTimeString('ro-RO', { hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Bucharest' }) : '';
        const dateTxt = start.toLocaleDateString('ro-RO', { day: 'numeric', month: 'long', timeZone: 'Europe/Bucharest' });
        if (hasTime && ms < 86400000) {
            const mins = Math.max(1, Math.ceil(ms / 60000));
            return { mode: 'hours', h: Math.floor(mins / 60), m: mins % 60, days, time };
        }
        return { mode: 'days', n: days, time, dateTxt };
    },

    renderCountdown() {
        const st = this.countdownState();
        const boxes = document.querySelectorAll('[data-event-countdown]');
        const bar = document.getElementById('mobileCountdown');
        if (!st) {
            boxes.forEach(b => { b.hidden = true; b.innerHTML = ''; });
            if (bar) bar.hidden = true;
            return;
        }
        const pad = (n) => (n < 10 ? '0' : '') + n;
        let lbl, digits, short;
        if (st.mode === 'live') {
            lbl = '<b>A început</b>Evenimentul e în desfășurare';
            digits = '<div class="ev-cd__d ev-cd__d--hot"><b class="ev-cd__live"><i></i>Live</b><span>acum</span></div>';
            short = 'A început';
        } else if (st.mode === 'hours') {
            lbl = '<b>' + (st.days === 0 ? 'Începe azi' : 'Începe mâine') + '</b>' + (st.time ? 'la ora ' + st.time : '');
            digits = '<div class="ev-cd__d ev-cd__d--hot"><b>' + pad(st.h) + '</b><span>ore</span></div>'
                + '<div class="ev-cd__d ev-cd__d--hot"><b>' + pad(st.m) + '</b><span>min</span></div>';
            short = 'Începe în ' + [st.h ? st.h + ' h' : '', st.m || !st.h ? st.m + ' min' : ''].filter(Boolean).join(' ');
        } else if (st.n <= 0) {
            lbl = '<b>Astăzi</b>' + (st.time ? 'la ora ' + st.time : st.dateTxt);
            digits = '<div class="ev-cd__d ev-cd__d--hot"><b>Azi</b><span>&nbsp;</span></div>';
            short = 'Astăzi';
        } else {
            lbl = st.n === 1 ? '<b>Mâine</b>' + (st.time ? 'la ora ' + st.time : st.dateTxt)
                : '<b>Până la eveniment</b>' + st.dateTxt + (st.time ? ', ' + st.time : '');
            digits = '<div class="ev-cd__d"><b>' + st.n + '</b><span>' + (st.n === 1 ? 'zi' : 'zile') + '</span></div>';
            short = st.n === 1 ? 'Mâine' : 'Mai sunt ' + st.n + ' zile';
        }
        const html = '<div class="ev-cd__lbl">' + lbl + '</div><div class="ev-cd__digits">' + digits + '</div>';
        boxes.forEach(b => { b.innerHTML = html; b.hidden = false; });
        if (bar) { bar.querySelector('span').textContent = short; bar.hidden = false; }

        if (!this._cdTimer) {
            this._cdTimer = setInterval(() => {
                this.eventEnded = this.isEventEnded();
                this.renderCountdown();
            }, 30000);
        }
    },

    /**
     * Check if event has ended based on its dates
     * - Single day: ended when starts_at has passed
     * - Range: ended when range_end_date + range_end_time has passed
     * - Multi-day: ended when last slot date + end_time has passed
     * - If ends_at is set, use that as the end time
     */
    isEventEnded() {
        const e = this.event;
        if (!e) return false;

        const now = new Date();
        const durationMode = e.duration_mode || 'single_day';

        // Postponed events are never "ended" while a new future date is set.
        // The original date is already past in many real cases (operator
        // postpones AFTER the original date had to be missed), but the event
        // still exists at the new date — showing the "ended" banner would be
        // wrong. The postponed banner already conveys the right state.
        if (e.is_postponed && e.postponed_date) {
            const postDateStr = e.postponed_date.length > 10
                ? e.postponed_date
                : e.postponed_date + 'T' + (e.postponed_end_time || e.postponed_start_time || '23:59');
            const postDate = new Date(postDateStr);
            if (!isNaN(postDate.getTime()) && postDate >= now) return false;
        }

        // If ends_at is explicitly set, use it
        if (e.end_date) {
            const endDate = new Date(e.end_date);
            if (!isNaN(endDate.getTime()) && now > endDate) return true;
        }

        if (durationMode === 'range' && e.range_end_date) {
            let endStr = e.range_end_date;
            if (e.range_end_time) endStr += 'T' + e.range_end_time;
            const endDate = new Date(endStr);
            if (!isNaN(endDate.getTime()) && now > endDate) return true;
            return false;
        }

        if (durationMode === 'multi_day' && e.multi_slots && e.multi_slots.length > 0) {
            const lastSlot = e.multi_slots[e.multi_slots.length - 1];
            let endStr = lastSlot.date;
            if (lastSlot.end_time) endStr += 'T' + lastSlot.end_time;
            else if (lastSlot.start_time) endStr += 'T' + lastSlot.start_time;
            const endDate = new Date(endStr);
            if (!isNaN(endDate.getTime()) && now > endDate) return true;
            return false;
        }

        // Single day: use end_time if available, otherwise start_date
        if (e.end_time && (e.start_date || e.date)) {
            const dateStr = (e.start_date || e.date).substring(0, 10);
            const endDateTime = new Date(dateStr + 'T' + e.end_time);
            if (!isNaN(endDateTime.getTime())) return now > endDateTime;
        }
        const startDate = new Date(e.start_date || e.date);
        if (!isNaN(startDate.getTime()) && now > startDate) return true;

        return false;
    },

    /**
     * Apply ended event layout:
     * - Hide ticket sidebar
     * - Center content column
     * - Show "event ended" banner before #event-content with related events
     * - Hide mobile ticket button
     */
    applyEndedLayout() {
        // Hide ticket sidebar
        const sidebar = document.querySelector('#event-content .sticky-cart-wrapper');
        if (sidebar) sidebar.style.display = 'none';

        // Make content full width and centered
        const contentCol = document.querySelector('#event-content .lg\\:w-2\\/3');
        if (contentCol) {
            contentCol.classList.remove('lg:w-2/3');
            contentCol.classList.add('lg:w-2/3', 'mx-auto');
            contentCol.style.maxWidth = '800px';
        }

        // Remove flex-row layout since sidebar is gone
        const eventContent = document.getElementById('event-content');
        if (eventContent) {
            eventContent.classList.remove('lg:flex-row');
            eventContent.classList.add('flex-col', 'items-center');
        }

        // Hide mobile ticket button
        const mobileBtn = document.getElementById('mobileTicketBtn');
        if (mobileBtn) mobileBtn.style.display = 'none';

        // Hide social stats (interested, views, share)
        const socialStats = document.getElementById('social-stats');
        const venueShortDisplay = document.getElementById('venue-short-display');
        if (socialStats) socialStats.style.display = 'none';
        if (venueShortDisplay) venueShortDisplay.classList.remove('mb-6');

        // Insert ended banner before #event-content
        this.renderEndedBanner();
    },

    /**
     * Render the "event ended" banner with related event recommendations
     */
    renderEndedBanner() {
        const eventContent = document.getElementById('event-content');
        if (!eventContent) return;

        const banner = document.createElement('div');
        banner.id = 'event-ended-banner';
        banner.className = 'w-full mb-8';
        banner.innerHTML =
            '<div class="bg-primary text-white rounded-2xl p-6 mobile:rounded-none">' +
                '<div class="flex items-center justify-center gap-3">' +
                    '<h2 class="text-xl font-bold">Evenimentul s-a încheiat</h2>' +
                '</div>' +
                '<p class="mb-6 text-center">dar încă mai găsești bilete la:</p>' +
                '<div id="ended-related-events" class="grid gap-4 grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"></div>' +
                '<div id="ended-related-loading" class="py-8 text-sm text-center">Se caută sugestii de evenimente...</div>' +
            '</div>';

        eventContent.parentNode.insertBefore(banner, eventContent);

        // Load related events for the banner
        this.loadEndedRelatedEvents();
    },

    /**
     * Load related events to show in the ended banner.
     *
     * Strategy (per user request):
     *   1. Prefer upcoming events from the SAME organizer — keeps a fan
     *      who showed up for the ended event in that organizer's funnel.
     *   2. If the organizer doesn't have 4 upcoming, fill up to 4 with
     *      events from the same category, then with any upcoming event.
     *   3. Always dedupe (skip current event + skip ids already shown)
     *      and skip cancelled rows. Renders a fallback message when the
     *      combined pool still yields nothing.
     */
    async loadEndedRelatedEvents() {
        const container = document.getElementById('ended-related-events');
        const loading = document.getElementById('ended-related-loading');
        if (loading) loading.style.display = 'none';
        if (!container) return;

        const currentId = this.event.id;
        const currentSlug = this.event.slug;
        const TARGET = 4;
        const collected = [];
        const seenIds = new Set([currentId]);
        const seenSlugs = new Set([currentSlug]);

        const isUsable = function (e) {
            if (!e) return false;
            if (e.is_cancelled) return false;
            if (seenIds.has(e.id) || seenSlugs.has(e.slug)) return false;
            return true;
        };
        const ingest = function (rows) {
            if (!Array.isArray(rows)) return;
            for (var i = 0; i < rows.length && collected.length < TARGET; i++) {
                var e = rows[i];
                if (!isUsable(e)) continue;
                collected.push(e);
                seenIds.add(e.id);
                seenSlugs.add(e.slug);
            }
        };

        try {
            // 1. Same organizer.
            var organizerId = this.event.organizer && this.event.organizer.id;
            if (organizerId) {
                try {
                    var orgRes = await AmbiletAPI.get('/events?' + new URLSearchParams({
                        organizer_id: organizerId,
                        limit: 8
                    }).toString());
                    if (orgRes.success) ingest(orgRes.data || []);
                } catch (e) {
                    console.warn('[EventPage] Ended banner: organizer fetch failed', e);
                }
            }

            // 2. Same category fill — keeps tonal relevance even when the
            // organizer is small.
            if (collected.length < TARGET && this.event.category_slug) {
                try {
                    var catRes = await AmbiletAPI.get('/events?' + new URLSearchParams({
                        category: this.event.category_slug,
                        limit: 8
                    }).toString());
                    if (catRes.success) ingest(catRes.data || []);
                } catch (e) {
                    console.warn('[EventPage] Ended banner: category fetch failed', e);
                }
            }

            // 3. Generic fallback fill — any upcoming event.
            if (collected.length < TARGET) {
                try {
                    var anyRes = await AmbiletAPI.get('/events?' + new URLSearchParams({
                        limit: 8
                    }).toString());
                    if (anyRes.success) ingest(anyRes.data || []);
                } catch (e) {
                    console.warn('[EventPage] Ended banner: generic fetch failed', e);
                }
            }

            if (collected.length > 0) {
                container.innerHTML = AmbiletEventCard.renderMany(collected, {
                    showCategory: true,
                    showPrice: true,
                    showVenue: true,
                    urlPrefix: '/bilete/'
                });
            } else {
                container.innerHTML = '<p class="col-span-full text-white text-sm text-center">Nu sunt alte evenimente disponibile momentan.</p>';
            }
        } catch (e) {
            console.error('Failed to load ended related events:', e);
            container.innerHTML = '<p class="col-span-full text-white text-sm text-center">Nu sunt alte evenimente disponibile momentan.</p>';
        }
    },

    /**
     * Render event details
     */
    render() {
        const e = this.event;

        // Update page title
        document.title = e.title + ' — ' + (typeof AMBILET_CONFIG !== 'undefined' ? AMBILET_CONFIG.SITE_NAME : 'Ambilet');

        // Update breadcrumb
        document.getElementById(this.elements.breadcrumbTitle).textContent = e.title;

        // Show content, hide loading
        document.getElementById(this.elements.loadingState).classList.add('hidden');
        document.getElementById(this.elements.eventContent).classList.remove('hidden');

        // Check if event has ended
        this.eventEnded = this.isEventEnded();
        if (this.eventEnded) {
            this.applyEndedLayout();
        }

        // Main image - responsive: poster (vertical) on mobile, hero (horizontal) on desktop
        const isMobile = window.innerWidth < 768;
        const hasImage = !!(e.heroImage || e.posterImage || e.images?.[0]);
        const usePoster = isMobile && (e.posterImage || !hasImage);
        const mainImg = !hasImage
            ? (isMobile ? '/assets/images/default-event-poster.jpg' : '/assets/images/default-event.jpg')
            : (usePoster ? e.posterImage : (e.heroImage || e.posterImage)) || e.images?.[0];
        document.getElementById(this.elements.mainImage).src = mainImg;
        document.getElementById(this.elements.mainImage).alt = e.title;

        // On mobile with poster image: remove fixed aspect-ratio so vertical poster shows naturally
        const mainImageContainer = document.getElementById('mainImageContainer');
        if (mainImageContainer && usePoster) {
            mainImageContainer.style.aspectRatio = '';
        }

        // Badges
        this.renderBadges(e);

        // Status alerts (cancelled, postponed)
        this.renderStatusAlerts(e);

        // Preview banner
        if (this.isPreview) {
            const titleEl = document.getElementById(this.elements.eventTitle);
            if (titleEl) {
                const isTestMode = !!this.previewToken;
                const borderColor = isTestMode ? 'border-amber-500' : 'border-indigo-500';
                const bgColor = isTestMode ? 'bg-amber-50' : 'bg-indigo-50';
                const iconColor = isTestMode ? 'text-amber-600' : 'text-indigo-600';
                const titleColor = isTestMode ? 'text-amber-800' : 'text-indigo-800';
                const textColor = isTestMode ? 'text-amber-600' : 'text-indigo-600';
                const icon = isTestMode
                    ? `<svg class="w-6 h-6 ${iconColor} flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"/>
                       </svg>`
                    : `<svg class="w-6 h-6 ${iconColor} flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                       </svg>`;
                const title = isTestMode ? 'Mod test comandă activ' : 'Previzualizare';
                const description = isTestMode
                    ? 'Comenzile plasate vor fi gratuite și marcate ca test. Nu se procesează plăți.'
                    : 'Acest eveniment nu este încă public. Aceasta este o previzualizare.';

                titleEl.insertAdjacentHTML('beforebegin', `
                    <div id="event-preview-banner" class="p-4 mb-6 border-l-4 ${borderColor} ${bgColor} rounded-r-xl">
                        <div class="flex items-start gap-3">
                            ${icon}
                            <div>
                                <h3 class="font-bold ${titleColor}">${title}</h3>
                                <p class="mt-1 text-sm ${textColor}">${description}</p>
                            </div>
                        </div>
                    </div>
                `);
            }
        }

        // Title
        document.getElementById(this.elements.eventTitle).textContent = e.title;

        // Date
        this.renderDate(e);
        this.renderCountdown();

        // Time — for multi-day, use selected performance's times
        var displayStartTime = e.start_time;
        var displayDoorsTime = e.doors_time;
        if (e.duration_mode === 'multi_day' && e.performances && e.performances.length > 0) {
            var selPerf = e.performances.find(p => p.id === e.selectedPerformanceId) || e.performances[0];
            displayStartTime = selPerf.start_time || null;
            displayDoorsTime = selPerf.door_time || null;
        }
        // Postponed events override times with the new postponed_start_time /
        // postponed_door_time so the "Start: HH:MM" line stays consistent with
        // the new date shown in the date pills above.
        if (e.is_postponed && e.postponed_date) {
            if (e.postponed_start_time) displayStartTime = e.postponed_start_time;
            if (e.postponed_door_time) displayDoorsTime = e.postponed_door_time;
        }
        document.getElementById(this.elements.eventTime).innerHTML = displayStartTime
            ? '<span class="text-muted">Start:</span> ' + displayStartTime : '';
        document.getElementById(this.elements.eventDoors).innerHTML = displayDoorsTime
            ? '<span class="text-muted">Acces:</span> ' + displayDoorsTime : '';

        // Venue (with city)
        var venueName = e.venue?.name || e.location || 'Locație TBA';
        var venueCity = e.venue?.city || e.city || '';
        document.getElementById(this.elements.venueName).textContent = venueCity ? venueName + ', ' + venueCity : venueName;
        document.getElementById(this.elements.venueAddress).textContent = e.venue?.address || '';

        var venueLink = document.getElementById(this.elements.venueLink);
        if (venueLink) {
            if (e.venue?.slug) {
                venueLink.href = '/locatie/' + e.venue.slug;
                venueLink.style.display = '';
            } else {
                // Hide venue link if venue doesn't exist in marketplace (no slug)
                venueLink.style.display = 'none';
            }
        }

        // Stats (views only - interest button text is handled separately)
        document.getElementById(this.elements.eventViews).textContent = this.formatCount(e.views_count || 0) + ' vizualizări';

        // Performance selector (multi-day events) — insert BEFORE description
        this.renderPerformanceList();

        // Description
        var descEl = document.getElementById(this.elements.eventDescription);
        descEl.innerHTML = this.formatDescription(e.description || e.content);
        this.initDescriptionToggle(descEl);

        // YouTube embed (below the description, above external links).
        // Static markup in event.php is hidden by default; populate the
        // iframe src when video_url is a parsable YouTube link.
        this.renderEventVideo(e.video_url);

        // External links right after the description so the visitor sees
        // them in context with the event details. Quiet section — only
        // appears when at least one of facebook_url / event_website_url
        // is set on the event.
        this.renderEventExternalLinks(e);

        // Artist section
        if (e.artist || e.artists?.length) {
            var artists = e.artists && e.artists.length ? e.artists : (e.artist ? [e.artist] : []);
            this.renderArtists(artists);
        }

        // Venue section
        this.renderVenue(e.venue || { name: e.location || 'Locație TBA' });

        // Seating layout
        this.seatingLayout = e.seating_layout || null;
        if (this.seatingLayout) {
            console.log('[EventPage] Event has seating layout:', this.seatingLayout.name);
        }

        // Filter out past performances and auto-select first upcoming
        if (e.performances && e.performances.length > 0) {
            const now = new Date();
            // Keep only future performances (add 2h buffer for ongoing shows)
            this.event.performances = e.performances.filter(function(p) {
                const endTime = p.end_time || p.start_time || '23:59';
                const perfEnd = new Date(p.date + 'T' + endTime);
                return perfEnd >= now;
            });
            // If all past, show the last one as reference
            if (this.event.performances.length === 0) {
                this.event.performances = [e.performances[e.performances.length - 1]];
            }
            // Use API-provided selection (child event) or default to first
            if (this.event.selectedPerformanceId && this.event.performances.find(p => p.id === this.event.selectedPerformanceId)) {
                // Already set from API (child event accessing parent performances)
            } else {
                this.event.selectedPerformanceId = this.event.performances[0].id;
            }
        }

        // Ticket types (skip for ended events)
        if (!this.eventEnded) {
            this.ticketTypes = e.ticket_types || this.getDefaultTicketTypes();
            this.restoreSelectionFromCart();
            this.renderTicketTypes();
            this.renderCartSeatBanner();
            // "Bilet gratuit cu cod" — no-op unless the event opts in.
            this.initFreeCode();
        }

        // Ticket terms
        if (e.ticket_terms) {
            this.renderTicketTerms(e.ticket_terms);
        }

        // Tour/Grouping events
        if (e.tour_events && e.tour_events.length > 0) {
            this.renderTourEvents(e.tour_events, e.tour_name, e.tour_type);
        }

        // Related events — lazy-load when section scrolls into view
        if (!this.eventEnded) {
            this.setupLazyRelatedEvents();
        }

        // FOMO social-proof UI — gated server-side, only activates when
        // the per-event flag is on AND the FomoStatsService returned data.
        // For any other event, this is a no-op (this.event.fomo is null).
        if (this.event.fomo && !this.eventEnded) {
            try {
                this.renderFomo(this.event.fomo);
            } catch (e) {
                console.warn('[EventPage] FOMO render failed:', e);
            }
        }
    },

    /**
     * Inject the FOMO social-proof block:
     *   - 2 pills above the event title (sold-24h + viewers)
     *   - scarcity bar above the ticket types list
     *   - floating toast container with rotating messages
     *
     * Called from render() only when this.event.fomo is non-null. The
     * server is the single source of truth for the numbers — we never
     * recompute on the client.
     */
    renderFomo(fomo) {
        if (!fomo || !fomo.enabled) return;

        var titleEl = document.getElementById('event-title');
        var ticketsEl = document.getElementById('ticket-types');
        if (!titleEl || !ticketsEl) return;

        // ── Pills above the title ──────────────────────────────────────
        if (!document.getElementById('fomo-pills')) {
            var pills = document.createElement('div');
            pills.id = 'fomo-pills';
            pills.className = 'flex flex-wrap items-center gap-2 px-6 mb-3 mobile:px-4';
            pills.innerHTML =
                '<span class="inline-flex items-center gap-2 px-3 py-1.5 text-xs font-bold rounded-full bg-amber-50 text-amber-700">' +
                    '<span class="w-2 h-2 rounded-full bg-amber-500" style="animation: pulse 2s cubic-bezier(0.4,0,0.6,1) infinite;"></span>' +
                    '<span>' + this.escapeHtml(fomo.sold_last_24h) + ' bilete vândute în ultimele 24h</span>' +
                '</span>' +
                '<span class="inline-flex items-center gap-2 px-3 py-1.5 text-xs font-bold rounded-full bg-sky-50 text-sky-700">' +
                    ambIcon('eye','w-3.5 h-3.5') +
                    '<span id="fomo-viewers">' + this.escapeHtml(fomo.viewers_now) + ' persoane se uită acum</span>' +
                '</span>';
            titleEl.parentNode.insertBefore(pills, titleEl);
        }

        // ── Scarcity bar above ticket types ────────────────────────────
        // Built as a string, injected as a SIBLING before each ticket-list
        // container so the bar survives whenever the ticket list re-renders.
        // We need TWO copies: one before #ticket-types (desktop sidebar)
        // and one before #drawerTicketTypes (mobile drawer). Both are
        // present on the same page; CSS hides whichever isn't active.
        // Right-hand label. Suppress the exact number when it's low (<= 10)
        // because ticket_types have their own per-type stock — if the ticket
        // types add up to more than remaining_displayed, showing "1 locuri
        // rămase" clashes with the customer being able to add 2-3 tickets to
        // the cart. "Puține locuri rămase" preserves the FOMO signal without
        // creating the contradiction. For counts > 10 the plural is safe.
        var remainingLabel;
        var remainingCount = parseInt(fomo.remaining_displayed, 10);
        if (isNaN(remainingCount) || remainingCount <= 10) {
            remainingLabel = 'Puține locuri rămase';
        } else {
            remainingLabel = remainingCount + ' locuri rămase';
        }
        var scarcityHtml =
            '<div class="flex items-center justify-between gap-3">' +
                '<div class="flex items-center gap-2 text-sm font-bold text-amber-900">' +
                    ambIcon('flame','w-4 h-4 text-amber-600') + '<span>Cerere ridicată</span>' +
                '</div>' +
                '<span class="text-xs font-semibold text-amber-700">' +
                    this.escapeHtml(remainingLabel) +
                '</span>' +
            '</div>' +
            '<div class="h-2 mt-3 overflow-hidden rounded-full bg-amber-100">' +
                '<div class="h-full rounded-full bg-amber-500 transition-all duration-700" style="width:' +
                    Math.max(8, Math.min(96, fomo.inventory_percent)) + '%;"></div>' +
            '</div>';

        var injectScarcity = function (siblingId, copyId) {
            if (document.getElementById(copyId)) return;
            var sibling = document.getElementById(siblingId);
            if (!sibling || !sibling.parentNode) return;
            var box = document.createElement('div');
            box.id = copyId;
            box.className = 'p-4 mb-4 border rounded-2xl border-amber-200 bg-amber-50';
            box.innerHTML = scarcityHtml;
            sibling.parentNode.insertBefore(box, sibling);
        };
        injectScarcity('ticket-types', 'fomo-scarcity');
        injectScarcity('drawerTicketTypes', 'fomo-scarcity-drawer');

        // ── Floating toast cycle ───────────────────────────────────────
        if (Array.isArray(fomo.toast_messages) && fomo.toast_messages.length) {
            this.startFomoToasts(fomo.toast_messages);
        }

        // ── Viewers drift ──────────────────────────────────────────────
        // The server gives us a deterministic-per-minute value; on the
        // client we want the visible number to twitch so it doesn't read
        // as a static fake. Random walk every ~8s, ±1 each step, clamped
        // to the same [4..20] band the server enforces. Slight bias
        // towards the original value so we hover around the realistic
        // mark instead of drifting to the edge.
        this.startFomoViewersDrift(fomo.viewers_now);
    },

    startFomoViewersDrift(initial) {
        if (this._fomoViewersInterval) clearInterval(this._fomoViewersInterval);
        var el = document.getElementById('fomo-viewers');
        if (!el) return;
        var current = Math.max(4, Math.min(20, parseInt(initial, 10) || 9));
        var origin = current;
        this._fomoViewersInterval = setInterval(function () {
            // Bias: when current drifts away from origin, nudge back.
            var delta;
            var diff = current - origin;
            if (diff >= 3) delta = -1;
            else if (diff <= -3) delta = 1;
            else delta = Math.random() > 0.5 ? 1 : -1;
            // ~30% chance to stay flat so the number doesn't change every tick
            if (Math.random() < 0.3) delta = 0;
            current = Math.max(4, Math.min(20, current + delta));
            el.textContent = current + ' persoane se uită acum';
        }, 8000);
    },

    /**
     * Lightweight toast cycler. One toast at a time, cycles every ~16s,
     * dismissable. Uses a single container appended to <body>; if the
     * user navigates away (we never go full SPA, but bfcache exists)
     * the existing container is reused.
     */
    startFomoToasts(messages) {
        // Inject the stylesheet once so positioning rules can be media-
        // query driven. On mobile the page has a 92px sticky "Cumpără
        // bilete" button at the bottom; the toast needs to clear it AND
        // be horizontally centered. Desktop keeps the bottom-left corner
        // placement from the mockup.
        if (!document.getElementById('fomo-toast-style')) {
            var style = document.createElement('style');
            style.id = 'fomo-toast-style';
            style.textContent =
                '#fomo-toast{position:fixed;left:1rem;bottom:1.5rem;z-index:50;max-width:22rem;display:none;}' +
                '@media (max-width:1023px){' +
                    '#fomo-toast{left:1rem;right:1rem;bottom:calc(108px + env(safe-area-inset-bottom,0px));max-width:none;}' +
                '}';
            document.head.appendChild(style);
        }
        var holder = document.getElementById('fomo-toast');
        if (!holder) {
            holder = document.createElement('div');
            holder.id = 'fomo-toast';
            holder.innerHTML =
                '<div class="p-4 bg-white border border-slate-200 rounded-2xl shadow-2xl">' +
                    '<div class="flex items-start gap-3">' +
                        '<div class="grid w-10 h-10 text-emerald-700 bg-emerald-50 rounded-full place-items-center shrink-0">✓</div>' +
                        '<div class="flex-1">' +
                            '<div id="fomo-toast-title" class="text-sm font-bold text-secondary"></div>' +
                            '<div id="fomo-toast-text" class="mt-1 text-xs leading-5 text-muted"></div>' +
                        '</div>' +
                        '<button type="button" onclick="document.getElementById(\'fomo-toast\').style.display=\'none\';" class="ml-2 text-slate-400" aria-label="Închide notificarea">×</button>' +
                    '</div>' +
                '</div>';
            document.body.appendChild(holder);
        }
        var titleEl = document.getElementById('fomo-toast-title');
        var textEl = document.getElementById('fomo-toast-text');
        var i = 0;
        var show = function () {
            var m = messages[i % messages.length];
            i++;
            if (!m || !titleEl || !textEl) return;
            titleEl.textContent = m.title || '';
            textEl.textContent = m.text || '';
            holder.style.display = 'block';
            holder.style.opacity = '0';
            holder.style.transition = 'opacity 300ms ease-out';
            requestAnimationFrame(function () { holder.style.opacity = '1'; });
            setTimeout(function () {
                holder.style.opacity = '0';
                setTimeout(function () { holder.style.display = 'none'; }, 350);
            }, 7500);
        };
        // First toast a bit after page load so it doesn't fight the
        // initial render; then cycle every 16s.
        setTimeout(show, 2800);
        if (this._fomoToastInterval) clearInterval(this._fomoToastInterval);
        this._fomoToastInterval = setInterval(show, 16000);
    },

    /**
     * Tiny HTML escape — values come from the server but we still want
     * to be defensive (e.g. a city name with an ampersand).
     */
    escapeHtml(v) {
        return String(v == null ? '' : v)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    },

    /**
     * Render event badges
     */
    renderBadges(e) {
        const badgesHtml = [];

        // Status badges (priority order)
        if (e.is_cancelled) {
            badgesHtml.push('<span class="px-3 py-1.5 bg-red-600 text-white text-xs font-bold rounded-lg uppercase">ANULAT</span>');
        } else if (e.is_postponed) {
            badgesHtml.push('<span class="px-3 py-1.5 bg-orange-500 text-white text-xs font-bold rounded-lg uppercase">AMÂNAT</span>');
        } else if (this.eventEnded) {
            badgesHtml.push('<span class="px-3 py-1.5 bg-gray-600 text-white text-xs font-bold rounded-lg uppercase">ÎNCHEIAT</span>');
        } else if (e.is_sold_out) {
            badgesHtml.push('<span class="px-3 py-1.5 bg-gray-600 text-white text-xs font-bold rounded-lg uppercase">SOLD OUT</span>');
        }

        // Category badge - ascuns fiindca asa s-a cerut
        // if (e.category) {
        //     badgesHtml.push('<span class="px-3 py-1.5 bg-accent text-slate-800 text-xs font-bold rounded-lg uppercase">' + e.category + '</span>');
        // }

        // Popular badge (only if not cancelled/postponed/sold out)
        if (e.is_popular && !e.is_cancelled && !e.is_postponed && !e.is_sold_out) {
            badgesHtml.push('<span class="px-3 py-1.5 bg-primary text-white text-xs font-bold rounded-lg uppercase">Popular</span>');
        }

        document.getElementById(this.elements.eventBadges).innerHTML = badgesHtml.join('');
    },

    /**
     * Render status alerts (cancelled, postponed, sold out)
     */
    renderStatusAlerts(e) {
        // Remove any existing status alert
        const existingAlert = document.getElementById('event-status-alert');
        if (existingAlert) {
            existingAlert.remove();
        }

        let alertHtml = '';

        if (e.is_cancelled) {
            alertHtml = `
                <div id="event-status-alert" class="p-4 mb-6 border-l-4 border-red-500 bg-red-50 rounded-r-xl">
                    <div class="flex items-start gap-3">
                        <svg class="w-6 h-6 text-red-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <div>
                            <h3 class="font-bold text-red-800">Eveniment anulat</h3>
                            ${e.cancel_reason ? '<div class="mt-1 text-sm text-red-700 prose prose-sm prose-red max-w-none">' + e.cancel_reason + '</div>' : ''}
                            <p class="mt-2 text-sm text-red-600">Biletele nu mai sunt disponibile pentru acest eveniment.</p>
                        </div>
                    </div>
                </div>
            `;
        } else if (e.is_postponed) {
            const months = ['Ianuarie', 'Februarie', 'Martie', 'Aprilie', 'Mai', 'Iunie', 'Iulie', 'August', 'Septembrie', 'Octombrie', 'Noiembrie', 'Decembrie'];
            let newDateText = '';
            if (e.postponed_date) {
                const newDate = new Date(e.postponed_date);
                newDateText = newDate.getDate() + ' ' + months[newDate.getMonth()] + ' ' + newDate.getFullYear();
                if (e.postponed_start_time) {
                    newDateText += ' la ora ' + e.postponed_start_time;
                }
            }

            // Original date — extracted from the event's data BEFORE renderDate
            // overrides the visible date pills with postponed_date. Used in the
            // banner so attendees see "din data de X" → "now Y" context.
            let originalDateText = '';
            const originalDateRaw = e.start_date || e.date || e.range_start_date
                || (e.multi_slots && e.multi_slots.length > 0 ? e.multi_slots[0].date : null);
            if (originalDateRaw) {
                const origDate = new Date(originalDateRaw);
                if (!isNaN(origDate.getTime())) {
                    originalDateText = origDate.getDate() + ' ' + months[origDate.getMonth()] + ' ' + origDate.getFullYear();
                }
            }

            alertHtml = `
                <div id="event-status-alert" class="p-4 mb-6 border-l-4 border-orange-500 bg-orange-50 rounded-r-xl">
                    <div class="flex items-start gap-3">
                        <svg class="w-6 h-6 text-orange-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <div>
                            <h3 class="font-bold text-orange-800">Eveniment amânat${originalDateText ? ' din data de ' + originalDateText : ''}</h3>
                            ${e.postponed_reason ? '<div class="mt-1 text-sm text-orange-700 prose prose-sm prose-orange max-w-none">' + e.postponed_reason + '</div>' : ''}
                            ${newDateText ? '<p class="mt-2 text-sm font-semibold text-orange-800">Noua dată: ' + newDateText + '</p>' : '<p class="mt-2 text-sm text-orange-600">Noua dată va fi anunțată în curând.</p>'}
                        </div>
                    </div>
                </div>
            `;
        } else if (e.is_sold_out) {
            alertHtml = `
                <div id="event-status-alert" class="p-4 mb-6 border-l-4 border-gray-500 bg-gray-50 rounded-r-xl">
                    <div class="flex items-start gap-3">
                        <svg class="w-6 h-6 text-gray-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <div>
                            <h3 class="font-bold text-gray-800">Sold Out</h3>
                            <p class="mt-1 text-sm text-gray-600">Toate biletele pentru acest eveniment au fost vândute.</p>
                        </div>
                    </div>
                </div>
            `;
        }

        if (alertHtml) {
            // Insert alert before the title
            const titleEl = document.getElementById(this.elements.eventTitle);
            if (titleEl) {
                titleEl.insertAdjacentHTML('beforebegin', alertHtml);
            }
        }

        // Mobile sticky purchase button: when the event is not purchasable,
        // relabel it to the reason and neutralize its click so seating events
        // can't be entered via the drawer / seat map from mobile. The seat-map
        // opener is already hard-gated (purchaseBlockedLabel), this is the UX.
        const blockedLabel = this.purchaseBlockedLabel();
        const mobileBar = document.getElementById('mobileTicketBtn');
        if (mobileBar && blockedLabel) {
            const innerBtn = mobileBar.querySelector('button');
            mobileBar.classList.remove('bg-primary');
            mobileBar.style.background = '#4b5563'; // gray-600
            if (innerBtn) {
                innerBtn.onclick = null;
                innerBtn.setAttribute('aria-disabled', 'true');
                innerBtn.style.cursor = 'not-allowed';
                innerBtn.innerHTML = '<span class="text-lg font-bold text-white">' + blockedLabel + '</span>';
            }
        }
    },

    /**
     * Render event date based on duration_mode
     */
    renderDate(e) {
        const months = ['Ian', 'Feb', 'Mar', 'Apr', 'Mai', 'Iun', 'Iul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        const weekdays = ['Duminica', 'Luni', 'Marti', 'Miercuri', 'Joi', 'Vineri', 'Sambata'];
        const durationMode = e.duration_mode || 'single_day';

        // Postponed events: display the new date in the subtitle slot.
        // The status banner above the title already shows the postponement
        // notice with original-date context, so the date pills here just
        // need to reflect the current/effective event date.
        if (e.is_postponed && e.postponed_date) {
            const newDate = new Date(e.postponed_date);
            if (!isNaN(newDate.getTime())) {
                document.getElementById(this.elements.eventDay).textContent = newDate.getDate();
                document.getElementById(this.elements.eventMonth).textContent = months[newDate.getMonth()];
                document.getElementById(this.elements.eventWeekday).textContent = weekdays[newDate.getDay()];
                document.getElementById(this.elements.eventDateFull).textContent =
                    newDate.getDate() + ' ' + months[newDate.getMonth()] + ' ' + newDate.getFullYear();
                return;
            }
        }

        if (durationMode === 'range' && e.range_start_date && e.range_end_date) {
            // Festival/Range mode - show start and end dates
            const startDate = new Date(e.range_start_date);
            const endDate = new Date(e.range_end_date);

            document.getElementById(this.elements.eventDay).textContent = startDate.getDate() + '-' + endDate.getDate();
            document.getElementById(this.elements.eventMonth).textContent = months[startDate.getMonth()];
            document.getElementById(this.elements.eventWeekday).textContent = '';

            // Full date range text
            let dateFullText = startDate.getDate() + ' ' + months[startDate.getMonth()];
            if (startDate.getMonth() !== endDate.getMonth()) {
                dateFullText += ' - ' + endDate.getDate() + ' ' + months[endDate.getMonth()] + ' ' + endDate.getFullYear();
            } else {
                dateFullText += ' - ' + endDate.getDate() + ' ' + months[endDate.getMonth()] + ' ' + endDate.getFullYear();
            }
            document.getElementById(this.elements.eventDateFull).textContent = dateFullText;

        } else if (durationMode === 'multi_day' && e.multi_slots && e.multi_slots.length > 0) {
            // Multi-day mode - show dates from slots
            // Filter out slots that have no active performance (or are in the past with no performance)
            const now = new Date();
            const activeSlots = e.multi_slots.filter(function(s) {
                // If we have performances, only keep slots that match an active performance
                if (e.performances && e.performances.length > 0) {
                    return e.performances.some(function(p) {
                        return p.date === s.date && p.start_time === s.start_time;
                    });
                }
                // Fallback: keep only slots in the future
                return new Date(s.date + 'T' + (s.start_time || '00:00')) >= now;
            });

            // If all slots are filtered out, fall back to all multi_slots
            const slotsToShow = activeSlots.length > 0 ? activeSlots : e.multi_slots;
            const firstSlot = slotsToShow[0];

            // Show the selected performance's date, or nearest upcoming active slot
            let headerSlot = null;
            if (e.selectedPerformanceId && e.performances) {
                const selPerf = e.performances.find(p => p.id === e.selectedPerformanceId);
                if (selPerf) {
                    headerSlot = slotsToShow.find(s => s.date === selPerf.date && s.start_time === selPerf.start_time);
                }
            }
            if (!headerSlot) {
                headerSlot = slotsToShow.find(function(s) {
                    return new Date(s.date + 'T' + (s.start_time || '00:00')) >= now;
                }) || firstSlot;
            }
            const headerDate = new Date(headerSlot.date);

            document.getElementById(this.elements.eventDay).textContent = headerDate.getDate();
            document.getElementById(this.elements.eventMonth).textContent = months[headerDate.getMonth()];
            document.getElementById(this.elements.eventWeekday).textContent = weekdays[headerDate.getDay()];

            const remainingCount = slotsToShow.length - 1;

            if (remainingCount <= 0) {
                document.getElementById(this.elements.eventDateFull).textContent =
                    headerDate.getDate() + ' ' + months[headerDate.getMonth()] + ' ' + headerDate.getFullYear();
            } else {
                document.getElementById(this.elements.eventDateFull).textContent =
                    headerDate.getDate() + ' ' + months[headerDate.getMonth()] + ' ' + headerDate.getFullYear() +
                    ' (+' + remainingCount + ' ' + (remainingCount === 1 ? 'altă dată' : 'alte date') + ')';
            }

        } else {
            // Single day mode (default)
            const eventDate = new Date(e.start_date || e.date);
            document.getElementById(this.elements.eventDay).textContent = eventDate.getDate();
            document.getElementById(this.elements.eventMonth).textContent = months[eventDate.getMonth()];
            document.getElementById(this.elements.eventWeekday).textContent = weekdays[eventDate.getDay()];
            document.getElementById(this.elements.eventDateFull).textContent =
                eventDate.getDate() + ' ' + months[eventDate.getMonth()] + ' ' + eventDate.getFullYear();
        }
    },

    /**
     * Collapse long descriptions with "Vezi mai mult" toggle
     */
    initDescriptionToggle(descEl) {
        requestAnimationFrame(function() {
            if (descEl.scrollHeight <= 300) return;

            descEl.classList.add('is-collapsed');
            var btn = document.getElementById('desc-toggle');
            var textEl = document.getElementById('desc-toggle-text');
            btn.style.display = 'flex';

            btn.addEventListener('click', function() {
                var collapsed = descEl.classList.contains('is-collapsed');
                if (collapsed) {
                    descEl.style.maxHeight = descEl.scrollHeight + 'px';
                    descEl.classList.remove('is-collapsed');
                    descEl.classList.add('is-expanded');
                    btn.classList.add('is-expanded');
                    textEl.textContent = 'Vezi mai puțin';
                } else {
                    descEl.classList.remove('is-expanded');
                    descEl.classList.add('is-collapsed');
                    descEl.style.maxHeight = '';
                    btn.classList.remove('is-expanded');
                    textEl.textContent = 'Vezi mai mult';
                    descEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            });
        });
    },

    /**
     * Format description (handle HTML vs plain text)
     */
    formatDescription(desc) {
        if (!desc) return '<p class="text-muted">Descriere indisponibilă</p>';

        var hasHtml = /<[a-z][\s\S]*>/i.test(desc);

        if (hasHtml) {
            return '<div class="space-y-2 prose prose-slate prose-p:text-muted prose-p:leading-relaxed prose-headings:text-secondary prose-strong:text-secondary prose-a:text-primary prose-li:text-muted max-w-none">' + desc + '</div>';
        }

        var paragraphs = desc.split(/\n\n+/).filter(function(p) { return p.trim(); });
        if (paragraphs.length === 1) {
            paragraphs = desc.split(/\n/).filter(function(p) { return p.trim(); });
        }

        return paragraphs.map(function(p) {
            return '<p class="mb-4 leading-relaxed text-muted">' + p.trim() + '</p>';
        }).join('');
    },

    /**
     * Render a compact "external links" strip right after the description,
     * surfacing the event's Facebook event page + dedicated event website
     * if either is configured by the organizer. Quiet when neither is set
     * so the section never shows up empty.
     */
    /**
     * Show the static #event-video iframe with the YouTube embed if the
     * event has a video_url set. Accepts watch / share / embed / shorts
     * formats and extracts the 11-char video id. Anything we can't parse
     * (or null) leaves the section hidden — no broken iframe shown.
     */
    renderEventVideo(videoUrl) {
        var wrap = document.getElementById('event-video');
        var iframe = document.getElementById('event-video-iframe');
        if (!wrap || !iframe) return;

        var url = (videoUrl || '').toString().trim();
        if (!url) {
            wrap.classList.add('hidden');
            iframe.removeAttribute('src');
            return;
        }

        var videoId = this.extractYouTubeId(url);
        if (!videoId) {
            wrap.classList.add('hidden');
            iframe.removeAttribute('src');
            return;
        }

        iframe.src = 'https://www.youtube-nocookie.com/embed/' + videoId;
        wrap.classList.remove('hidden');
    },

    extractYouTubeId(url) {
        try {
            var u = new URL(url);
            var host = u.hostname.replace(/^www\./, '');
            // youtu.be/<id>
            if (host === 'youtu.be') {
                return u.pathname.replace(/^\//, '').split(/[?#/]/)[0] || null;
            }
            // youtube.com / m.youtube.com / music.youtube.com / youtube-nocookie.com
            if (/(^|\.)youtube\.com$/.test(host) || /(^|\.)youtube-nocookie\.com$/.test(host)) {
                // /watch?v=<id>
                var v = u.searchParams.get('v');
                if (v) return v;
                // /embed/<id>, /shorts/<id>, /live/<id>, /v/<id>
                var m = u.pathname.match(/\/(embed|shorts|live|v)\/([A-Za-z0-9_-]{6,})/);
                if (m) return m[2];
            }
        } catch (err) {
            // not a parsable URL — fall through to regex sweep
        }
        // Last-ditch sweep: pull out an 11-char id-looking token
        var fallback = url.match(/([A-Za-z0-9_-]{11})/);
        return fallback ? fallback[1] : null;
    },

    renderEventExternalLinks(e) {
        var fbUrl = (e && e.facebook_url) ? String(e.facebook_url).trim() : '';
        var siteUrl = (e && e.event_website_url) ? String(e.event_website_url).trim() : '';
        // Brand follow CTA is always present even when the event itself has
        // no FB / website URL — that's the whole point of the new "Urmărește-ne"
        // button: it stays visible across every event page.
        var brandFbUrl = 'https://facebook.com/ambilet';

        var descEl = document.getElementById(this.elements.eventDescription);
        if (!descEl) return;
        // Reuse the same node across re-renders.
        var existing = document.getElementById('event-external-links');
        if (existing) existing.remove();

        var fbIcon = '<svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>';
        var siteIcon = '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"/></svg>';
        var arrowIcon = '<svg class="w-3 h-3 opacity-60" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>';
        var fbBrandIcon = '<svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>';

        // linkurile evenimentului în stânga, butonul de urmărire în dreapta, pe același rând
        var infoLinks = [];
        if (fbUrl) {
            infoLinks.push(
                '<a href="' + fbUrl + '" target="_blank" rel="noopener noreferrer" ' +
                'class="inline-flex items-center justify-center gap-2 h-11 px-4 rounded-xl border border-border bg-surface hover:bg-[#1877F2]/10 hover:border-[#1877F2] hover:text-[#1877F2] transition-colors text-sm font-semibold text-secondary">' +
                fbIcon +
                '<span>Evenimentul pe Facebook</span>' +
                arrowIcon +
                '</a>'
            );
        }
        if (siteUrl) {
            infoLinks.push(
                '<a href="' + siteUrl + '" target="_blank" rel="noopener noreferrer" ' +
                'class="inline-flex items-center justify-center gap-2 h-11 px-4 rounded-xl border border-border bg-surface hover:bg-primary/10 hover:border-primary hover:text-primary transition-colors text-sm font-semibold text-secondary">' +
                siteIcon +
                '<span>Vezi website</span>' +
                arrowIcon +
                '</a>'
            );
        }

        // ── Section 2: brand CTA (Follow ambilet on Facebook) ─────────
        // Distinct visual treatment: Facebook brand blue background + white
        // text + bigger icon. Reads as a "do this" button, not an info link.
        var brandCta =
            '<a href="' + brandFbUrl + '" target="_blank" rel="noopener noreferrer" ' +
            'class="inline-flex items-center justify-center gap-2.5 h-11 px-5 rounded-xl bg-[#1877F2] hover:bg-[#0d65d9] text-white font-semibold text-sm shadow-sm hover:shadow transition-all">' +
            fbBrandIcon +
            '<span>Urmărește-ne pe Facebook</span>' +
            '<svg class="w-4 h-4 opacity-90" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>' +
            '</a>';

        var sectionHtml =
            (infoLinks.length ? '<div class="ev-links__info">' + infoLinks.join('') + '</div>' : '') +
            '<div class="ev-links__follow">' + brandCta + '</div>';

        var section = document.createElement('div');
        section.id = 'event-external-links';
        section.className = 'ev-links border-t border-border' + (infoLinks.length ? '' : ' ev-links--solo');
        section.innerHTML = sectionHtml;
        // după butonul „Vezi mai mult”, ca butonul să rămână lipit de descriere
        var anchor = document.getElementById('desc-toggle') || descEl;
        anchor.parentNode.insertBefore(section, anchor.nextSibling);
    },

    /**
     * Render all artists in the artist section
     */
    renderArtists(artists) {
        if (!artists || !artists.length) return;
        document.getElementById(this.elements.artistSection).style.display = 'block';

        var socialIcons = {
            facebook: '<svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>',
            instagram: '<svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg>',
            tiktok: '<svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.72 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.37-.63.41-1.11 1.04-1.36 1.75-.21.51-.15 1.07-.14 1.61.24 1.64 1.82 3.02 3.5 2.87 1.12-.01 2.19-.66 2.77-1.61.19-.33.4-.67.41-1.06.1-1.79.06-3.57.07-5.36.01-4.03-.01-8.05.02-12.07z"/></svg>',
            youtube: '<svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg>',
            spotify: '<svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 0C5.4 0 0 5.4 0 12s5.4 12 12 12 12-5.4 12-12S18.66 0 12 0zm5.521 17.34c-.24.359-.66.48-1.021.24-2.82-1.74-6.36-2.101-10.561-1.141-.418.122-.779-.179-.899-.539-.12-.421.18-.78.54-.9 4.56-1.021 8.52-.6 11.64 1.32.42.18.479.659.301 1.02zm1.44-3.3c-.301.42-.841.6-1.262.3-3.239-1.98-8.159-2.58-11.939-1.38-.479.12-1.02-.12-1.14-.6-.12-.48.12-1.021.6-1.141C9.6 9.9 15 10.561 18.72 12.84c.361.181.54.78.241 1.2zm.12-3.36C15.24 8.4 8.82 8.16 5.16 9.301c-.6.179-1.2-.181-1.38-.721-.18-.601.18-1.2.72-1.381 4.26-1.26 11.28-1.02 15.721 1.621.539.3.719 1.02.419 1.56-.299.421-1.02.599-1.559.3z"/></svg>',
            website: '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"/></svg>'
        };
        var socialColors = {
            facebook: 'hover:text-[#1877F2]',
            instagram: 'hover:text-[#E4405F]',
            tiktok: 'hover:text-black',
            youtube: 'hover:text-[#FF0000]',
            spotify: 'hover:text-[#1DB954]',
            website: 'hover:text-primary'
        };

        // Helpers shared across the layout modes below.
        function buildStatusBadge(artist, compact) {
            var starSvg = '<svg class="w-3 h-3" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>';
            var pad = compact ? 'px-2 py-0.5 text-[10px]' : 'px-3 py-1 text-xs';
            if (artist.is_headliner === true) {
                return '<span class="inline-flex items-center gap-1 ' + pad + ' font-bold text-white rounded-full bg-gradient-to-r from-amber-500 to-amber-600 shadow-sm">' + starSvg + 'HEADLINER</span>';
            }
            if (artist.is_co_headliner === true) {
                return '<span class="inline-flex items-center gap-1 ' + pad + ' font-bold rounded-full bg-secondary/10 text-secondary">' + starSvg + 'CO-HEADLINER</span>';
            }
            return '';
        }

        function buildSocialLinksHtml(artist, compact) {
            var socialLinks = artist.social_links || {};
            if (!Object.keys(socialLinks).length) return '';
            var padClass = compact ? 'p-1.5' : 'p-2';
            var gapClass = compact ? 'gap-2' : 'gap-3';
            var html = '<div class="flex items-center flex-wrap ' + gapClass + '">';
            for (var platform in socialLinks) {
                if (socialLinks.hasOwnProperty(platform) && socialIcons[platform]) {
                    html += '<a href="' + socialLinks[platform] + '" target="_blank" rel="noopener noreferrer" class="' + padClass + ' text-muted transition-colors rounded-full bg-surface ' + (socialColors[platform] || 'hover:text-primary') + '" title="' + platform.charAt(0).toUpperCase() + platform.slice(1) + '">' + socialIcons[platform] + '</a>';
                }
            }
            html += '</div>';
            return html;
        }

        // Dynamic layout by count:
        //  1        → full-row hero card with description + CTA (unchanged look)
        //  2        → two side-by-side compact cards (image + short desc + CTA)
        //  3+       → responsive grid of image-name cards (no description)
        var count = artists.length;
        var mode = count === 1 ? 'single' : (count === 2 ? 'duo' : 'grid');
        var allHtml = '';
        var i, artist, artistImage, artistLink, artistDescription, isHeadliner;

        if (mode === 'single') {
            artist = artists[0];
            artistImage = artist.image_url || artist.image || '/assets/images/default-artist.png';
            artistLink = artist.slug ? '/artist/' + artist.slug : '#';
            artistDescription = artist.bio || artist.description || '';
            isHeadliner = artist.is_headliner === true;

            var statusBadgeHtml = buildStatusBadge(artist, false);
            var socialLinksHtml = buildSocialLinksHtml(artist, false);
            var imageColClass = isHeadliner ? 'md:w-2/5' : 'md:w-1/4';
            var contentColClass = isHeadliner ? 'md:w-3/5' : 'md:w-3/4';
            var nameClass = isHeadliner ? 'text-2xl' : 'text-xl';
            var containerClass = isHeadliner ? 'p-4 -m-4 rounded-2xl bg-gradient-to-r from-amber-50 to-transparent border border-amber-100' : '';

            allHtml = '<div class="flex flex-col gap-6 md:flex-row ' + containerClass + '">' +
                '<div class="' + imageColClass + '">' +
                    '<a href="' + artistLink + '" class="relative block">' +
                        '<img src="' + artistImage + '" alt="' + artist.name + '" class="object-cover w-full transition-transform aspect-square rounded-2xl hover:scale-105 mobile:h-40" loading="lazy" width="300" height="300">' +
                        (isHeadliner ? '<div class="absolute px-2 py-1 text-xs font-bold text-white rounded-lg shadow-lg top-3 left-3 bg-gradient-to-r from-amber-500 to-amber-600">★ HEADLINER</div>' : '') +
                    '</a>' +
                '</div>' +
                '<div class="' + contentColClass + '">' +
                    '<div class="flex flex-wrap items-center gap-3 mb-2 mobile:justify-between">' +
                        '<a href="' + artistLink + '" class="' + nameClass + ' font-bold text-secondary hover:text-primary">' + artist.name + '</a>' +
                        statusBadgeHtml +
                        (artist.verified ? '<span class="px-3 py-1 text-xs font-bold rounded-full bg-primary/10 text-primary">Verified</span>' : '') +
                    '</div>' +
                    (artistDescription ? '<p class="mb-2 leading-relaxed text-muted">' + artistDescription + '</p>' : '<p class="mb-4 leading-relaxed text-muted">Detalii despre artist vor fi disponibile în curând.</p>') +
                    '<div class="flex items-center mobile:flex-col gap-4">' +
                        '<a href="' + artistLink + '" class="inline-flex mobile:flex items-center gap-2 font-semibold text-primary border border-primary rounded-md py-2 px-6 mobile:justify-center hover:bg-primary hover:text-white transition-all ease-in-out duration-200">' +
                            'Vezi profilul artistului' +
                            '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>' +
                        '</a>' +
                        socialLinksHtml +
                    '</div>' +
                '</div>' +
            '</div>';
        } else if (mode === 'duo') {
            allHtml = '<div class="grid grid-cols-1 md:grid-cols-2 gap-6">';
            for (i = 0; i < artists.length; i++) {
                artist = artists[i];
                if (!artist) continue;
                artistImage = artist.image_url || artist.image || '/assets/images/default-artist.png';
                artistLink = artist.slug ? '/artist/' + artist.slug : '#';
                artistDescription = artist.bio || artist.description || '';
                isHeadliner = artist.is_headliner === true;

                allHtml += '<div class="flex flex-col gap-4 sm:flex-row bg-white border border-border rounded-2xl p-4">' +
                    '<div class="sm:w-2/5 flex-shrink-0">' +
                        '<a href="' + artistLink + '" class="relative block">' +
                            '<img src="' + artistImage + '" alt="' + artist.name + '" class="object-cover w-full aspect-square rounded-xl hover:scale-105 transition-transform" loading="lazy" width="220" height="220">' +
                            (isHeadliner ? '<div class="absolute px-2 py-0.5 text-[10px] font-bold text-white rounded-md shadow-lg top-2 left-2 bg-gradient-to-r from-amber-500 to-amber-600">★ HEADLINER</div>' : '') +
                        '</a>' +
                    '</div>' +
                    '<div class="sm:w-3/5 min-w-0 flex flex-col">' +
                        '<div class="flex flex-wrap items-center gap-2 mb-2">' +
                            '<a href="' + artistLink + '" class="text-lg font-bold text-secondary hover:text-primary line-clamp-1">' + artist.name + '</a>' +
                            buildStatusBadge(artist, true) +
                        '</div>' +
                        (artistDescription ? '<p class="mb-3 text-sm leading-relaxed text-muted line-clamp-3">' + artistDescription + '</p>' : '') +
                        '<div class="mt-auto flex flex-wrap items-center gap-3">' +
                            '<a href="' + artistLink + '" class="inline-flex items-center gap-1 text-sm font-semibold text-primary border border-primary rounded-md py-1.5 px-4 hover:bg-primary hover:text-white transition-all">' +
                                'Vezi profilul' +
                                '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>' +
                            '</a>' +
                            buildSocialLinksHtml(artist, true) +
                        '</div>' +
                    '</div>' +
                '</div>';
            }
            allHtml += '</div>';
        } else {
            // Festival-poster grid: portrait 3:4 cards, full-bleed image,
            // name overlaid at the bottom over a dark gradient, headliner
            // badge stickers the top-left, hover reveals a circular arrow
            // pill in the top-right. No description in this mode.
            allHtml = '<div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 md:gap-4">';
            for (i = 0; i < artists.length; i++) {
                artist = artists[i];
                if (!artist) continue;
                artistImage = artist.image_url || artist.image || '/assets/images/default-artist.png';
                artistLink = artist.slug ? '/artist/' + artist.slug : '#';
                isHeadliner = artist.is_headliner === true;
                var badgeHtml = buildStatusBadge(artist, true);

                allHtml += '<a href="' + artistLink + '" class="group relative block overflow-hidden rounded-2xl aspect-[3/4] shadow-sm hover:shadow-xl transition-all duration-300' + (isHeadliner ? ' ring-2 ring-amber-400/60 ring-offset-2 ring-offset-white' : '') + '">' +
                    // Full-bleed image with hover zoom.
                    '<img src="' + artistImage + '" alt="' + artist.name + '" class="absolute inset-0 w-full h-full object-cover transition-transform duration-500 group-hover:scale-110" loading="lazy" width="300" height="400">' +
                    // Vignette + bottom-heavy gradient so the name reads on ANY photo.
                    '<div class="absolute inset-0 bg-gradient-to-t from-black/90 via-black/30 to-transparent"></div>' +
                    // Headliner / co-headliner sticker, if any.
                    (badgeHtml ? '<div class="absolute top-3 left-3 z-10">' + badgeHtml + '</div>' : '') +
                    // Verified checkmark micro-badge, top-right (below hover arrow layer).
                    (artist.verified ? '<div class="absolute top-3 right-3 z-10 flex items-center justify-center w-6 h-6 rounded-full bg-primary text-white shadow-md" title="Artist verificat"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg></div>' : '') +
                    // Hover-only arrow pill, slides in from the right.
                    '<div class="absolute right-3 z-20 flex items-center justify-center w-9 h-9 rounded-full bg-white text-primary shadow-lg opacity-0 translate-x-3 group-hover:opacity-100 group-hover:translate-x-0 transition-all duration-300" style="bottom:5rem;">' +
                        '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>' +
                    '</div>' +
                    // Name + tiny "vezi profilul" hint at the bottom.
                    '<div class="absolute inset-x-0 bottom-0 p-3 md:p-4">' +
                        '<div class="text-white font-extrabold text-base md:text-lg leading-tight line-clamp-2 group-hover:text-primary-foreground transition-colors" style="text-shadow: 0 2px 8px rgba(0,0,0,0.5);">' + artist.name + '</div>' +
                        '<div class="mt-1 text-[11px] font-medium text-white/80 opacity-0 max-h-0 group-hover:opacity-100 group-hover:max-h-8 transition-all duration-300">Vezi profilul artistului →</div>' +
                    '</div>' +
                '</a>';
            }
            allHtml += '</div>';
        }

        document.getElementById(this.elements.artistContent).innerHTML = allHtml;
    },

    /**
     * Render venue section
     */
    renderVenue(venue) {
        var googleMapsUrl = venue.google_maps_url || null;
        if (!googleMapsUrl && venue.latitude && venue.longitude) {
            googleMapsUrl = 'https://www.google.com/maps/search/?api=1&query=' + venue.latitude + ',' + venue.longitude;
        }

        var venueAddress = venue.address || '';
        if (venue.city) {
            venueAddress = venueAddress ? venueAddress + ', ' + venue.city : venue.city;
        }
        if (venue.state && venue.state !== venue.city) {
            venueAddress = venueAddress ? venueAddress + ', ' + venue.state : venue.state;
        }

        // Split-hero card: photo left (dominant), meta+CTA right. Uses the
        // same rounded-3xl white shell + shadow-sm treatment as the tour
        // events section for visual consistency with the rest of the page.
        var pinSvg = '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>';

        var html = '<div class="overflow-hidden bg-white border border-gray-100 shadow-sm rounded-3xl">' +
            '<div class="grid md:grid-cols-2 lg:grid-cols-[3fr_2fr]">' +
                // LEFT — big photo with overlay badge
                '<div class="relative overflow-hidden aspect-[16/10] md:aspect-auto md:min-h-[340px]">' +
                    '<img src="' + (venue.image || '/assets/images/default-venue.png') + '" alt="' + venue.name + '" class="absolute inset-0 w-full h-full object-cover" loading="lazy" width="800" height="500">' +
                    '<div class="absolute inset-0 bg-gradient-to-tr from-black/50 via-black/10 to-transparent"></div>' +
                    '<div class="absolute top-4 left-4">' +
                        '<span class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold text-white rounded-full bg-primary shadow-md">' +
                            '<span class="w-3.5 h-3.5">' + pinSvg + '</span>' +
                            'LOCAȚIE' +
                        '</span>' +
                    '</div>' +
                    (venue.city ? '<div class="absolute bottom-4 left-4 text-2xl font-extrabold text-white md:hidden" style="text-shadow: 0 2px 8px rgba(0,0,0,0.6);">' + venue.city + '</div>' : '') +
                '</div>' +

                // RIGHT — details
                '<div class="p-6 md:p-8 flex flex-col">' +
                    '<h3 class="mb-3 text-2xl md:text-3xl font-extrabold text-secondary leading-tight">' + venue.name + '</h3>' +
                    '<div class="flex items-start gap-2 mb-4 text-sm text-muted">' +
                        '<span class="flex-shrink-0 w-4 h-4 mt-0.5 text-primary">' + pinSvg + '</span>' +
                        '<span>' + venueAddress + '</span>' +
                    '</div>' +
                    (venue.description ? '<p class="mb-4 text-sm leading-relaxed text-muted line-clamp-3">' + venue.description + '</p>' : '');

        if (venue.amenities && venue.amenities.length) {
            html += '<div class="flex flex-wrap gap-2 mb-5">';
            venue.amenities.forEach(function(a) {
                html += '<span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium rounded-full bg-success/10 text-success border border-success/20">' +
                    '<svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>' +
                    a +
                '</span>';
            });
            html += '</div>';
        }

        if (googleMapsUrl) {
            html += '<div class="mt-auto pt-2 flex flex-wrap gap-3">' +
                '<a href="' + googleMapsUrl + '" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 py-2.5 px-5 text-sm font-semibold text-white transition-all rounded-xl bg-secondary hover:bg-secondary/90 shadow-sm hover:shadow-md">' +
                    '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>' +
                    'Deschide harta' +
                    '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>' +
                '</a>' +
            '</div>';
        }

        html += '</div></div></div>';

        document.getElementById(this.elements.venueContent).innerHTML = html;
    },

    /**
     * Get default ticket types for demo
     */
    getDefaultTicketTypes() {
        return [
            { id: 'early', name: 'Early Bird', price: 65, original_price: 80, available: 23, description: 'Acces general o zi' },
            { id: 'standard', name: 'Standard', price: 80, available: 245, description: 'Acces general o zi' },
            { id: 'vip', name: 'VIP', price: 150, available: 12, description: 'Acces ambele zile + Loc rezervat' },
            { id: 'premium', name: 'Premium', price: 250, available: 5, description: 'Toate beneficiile VIP + Backstage' }
        ];
    },

    /**
     * Render ticket type cards
     */
    /**
     * Get the selected performance object
     */
    getSelectedPerformance() {
        if (!this.event.selectedPerformanceId || !this.event.performances) return null;
        return this.event.performances.find(p => p.id === this.event.selectedPerformanceId) || null;
    },

    /**
     * Get the effective price for a ticket type considering performance overrides
     */
    getEffectivePrice(tt) {
        const perf = this.getSelectedPerformance();
        if (perf && perf.ticket_overrides) {
            const override = perf.ticket_overrides[tt.id] || perf.ticket_overrides[String(tt.id)];
            if (override && override.price !== null && override.price !== undefined) {
                return override.price;
            }
        }
        return tt.price ?? 0;
    },

    /**
     * Render performance list above description for multi-day events
     */
    renderPerformanceList() {
        const performances = this.event.performances || [];
        console.log('[EventPage] renderPerformanceList called, performances count:', performances.length, 'duration_mode:', this.event.duration_mode);
        if (performances.length <= 1) return;

        const descEl = document.getElementById(this.elements.eventDescription);
        if (!descEl) return;

        // Remove previous instance if re-rendering
        const existing = document.getElementById('perf-list-section');
        if (existing) existing.remove();

        const self = this;
        const months = ['Ian', 'Feb', 'Mar', 'Apr', 'Mai', 'Iun', 'Iul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        const days = ['Duminică', 'Luni', 'Marți', 'Miercuri', 'Joi', 'Vineri', 'Sâmbătă'];

        const section = document.createElement('div');
        section.id = 'perf-list-section';
        section.className = 'p-4 mb-6';
        section.style.cssText = 'background:#1a1f35;';
        section.innerHTML =
            '<h3 style="font-size:15px;font-weight:700;margin-bottom:10px;color:#e2e8f0;">Acest eveniment are mai multe reprezentații. Alege-o pe cea care ți se potrivește cel mai bine.</h3>' +
            '<div style="display:grid;gap:8px;">' +
            performances.map(function(p) {
                const d = new Date(p.date + 'T' + (p.start_time || '00:00'));
                const isActive = p.id === self.event.selectedPerformanceId;
                const dayName = days[d.getDay()];
                const dayNum = d.getDate();
                const monthName = months[d.getMonth()];
                const year = d.getFullYear();
                const time = p.start_time || '';
                const endTime = p.end_time || '';
                const timeRange = time + (endTime ? ' – ' + endTime : '');

                // Calculate min price for this performance
                var minPrice = null;
                var ticketTypes = self.ticketTypes || [];
                ticketTypes.forEach(function(tt) {
                    var effectivePrice = tt.price;
                    if (p.ticket_overrides && p.ticket_overrides[tt.id]) {
                        effectivePrice = p.ticket_overrides[tt.id].price;
                    }
                    if (effectivePrice > 0 && (minPrice === null || effectivePrice < minPrice)) {
                        minPrice = effectivePrice;
                    }
                });
                var priceHtml = minPrice !== null
                    ? '<div style="font-size:12px;font-weight:600;color:#a5b4fc;margin-top:2px;">de la ' + minPrice.toFixed(0) + ' lei</div>'
                    : '';

                return '<button type="button" class="perf-list-btn" data-perf-id="' + p.id + '" ' +
                    'style="display:flex;align-items:center;gap:12px;padding:10px 14px;border-radius:12px;border:1px solid ' +
                    (isActive ? '#6366f1' : 'rgba(255,255,255,0.12)') + ';background:' +
                    (isActive ? 'rgba(99,102,241,0.15)' : 'rgba(255,255,255,0.04)') +
                    ';text-align:left;width:100%;cursor:pointer;transition:all .2s;">' +
                    '<div style="flex-shrink:0;width:48px;height:48px;border-radius:10px;display:flex;flex-direction:column;align-items:center;justify-content:center;background:' +
                    (isActive ? '#6366f1' : 'rgba(255,255,255,0.08)') + ';color:' + (isActive ? '#fff' : 'rgba(255,255,255,0.5)') + ';">' +
                        '<span style="font-size:18px;font-weight:700;line-height:1;">' + dayNum + '</span>' +
                        '<span style="font-size:10px;text-transform:uppercase;line-height:1;margin-top:2px;">' + monthName + '</span>' +
                    '</div>' +
                    '<div style="flex:1;min-width:0;">' +
                        '<div style="font-size:14px;font-weight:600;color:' + (isActive ? '#e2e8f0' : 'rgba(255,255,255,0.7)') + ';">' + dayName + ', ' + dayNum + ' ' + monthName + ' ' + year + '</div>' +
                        '<div style="font-size:12px;color:rgba(255,255,255,0.45);">' + timeRange + '</div>' +
                    '</div>' +
                    (minPrice !== null ? '<div style="text-align:right;flex-shrink:0;"><div style="font-size:14px;font-weight:700;color:#a5b4fc;">de la ' + minPrice.toFixed(0) + ' lei</div></div>' : '') +
                    (isActive ? '<svg width="20" height="20" viewBox="0 0 20 20" fill="#818cf8" style="flex-shrink:0;"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>' : '') +
                '</button>';
            }).join('') +
            '</div>';

        // Insert BEFORE description
        descEl.parentNode.insertBefore(section, descEl);

        // Bind click handlers
        section.querySelectorAll('.perf-list-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                self.event.selectedPerformanceId = parseInt(btn.dataset.perfId);
                self.renderCountdown();

                // Update header date + Start/Acces to show selected performance
                const perf = self.getSelectedPerformance();
                if (perf) {
                    const pd = new Date(perf.date + 'T' + (perf.start_time || '00:00'));
                    const m = ['Ian', 'Feb', 'Mar', 'Apr', 'Mai', 'Iun', 'Iul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                    const w = ['Duminică', 'Luni', 'Marți', 'Miercuri', 'Joi', 'Vineri', 'Sâmbătă'];
                    document.getElementById(self.elements.eventDay).textContent = pd.getDate();
                    document.getElementById(self.elements.eventMonth).textContent = m[pd.getMonth()];
                    document.getElementById(self.elements.eventWeekday).textContent = w[pd.getDay()];
                    document.getElementById(self.elements.eventDateFull).textContent =
                        pd.getDate() + ' ' + m[pd.getMonth()] + ' ' + pd.getFullYear();

                    // Update Start / Acces
                    document.getElementById(self.elements.eventTime).innerHTML = perf.start_time
                        ? '<span class="text-muted">Start:</span> ' + perf.start_time : '';
                    document.getElementById(self.elements.eventDoors).innerHTML = perf.door_time
                        ? '<span class="text-muted">Acces:</span> ' + perf.door_time : '';
                }

                // Re-render performance list (to update active state)
                self.renderPerformanceList();
                // Re-render ticket types (prices may change)
                self.renderTicketTypes();
            });
        });
    },

    /**
     * Render selected performance info bar in ticket drawer (replaces pills)
     */
    renderPerformanceSelector() {
        const performances = this.event.performances || [];
        if (performances.length <= 1) return '';

        const perf = this.getSelectedPerformance();
        if (!perf) return '';

        const months = ['Ian', 'Feb', 'Mar', 'Apr', 'Mai', 'Iun', 'Iul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        const days = ['Duminică', 'Luni', 'Marți', 'Miercuri', 'Joi', 'Vineri', 'Sâmbătă'];
        const d = new Date(perf.date + 'T' + (perf.start_time || '00:00'));
        const dayName = days[d.getDay()];
        const dayNum = d.getDate();
        const monthName = months[d.getMonth()];
        const year = d.getFullYear();
        const time = perf.start_time || '';
        const endTime = perf.end_time || '';
        const timeRange = time + (endTime ? ' – ' + endTime : '');

        return '<div class="flex items-center justify-between gap-2.5 px-3.5 py-2.5 mb-3 rounded-lg bg-primary/10 border border-primary/20">' +
            '<div class="flex items-center gap-2.5 min-w-0">' +
                '<svg class="w-4 h-4 shrink-0 text-slate-800" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M6 2a1 1 0 00-1 1v1H4a2 2 0 00-2 2v10a2 2 0 002 2h12a2 2 0 002-2V6a2 2 0 00-2-2h-1V3a1 1 0 10-2 0v1H7V3a1 1 0 00-1-1zm0 5a1 1 0 000 2h8a1 1 0 100-2H6z" clip-rule="evenodd"/></svg>' +
                '<div class="min-w-0">' +
                    '<span class="text-sm font-semibold text-primary">' + dayName + ', ' + dayNum + ' ' + monthName + ' ' + year + '</span>' +
                    '<span class="text-sm font-semibold text-slate-800 ml-2">' + timeRange + '</span>' +
                '</div>' +
            '</div>' +
            '<button type="button" onclick="EventPage.showPerformancePicker()" class="flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white transition-colors rounded-lg shrink-0 bg-secondary hover:bg-secondary/90">' +
                '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>' +
                'Schimbă' +
            '</button>' +
        '</div>';
    },

    showPerformancePicker() {
        var isMobile = window.innerWidth < 768;

        if (!isMobile) {
            // Desktop: scroll to perf-list-section
            var section = document.getElementById('perf-list-section');
            if (section) {
                section.scrollIntoView({ behavior: 'smooth', block: 'center' });
                // Brief highlight
                section.style.outline = '2px solid #6366f1';
                section.style.outlineOffset = '4px';
                setTimeout(function() { section.style.outline = ''; section.style.outlineOffset = ''; }, 2000);
            }
            return;
        }

        // Mobile: show modal with performance list
        var self = this;
        var performances = this.event.performances || [];
        var months = ['Ian', 'Feb', 'Mar', 'Apr', 'Mai', 'Iun', 'Iul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        var days = ['Dum', 'Lun', 'Mar', 'Mie', 'Joi', 'Vin', 'Sâm'];

        var listHtml = performances.map(function(p) {
            var d = new Date(p.date + 'T' + (p.start_time || '00:00'));
            var isActive = p.id === self.event.selectedPerformanceId;
            var dayName = days[d.getDay()];
            var dayNum = d.getDate();
            var monthName = months[d.getMonth()];
            var time = p.start_time || '';
            var endTime = p.end_time ? ' – ' + p.end_time : '';

            return '<button type="button" data-perf-modal-id="' + p.id + '" ' +
                'class="flex items-center gap-3 w-full px-4 py-3 text-left rounded-xl border transition-colors ' +
                (isActive ? 'border-primary bg-primary/10' : 'border-border bg-white hover:bg-gray-50') + '">' +
                '<div class="flex flex-col items-center justify-center w-12 h-12 rounded-lg shrink-0 ' +
                (isActive ? 'bg-primary text-white' : 'bg-gray-100 text-secondary') + '">' +
                    '<span class="text-lg font-bold leading-none">' + dayNum + '</span>' +
                    '<span class="text-[10px] font-semibold uppercase">' + monthName + '</span>' +
                '</div>' +
                '<div class="flex-1 min-w-0">' +
                    '<div class="text-sm font-semibold text-secondary">' + dayName + ', ' + dayNum + ' ' + monthName + '</div>' +
                    '<div class="text-xs text-muted">' + time + endTime + '</div>' +
                '</div>' +
                (isActive ? '<svg class="w-5 h-5 text-primary shrink-0" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>' : '') +
            '</button>';
        }).join('');

        // Create modal
        var modal = document.createElement('div');
        // Hide ticket drawer while picking performance
        var ticketDrawer = document.getElementById('ticketDrawer');
        var ticketBackdrop = document.getElementById('ticketDrawerBackdrop');
        if (ticketDrawer) ticketDrawer.style.visibility = 'hidden';
        if (ticketBackdrop) ticketBackdrop.style.visibility = 'hidden';

        modal.id = 'perf-picker-modal';
        modal.className = 'fixed inset-0 z-[1100] flex items-end justify-center';

        var closeAndRestore = function() {
            document.getElementById('perf-picker-modal')?.remove();
            // Restore ticket drawer and re-sync its content
            if (ticketDrawer) ticketDrawer.style.visibility = 'visible';
            if (ticketBackdrop) ticketBackdrop.style.visibility = 'visible';
            if (typeof syncDrawerContent === 'function') syncDrawerContent();
        };

        modal.innerHTML =
            '<div class="absolute inset-0 bg-black/50" onclick="document.getElementById(\'perf-picker-modal\')?.remove();var td=document.getElementById(\'ticketDrawer\');var tb=document.getElementById(\'ticketDrawerBackdrop\');if(td)td.style.visibility=\'visible\';if(tb)tb.style.visibility=\'visible\';"></div>' +
            '<div class="relative w-full max-h-[80vh] bg-white rounded-t-2xl shadow-xl overflow-hidden">' +
                '<div class="flex items-center justify-between px-5 py-4 border-b border-border">' +
                    '<h3 class="text-base font-bold text-secondary">Selectează reprezentația</h3>' +
                    '<button type="button" id="perf-picker-close-btn" class="p-1 rounded-lg text-muted hover:bg-gray-100">' +
                        '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>' +
                    '</button>' +
                '</div>' +
                '<div class="p-4 space-y-2 overflow-y-auto max-h-[65vh]">' + listHtml + '</div>' +
            '</div>';

        document.body.appendChild(modal);

        // Close button handler
        document.getElementById('perf-picker-close-btn').addEventListener('click', closeAndRestore);

        // Bind click handlers
        modal.querySelectorAll('[data-perf-modal-id]').forEach(function(btn) {
            btn.addEventListener('click', function() {
                self.event.selectedPerformanceId = parseInt(btn.dataset.perfModalId);
                self.renderCountdown();
                self.renderTicketTypes();
                // Also update perf-list-section if exists
                var perfSection = document.getElementById('perf-list-section');
                if (perfSection) {
                    perfSection.querySelectorAll('.perf-list-btn').forEach(function(b) {
                        var bId = parseInt(b.dataset.perfId);
                        var isNowActive = bId === self.event.selectedPerformanceId;
                        b.style.borderColor = isNowActive ? '#6366f1' : 'rgba(255,255,255,0.12)';
                        b.style.background = isNowActive ? 'rgba(99,102,241,0.15)' : 'rgba(255,255,255,0.04)';
                    });
                }
                closeAndRestore();
            });
        });
    },

    renderTicketTypes() {
        const container = document.getElementById(this.elements.ticketTypes);
        var self = this;
        var targetPrice = this.event.target_price ? parseFloat(this.event.target_price) : null;

        // Check if event is cancelled, postponed, or sold out - disable all ticket purchasing.
        // Postponed events: a "postponement" only blocks sales when the new
        // date isn't determined yet (or has already passed). When the
        // organizer has set a future postponed_date, the event is just
        // rescheduled — tickets must remain on sale, otherwise customers
        // can't buy for the new date. The orange "Eveniment amânat din data
        // de X" banner above the title already conveys the context.
        var eventIsCancelled = this.event.is_cancelled || false;
        var eventIsPostponed = this.event.is_postponed || false;
        if (eventIsPostponed && this.event.postponed_date) {
            var _pd = new Date(this.event.postponed_date);
            if (!isNaN(_pd.getTime()) && _pd >= new Date()) {
                eventIsPostponed = false;
            }
        }
        var eventIsSoldOut = this.event.is_sold_out || false;
        // "Doar la intrare" — treated as a global disabler for ALL online
        // ticket types so admin doesn't have to manually zero out each stock
        // when sales move to the door. POS rows are already API-filtered out
        // before they reach this.ticketTypes, so this safely covers the
        // remaining online types regardless of their `available` value.
        var eventIsDoorSalesOnly = this.event.door_sales_only || false;
        var eventDisabled = eventIsCancelled || eventIsPostponed || eventIsSoldOut || eventIsDoorSalesOnly;
        // nu se mai vând bilete: fără „Selectează cel puțin un bilet”
        var emptyCartEl = document.getElementById(this.elements.emptyCart);
        if (emptyCartEl && this.purchaseBlockedLabel()) emptyCartEl.classList.add('hidden');

        // Render performance selector pills for multi-day events
        var perfSelectorHtml = this.renderPerformanceSelector();

        var isGrouped = self.event.enable_ticket_groups;
        var ticketCards = this.ticketTypes.map(function(tt) {
            var ttInGroup = isGrouped && tt.ticket_group;
            if (!(tt.id in self.quantities)) self.quantities[tt.id] = 0;
            // Force all tickets as unavailable if event is disabled (cancelled/postponed/sold out)
            const isSoldOut = eventDisabled || tt.is_sold_out || tt.available <= 0;

            // Get effective price (with performance override if applicable)
            var displayPrice = self.getEffectivePrice(tt);
            // Free companion ticket unlocked by a flyer code: shown as
            // "Gratuit", never with a discount badge or fee tooltip.
            var isFreeWithCode = !!tt.is_free_with_code;

            // Determine discount: use target_price if available and greater than displayPrice
            // Otherwise fall back to original_price from ticket type
            var hasTargetDiscount = !isFreeWithCode && targetPrice && displayPrice < targetPrice;
            var hasTicketDiscount = !isFreeWithCode && tt.original_price && tt.original_price > tt.price;

            var hasDiscount = false;
            var discountPercent = 0;
            var crossedOutPrice = null;

            if (hasTargetDiscount) {
                // Use target_price as the reference price
                hasDiscount = true;
                crossedOutPrice = targetPrice;
                discountPercent = Math.round((1 - displayPrice / targetPrice) * 100);
            } else if (hasTicketDiscount) {
                // Fall back to original_price from ticket type (base price)
                hasDiscount = true;
                crossedOutPrice = tt.original_price;
                discountPercent = Math.round((1 - displayPrice / crossedOutPrice) * 100);
            }

            console.log('[EventPage] Rendering ticket:', tt.name,
                'displayPrice:', displayPrice.toFixed(2),
                'targetPrice:', targetPrice,
                'hasTargetDiscount:', hasTargetDiscount,
                'hasTicketDiscount:', hasTicketDiscount,
                'crossedOutPrice:', crossedOutPrice,
                'discountPercent:', discountPercent + '%');

            // Availability display - different messages for event-level vs ticket-level status
            let availabilityHtml = '';
            if (eventIsCancelled) {
                availabilityHtml = '<span class="text-xs font-semibold text-red-500">Eveniment anulat</span>';
            } else if (eventIsPostponed) {
                availabilityHtml = '<span class="text-xs font-semibold text-orange-500">Eveniment amânat</span>';
            } else if (eventIsSoldOut) {
                availabilityHtml = '<span class="text-xs font-semibold text-gray-500">Sold Out</span>';
            } else if (eventIsDoorSalesOnly) {
                availabilityHtml = '<span class="text-xs font-semibold text-amber-600">Doar la intrare</span>';
            } else if (isSoldOut) {
                availabilityHtml = '<span class="text-xs font-semibold text-gray-400">Indisponibil</span>';
            // } else if (tt.available <= 1) {
            //     availabilityHtml = '<span class="text-xs font-semibold text-primary">🔥 Ultimul bilet</span>';
            // } else if (tt.available <= 5) {
            //     availabilityHtml = '<span class="text-xs font-semibold text-primary">🔥 Ultimele ' + tt.available + ' disponibile</span>';
            // } else if (tt.available <= 20) {
            //     availabilityHtml = '<span class="text-xs font-semibold text-primary">🔥 Doar ' + tt.available + ' disponibile</span>';
            // } else if (tt.available < 40) {
            //     availabilityHtml = '<span class="text-xs font-semibold text-success">⚡ ' + tt.available + ' disponibile</span>';
            } else {
                availabilityHtml = '<span class="text-xs font-semibold text-success"></span>';
            }

            // Calculate commission for tooltip using per-ticket commission
            var ticketComm = self.calculateTicketCommission(tt, displayPrice);
            var basePrice, commissionAmount, totalPrice;
            var commissionLabel = '';

            if (ticketComm.type === 'fixed') {
                commissionLabel = (ticketComm.fixed || 0).toFixed(2) + ' lei';
            } else if (ticketComm.type === 'both') {
                commissionLabel = ticketComm.rate + '% + ' + (ticketComm.fixed || 0).toFixed(2) + ' lei';
            } else {
                commissionLabel = ticketComm.rate + '%';
            }
            if (ticketComm.floor_applied) {
                commissionLabel = 'minim ' + ticketComm.floor.toFixed(2) + ' lei';
            }

            if (ticketComm.mode === 'included') {
                // Commission is included - calculate base price from effective display price
                if (ticketComm.floor_applied) {
                    basePrice = displayPrice - ticketComm.amount;
                } else if (ticketComm.type === 'fixed') {
                    basePrice = displayPrice - ticketComm.fixed;
                } else if (ticketComm.type === 'both') {
                    basePrice = (displayPrice - ticketComm.fixed) / (1 + ticketComm.rate / 100);
                } else {
                    basePrice = displayPrice / (1 + ticketComm.rate / 100);
                }
                commissionAmount = displayPrice - basePrice;
                totalPrice = displayPrice;
            } else {
                // Commission added on top, plus the marketplace VAT on it
                basePrice = displayPrice;
                commissionAmount = ticketComm.amount;
                totalPrice = displayPrice + commissionAmount;
            }
            var commissionVat = (ticketComm.mode !== 'included' && typeof AmbiletCart !== 'undefined' && AmbiletCart.lineCommissionVat)
                ? AmbiletCart.lineCommissionVat(commissionAmount)
                : 0;
            totalPrice += commissionVat;

            // Tooltip HTML - show commission as "Taxe procesare"
            var tooltipHtml = '<p class="mb-2 text-sm font-semibold">Detalii pret bilet:</p><div class="space-y-1 text-xs">';
            if (ticketComm.mode === 'included') {
                tooltipHtml += '<div class="flex justify-between"><span class="text-white/90">Pret bilet:</span><span>' + basePrice.toFixed(2) + ' lei</span></div>' +
                    '<div class="flex justify-between"><span class="text-white/90">Taxe procesare (' + commissionLabel + '):</span><span>' + commissionAmount.toFixed(2) + ' lei</span></div>' +
                    '<div class="flex justify-between pt-1 mt-1 border-t border-white/20"><span class="font-semibold">Total:</span><span class="font-semibold">' + totalPrice.toFixed(2) + ' lei</span></div>';
            } else {
                tooltipHtml += '<div class="flex justify-between"><span class="text-white/90">Pret bilet:</span><span>' + displayPrice.toFixed(2) + ' lei</span></div>' +
                    '<div class="flex justify-between"><span class="text-white/90">Taxe procesare (' + commissionLabel + '):</span><span>+' + commissionAmount.toFixed(2) + ' lei</span></div>' +
                    (commissionVat > 0 ? '<div class="flex justify-between"><span class="text-white/90">TVA taxe procesare (' + AmbiletCart.getVatRate() + '%):</span><span>+' + commissionVat.toFixed(2) + ' lei</span></div>' : '') +
                    '<div class="flex justify-between pt-1 mt-1 border-t border-white/20"><span class="font-semibold">Total la plata:</span><span class="font-semibold">' + totalPrice.toFixed(2) + ' lei</span></div>';
            }
            tooltipHtml += '</div>';

            // Card classes
            var roundedClass = ttInGroup ? '' : 'rounded-lg';
            var cardClasses = isSoldOut
                ? 'relative z-10 p-2 pl-4 border ticket-card border-gray-200 ' + roundedClass + ' bg-gray-100 cursor-default'
                : 'bg-white relative z-10 p-2 pl-4 border cursor-pointer ticket-card border-border ' + roundedClass + ' hover:z-20 group';
            var titleClasses = isSoldOut ? 'text-gray-400' : 'text-secondary';
            var priceClasses = isSoldOut ? 'text-gray-400 line-through' : 'text-slate-700';
            var descClasses = isSoldOut ? 'text-gray-400' : 'text-muted';

            // Controls HTML - different messages based on event status
            var controlsHtml = '';
            var hasSeating = tt.has_seating && self.seatingLayout;
            var currentQty = self.quantities[tt.id] || 0;
            var selectedCount = self.selectedSeats[tt.id]?.length || 0;

            if (eventIsCancelled) {
                controlsHtml = '<span class="text-sm font-medium text-red-400">Indisponibil</span>';
            } else if (eventIsPostponed) {
                controlsHtml = '<span class="text-sm font-medium text-orange-400">În așteptare</span>';
            } else if (eventIsSoldOut) {
                controlsHtml = '<span class="text-sm font-medium text-gray-500">Sold Out</span>';
            } else if (isSoldOut) {
                controlsHtml = '<span class="text-sm font-medium text-gray-400">Epuizat</span>';
            } else if (hasSeating) {
                // For seated ticket types quantity is driven by the seat
                // picker — exposing +/- here lets users bump qty past their
                // actual seat picks and silently produce ghost tickets at
                // checkout. The "Alege locurile" / "X locuri selectate"
                // button below is the single source of truth.
                var seatedBtnLabel;
                if (selectedCount > 0) {
                    seatedBtnLabel = selectedCount + ' loc' + (selectedCount > 1 ? 'uri' : '') + ' selectat' + (selectedCount > 1 ? 'e' : '');
                } else {
                    seatedBtnLabel = 'Alege locurile pe hartă';
                }
                controlsHtml = '<div class="flex items-center gap-2">' +
                    '<button onclick="EventPage.openSeatSelection(\'' + tt.id + '\')" class="flex items-center gap-2 px-3 py-2 text-xs font-semibold transition-colors rounded-lg ' +
                    (selectedCount > 0 ? 'bg-green-500 text-white' : 'bg-accent text-white hover:bg-accent/80') + '" aria-label="Select seat(s)">' +
                    '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>' +
                    seatedBtnLabel +
                    '</button>' +
                '</div>';
            } else {
                if (currentQty === 0) {
                    controlsHtml = '<div class="flex items-center gap-2">' +
                        '<button onclick="EventPage.updateQuantity(\'' + tt.id + '\', 1)" class="flex items-center gap-2 px-3 py-2 text-xs font-semibold transition-colors rounded-lg bg-primary text-white hover:bg-primary/80" aria-label="Add to cart">' +
                            '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>' +
                            'Adaugă în coș' +
                        '</button>';
                } else {
                // Quantity controls (always show for available tickets)
                controlsHtml = '<div class="flex items-center gap-2">' +
                    '<button onclick="EventPage.updateQuantity(\'' + tt.id + '\', -1)" class="flex items-center justify-center w-8 h-8 font-bold transition-all duration-150 ease-in-out rounded-md bg-surface hover:bg-primary border border-slate-200 hover:text-white group-hover:bg-primary/50 group-hover:text-white group-hover:w-6  group-hover:h-6  group-hover:border-none group-hover:rounded"  aria-label="Decrease quantity">' +
                        '<span class="group-hover:opacity-100 group-hover:block hidden opacity-0 transition-all duration-200 ease-in-out">' +
                            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="w-4 h-6">' +
                                '<path fill-rule="evenodd" d="M4.25 12a.75.75 0 0 1 .75-.75h14a.75.75 0 0 1 0 1.5H5a.75.75 0 0 1-.75-.75Z" clip-rule="evenodd"></path>' +
                            '</svg>' +
                        '</span>' +
                        '<span class="group-hover:opacity-0 group-hover:hidden block opacity-100 transition-all duration-100 ease-in-out">-</span>' +
                    '</button>' +
                    '<span id="qty-' + tt.id + '" class="w-8 font-bold text-center text-primary text-xl flex items-center gap-x-1 justify-center">' + currentQty + '<b class="text-sm text-slate-700">x</b></span>' +
                    '<button onclick="EventPage.updateQuantity(\'' + tt.id + '\', 1)" class="btn-qty-add flex items-center justify-center w-8 h-8 font-bold transition-all duration-150 ease-in-out rounded-md bg-surface border border-slate-200 group-hover:text-white group-hover:w-8 group-hover:h-8 group-hover:border-none group-hover:rounded"  aria-label="Increase quantity">' +
                        '<span class="group-hover:opacity-100 group-hover:block hidden opacity-0 transition-all duration-150 ease-in-out">' +
                            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="w-5 h-5">' +
                                '<path fill-rule="evenodd" d="M19.916 4.626a.75.75 0 0 1 .208 1.04l-9 13.5a.75.75 0 0 1-1.154.114l-6-6a.75.75 0 0 1 1.06-1.06l5.353 5.353 8.493-12.74a.75.75 0 0 1 1.04-.207Z" clip-rule="evenodd"></path>' +
                            '</svg>' + 
                        '</span>' +
                        '<span class="group-hover:opacity-0 group-hover:hidden block opacity-100 transition-all duration-150 ease-in-out">+</span>' +
                    '</button>';
                }

                // Add "Alege locul/locurile" button for seating tickets when quantity > 0
                if (hasSeating && currentQty > 0) {
                    var btnLabel = currentQty === 1 ? 'Alege locul' : 'Alege locurile';
                    if (selectedCount > 0) {
                        btnLabel = selectedCount + ' loc' + (selectedCount > 1 ? 'uri' : '') + ' selectat' + (selectedCount > 1 ? 'e' : '');
                    }
                    controlsHtml += '<button onclick="EventPage.openSeatSelection(\'' + tt.id + '\')" class="flex items-center gap-2 px-3 py-2 ml-2 text-xs font-semibold transition-colors rounded-lg ' +
                        (selectedCount > 0 ? 'bg-green-500 text-white' : 'bg-accent text-white hover:bg-accent/80') + '" aria-label="Select seat(s)">' +
                        '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>' +
                        btnLabel +
                    '</button>';
                }

                controlsHtml += '</div>';
            }

            // Render perks list if available
            var perksHtml = '';
            if (self.event.enable_ticket_perks && tt.perks && tt.perks.length > 0) {
                perksHtml = '<ul class="mt-2 space-y-1">' +
                    tt.perks.map(function(perk) {
                        var perkText = typeof perk === 'string' ? perk : (perk.text || perk);
                        return '<li class="flex items-start gap-1.5 text-xs text-muted">' +
                            '<svg class="w-3.5 h-3.5 mt-0.5 text-green-500 shrink-0" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>' +
                            '<span>' + self.escapeHtml(perkText) + '</span>' +
                        '</li>';
                    }).join('') +
                '</ul>';
            }

            // "Cumperi X primești Y gratis" note on the card
            var offerNoteHtml = '';
            if (tt.offer && !isSoldOut) {
                var offerBuy = Number(tt.offer.buy), offerGet = Number(tt.offer.get);
                offerNoteHtml = '<p class="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-primary">' +
                        (typeof ambIcon === 'function' ? ambIcon('gift', 'w-3.5 h-3.5') : '') +
                        'Ofertă: cumperi ' + offerBuy + ', primești ' + offerGet + ' gratis' +
                    '</p>' +
                    '<p class="text-xs text-muted">' + (hasSeating
                        ? 'Alege ' + (offerBuy + offerGet) + ' locuri pe hartă: ' + (offerGet === 1 ? 'ultimul e gratuit' : 'ultimele ' + offerGet + ' sunt gratuite') + '.'
                        : 'Biletele gratuite se adaugă automat la comandă, ca invitații.') +
                    '</p>';
            }

            return {group: tt.ticket_group || null, html: '<div class="' + cardClasses + '" data-ticket="' + tt.id + '" data-price="' + displayPrice + '">' +
                '<div class="flex items-center justify-between align-stretch">' +
                    '<div class="relative tooltip-trigger">' +
                        '<h3 class="flex items-center font-bold gap-x-2 ' + titleClasses + ' cursor-help border-muted leading-5">' + tt.name +
                            (hasDiscount && !isSoldOut ? '<span class="discount-badge text-white text-[10px] font-bold py-1 px-2 rounded-full">-' + discountPercent + '%</span>' : '') +
                        '</h3>' +
                        '<p class="text-sm ' + descClasses + '">' + (tt.description || '') + '</p>' +
                        perksHtml +
                        offerNoteHtml +
                        availabilityHtml +
                        ((isSoldOut || isFreeWithCode) ? '' : '<div class="absolute left-0 z-10 w-64 p-4 mt-2 text-white shadow-xl tooltip top-full bg-secondary rounded-xl">' + tooltipHtml + '</div>') +
                    '</div>' +
                    '<div class="text-right relative min-w-[130px] flex flex-col justify-between">' +
                        '<div class="">' +
                            (hasDiscount && !isSoldOut ? '<span class="bg-slate-700 p-1 px-3 rounded-md absolute -right-4 -top-6 line-through font-bold text-xs text-white">' + crossedOutPrice.toFixed(0) + ' lei</span>' : '') +
                            '<span class="block text-xl font-bold ' + priceClasses + '"' + (isFreeWithCode && !isSoldOut ? ' style="color:#059669;"' : '') + '>' + (isFreeWithCode ? 'Gratuit' : displayPrice.toFixed(2) + ' lei') + '</span>' +
                        '</div>' +
                        controlsHtml +
                    '</div>' +
                '</div>' +
            '</div>'};
        });

        // Group ticket types if enabled
        var ticketCardsHtml;
        if (self.event.enable_ticket_groups) {
            var groupOrder = [];
            var groups = {};
            var ungrouped = [];
            ticketCards.forEach(function(card) {
                if (card.group) {
                    if (!groups[card.group]) {
                        groups[card.group] = [];
                        groupOrder.push(card.group);
                    }
                    groups[card.group].push(card.html);
                } else {
                    ungrouped.push(card.html);
                }
            });

            ticketCardsHtml = '';
            groupOrder.forEach(function(gName, gIdx) {
                var groupCards = groups[gName];
                var groupId = 'ticket-group-' + gIdx;
                var isFirst = gIdx === 0;
                var hiddenClass = isFirst ? '' : ' hidden';
                var chevronRotated = isFirst ? ' rotate-180' : '';
                // Button corners: fully rounded when the group is closed, only
                // the top rounded when open (content sits flush below it).
                var roundedClass = isFirst ? 'rounded-t-2xl' : 'rounded-2xl';
                var scrollStyle = (isFirst && groupCards.length > 5)
                    ? ' style="max-height:350px;overflow-y:auto;overflow-x:hidden;"'
                    : '';

                ticketCardsHtml += '<div class="mb-4 border rounded-2xl border-border">' +
                    '<button type="button" data-ticket-group-btn data-group-id="' + groupId + '" ' +
                        'class="flex items-center justify-between w-full px-5 py-3 text-left transition-colors bg-primary hover:bg-primary/80 ' + roundedClass + '">' +
                        '<span class="text-sm font-bold text-white">' + self.escapeHtml(gName) + ' <span class="text-xs font-normal text-white/80">(' + groupCards.length + ')</span></span>' +
                        '<svg class="w-5 h-5 transition-transform chevron-icon' + chevronRotated + ' text-white/80" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>' +
                    '</button>' +
                    '<div id="' + groupId + '" class="ticket-group-content' + hiddenClass + '"' + scrollStyle + '>' +
                        groupCards.join('') +
                    '</div>' +
                '</div>';
            });

            if (ungrouped.length > 0) {
                ticketCardsHtml += ungrouped.join('');
            }
        } else {
            ticketCardsHtml = ticketCards.map(function(c) { return c.html; }).join('');
        }

        // "Doar la intrare" — banner under the ticket-types list explaining
        // that online sales are closed and the door is open. Rendered below
        // (not above) so the disabled ticket cards stay visible as context,
        // matching the admin's mental model of "I see what's on sale but
        // can't buy it online".
        var doorSalesBanner = '';
        if (eventIsDoorSalesOnly && !eventIsCancelled && !eventIsPostponed) {
            doorSalesBanner =
                '<div class="mt-4 p-4 rounded-xl border border-amber-200 bg-amber-50 flex items-start gap-3">' +
                    '<svg class="flex-shrink-0 w-5 h-5 mt-0.5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">' +
                        '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>' +
                    '</svg>' +
                    '<div>' +
                        '<p class="text-sm font-semibold text-amber-900">Biletele online s-au epuizat</p>' +
                        '<p class="mt-1 text-sm text-amber-800">Mai există bilete disponibile doar la acces, la intrarea în eveniment.</p>' +
                    '</div>' +
                '</div>';
        }

        // "Bilet gratuit cu cod" — flyer-code field (and, once applied, the
        // free-ticket count picker) above the ticket cards, i.e. before any
        // seat selection. Empty string for every event without the feature.
        var freeCodeHtml = (!eventDisabled && self.event.has_free_code_tickets) ? self.renderFreeCodeBlock('list') : '';

        container.innerHTML = perfSelectorHtml + freeCodeHtml + ticketCardsHtml + doorSalesBanner;

        // Bind performance pill click handlers
        container.querySelectorAll('.perf-pill').forEach(function(btn) {
            btn.addEventListener('click', function() {
                self.event.selectedPerformanceId = parseInt(btn.dataset.perfId);
                self.renderCountdown();
                self.renderTicketTypes(); // Re-render with new prices
            });
        });

        // Exclusive-open ticket group accordions: clicking a header closes
        // all other groups and toggles this one. First group starts open (set
        // via markup). Header click on the already-open group closes it.
        container.querySelectorAll('[data-ticket-group-btn]').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var target = document.getElementById(btn.dataset.groupId);
                if (!target) return;
                var wasHidden = target.classList.contains('hidden');
                container.querySelectorAll('.ticket-group-content').forEach(function(el) {
                    el.classList.add('hidden');
                });
                container.querySelectorAll('[data-ticket-group-btn] .chevron-icon').forEach(function(icon) {
                    icon.classList.remove('rotate-180');
                });
                // Reset every header to fully-rounded (all groups now closed).
                container.querySelectorAll('[data-ticket-group-btn]').forEach(function(b) {
                    b.classList.remove('rounded-t-2xl');
                    b.classList.add('rounded-2xl');
                });
                if (wasHidden) {
                    target.classList.remove('hidden');
                    var chevron = btn.querySelector('.chevron-icon');
                    if (chevron) chevron.classList.add('rotate-180');
                    btn.classList.remove('rounded-2xl');
                    btn.classList.add('rounded-t-2xl');
                }
            });
        });
    },

    /**
     * Update ticket quantity
     */
    updateQuantity(ticketId, delta) {
        const tt = this.ticketTypes.find(function(t) { return String(t.id) === String(ticketId); });
        if (!tt) return;

        const currentQty = this.quantities[ticketId] || 0;
        const multiplier = tt.multiplier || 1;
        // Apply multiplier: delta is +1 or -1, actual step = multiplier
        const step = delta * multiplier;
        let newQty = currentQty + step;
        const minPerOrder = tt.min_per_order || 1;
        const maxPerOrder = Math.min(tt.max_per_order || 10, tt.available);

        // Handle min/max per order limits
        if (delta > 0) {
            // Increasing - check max limit
            if (newQty > maxPerOrder) {
                if (currentQty < maxPerOrder) {
                    newQty = maxPerOrder; // Clamp to max
                } else {
                    if (typeof AmbiletNotifications !== 'undefined') {
                        AmbiletNotifications.warning('Maxim ' + maxPerOrder + ' bilete de acest tip per comandă');
                    }
                    return;
                }
            }
            // If going from 0, jump to at least min_per_order (but respect multiplier)
            if (currentQty === 0 && newQty < minPerOrder) {
                newQty = Math.max(minPerOrder, multiplier);
            }
        } else if (delta < 0) {
            // Decreasing - if would go below min but not to 0, drop to 0
            if (newQty > 0 && newQty < minPerOrder) {
                newQty = 0; // Allow removing completely
            }
            if (newQty < 0) {
                newQty = 0;
            }
        }

        // Final check for available stock
        if (newQty > tt.available) {
            newQty = tt.available;
        }

        if (newQty !== currentQty) {
            this.quantities[ticketId] = newQty;

            // If transitioning to/from 0, re-render to swap between "Adaugă" button and qty controls.
            // Free-with-code types always re-render so the count picker stays in sync.
            if (currentQty === 0 || newQty === 0 || tt.is_free_with_code) {
                this.renderTicketTypes();
            } else {
                const qtyEl = document.getElementById('qty-' + ticketId);
                if (qtyEl) qtyEl.innerHTML = newQty + '<b class="text-sm text-slate-700">x</b>';
            }

            const card = document.querySelector('[data-ticket="' + ticketId + '"]');
            if (card) card.classList.toggle('selected', newQty > 0);

            this.updateCart();
        }
    },

    /**
     * Update cart summary
     */
    updateCart() {
        const totalTickets = Object.values(this.quantities).reduce(function(a, b) { return a + b; }, 0);
        let baseSubtotal = 0;  // Subtotal without commission
        let totalCommission = 0;  // Total commission amount
        let totalCommissionVat = 0;  // Marketplace VAT on the on-top commission
        var self = this;
        var ticketBreakdown = [];  // For showing individual ticket lines

        for (var ticketId in this.quantities) {
            var qty = this.quantities[ticketId];
            if (qty <= 0) continue;

            var tt = this.ticketTypes.find(function(t) { return String(t.id) === String(ticketId); });
            if (tt) {
                var ticketBasePrice = self.getEffectivePrice(tt);
                // Calculate per-ticket commission
                var ticketComm = self.calculateTicketCommission(tt, ticketBasePrice);
                var ticketCommission = 0;

                // Only add commission if it's "added_on_top" mode
                if (ticketComm.mode === 'added_on_top') {
                    ticketCommission = ticketComm.amount;
                }

                // "Cumperi X primești Y gratis": same split as the cart/checkout.
                var offerLine = {
                    quantity: qty,
                    ticketType: { name: tt.name, offer: tt.offer || null },
                    seat_uids: (self.selectedSeats[ticketId] || []).map(function(s) { return s.seat_uid; })
                };
                var hasCartHelpers = typeof AmbiletCart !== 'undefined' && AmbiletCart.paidQuantity;
                var paidQty = (tt.offer && hasCartHelpers) ? AmbiletCart.paidQuantity(offerLine) : qty;
                var freeQty = (tt.offer && hasCartHelpers) ? AmbiletCart.freeQuantity(offerLine) : 0;

                baseSubtotal += paidQty * ticketBasePrice;
                totalCommission += paidQty * ticketCommission;
                if (typeof AmbiletCart !== 'undefined' && AmbiletCart.lineCommissionVat) {
                    totalCommissionVat += AmbiletCart.lineCommissionVat(paidQty * ticketCommission);
                }

                ticketBreakdown.push({
                    name: tt.name,
                    isFreeWithCode: !!tt.is_free_with_code,
                    qty: paidQty,
                    basePrice: ticketBasePrice,
                    lineTotal: paidQty * ticketBasePrice,
                    commission: ticketComm
                });
                if (freeQty > 0) {
                    ticketBreakdown.push({
                        name: AmbiletCart.offerFreeLabel(offerLine),
                        isFreeWithCode: true,
                        qty: freeQty,
                        basePrice: 0,
                        lineTotal: 0,
                        commission: null
                    });
                }
            }
        }

        // Calculate final total (subtotal = base price + commission if on top)
        const subtotalWithCommission = baseSubtotal + totalCommission;
        totalCommissionVat = Math.round(totalCommissionVat * 100) / 100;
        const total = subtotalWithCommission + totalCommissionVat;
        const points = Math.floor(total / 10);

        this.updateHeaderCart();

        const cartSummary = document.getElementById(this.elements.cartSummary);
        const emptyCart = document.getElementById(this.elements.emptyCart);

        if (totalTickets > 0) {
            cartSummary.classList.remove('hidden');
            emptyCart.classList.add('hidden');

            // Show total with commission as Subtotal
            document.getElementById(this.elements.subtotal).textContent = subtotalWithCommission.toFixed(2) + ' lei';

            // Render breakdown in taxes container
            var taxesContainer = document.getElementById(this.elements.taxesContainer);
            if (taxesContainer) {
                var breakdownHtml = '';

                // Show each ticket type with base price
                ticketBreakdown.forEach(function(item) {
                    breakdownHtml += '<div class="flex justify-between text-sm">' +
                        '<span class="text-muted">' + item.qty + 'x ' + item.name + '</span>' +
                        '<span class="font-medium">' + (item.isFreeWithCode ? 'Gratuit' : item.lineTotal.toFixed(2) + ' lei') + '</span>' +
                    '</div>';
                });

                // Show commission as "Taxe procesare" only if on top and has value
                if (totalCommission > 0) {
                    breakdownHtml += '<div class="flex justify-between text-sm pt-2 mt-2 border-t border-border">' +
                        '<span class="text-muted">Taxe procesare</span>' +
                        '<span class="font-medium">' + totalCommission.toFixed(2) + ' lei</span>' +
                    '</div>';
                }
                if (totalCommissionVat > 0) {
                    breakdownHtml += '<div class="flex justify-between text-sm">' +
                        '<span class="text-muted">TVA taxe procesare (' + AmbiletCart.getVatRate() + '%)</span>' +
                        '<span class="font-medium">' + totalCommissionVat.toFixed(2) + ' lei</span>' +
                    '</div>';
                }

                taxesContainer.innerHTML = breakdownHtml;
            }

            document.getElementById(this.elements.totalPrice).textContent = total.toFixed(2) + ' lei';

            const pointsEl = document.getElementById(this.elements.pointsEarned);
            pointsEl.innerHTML = points + ' puncte';
            pointsEl.classList.remove('points-counter');
            requestAnimationFrame(function() {
                requestAnimationFrame(function() {
                    pointsEl.classList.add('points-counter');
                });
            });

            // Update checkout button based on seating status
            this.updateCheckoutButton();
        } else {
            cartSummary.classList.add('hidden');
            // fără „Selectează cel puțin un bilet” când nu se mai vând bilete
            emptyCart.classList.toggle('hidden', !!this.purchaseBlockedLabel());
        }
    },

    /**
     * Check if there are seating tickets that need seat selection
     */
    getSeatingTicketsNeedingSelection() {
        var self = this;
        var needingSelection = [];

        for (var ticketId in this.quantities) {
            var qty = this.quantities[ticketId];
            if (qty <= 0) continue;

            var tt = this.ticketTypes.find(function(t) { return String(t.id) === String(ticketId); });
            if (tt && tt.has_seating && this.seatingLayout) {
                var selectedCount = (this.selectedSeats[ticketId] || []).length;
                if (selectedCount < qty) {
                    needingSelection.push({
                        ticketType: tt,
                        required: qty,
                        selected: selectedCount
                    });
                }
            }
        }

        return needingSelection;
    },

    /**
     * Update checkout button text and icon based on state
     */
    updateCheckoutButton() {
        var btnText = document.getElementById('checkoutBtnText');
        var btnIcon = document.getElementById('checkoutBtnIcon');
        if (!btnText) return;

        var needingSelection = this.getSeatingTicketsNeedingSelection();

        if (needingSelection.length > 0) {
            // Need to select seats
            var totalNeeded = needingSelection.reduce(function(sum, item) { return sum + (item.required - item.selected); }, 0);
            btnText.textContent = totalNeeded === 1 ? 'Alege locul' : 'Alege locurile';
            if (btnIcon) {
                btnIcon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>';
            }
        } else {
            // Ready to checkout
            btnText.textContent = 'Cumpără bilete';
            if (btnIcon) {
                btnIcon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/>';
            }
        }
    },

    /**
     * Handle checkout button click
     */
    handleCheckout() {
        var self = this;

        // Hard gate: block checkout entirely on a non-purchasable event.
        var blocked = this.purchaseBlockedLabel();
        if (blocked) {
            this.flashNotice(blocked === 'Sold Out'
                ? 'Toate biletele au fost vândute (Sold Out).'
                : 'Biletele nu mai sunt disponibile pentru acest eveniment.');
            return;
        }

        var needingSelection = this.getSeatingTicketsNeedingSelection();

        if (needingSelection.length > 0) {
            // Open seat selection for the first ticket type that needs it
            this.openSeatSelection(needingSelection[0].ticketType.id);
            return;
        }

        // If any selected seats exist, we MUST route through the seated flow.
        // Plain addToCart() doesn't preserve the seats array and would just
        // bump the existing item's quantity, leaving the cart without seat
        // info (the bug behind the 3-paid-0-seats incident).
        var hasSelectedSeats = Object.keys(this.selectedSeats || {}).some(function(ttId) {
            return Array.isArray(self.selectedSeats[ttId]) && self.selectedSeats[ttId].length > 0;
        });

        // "Bilet gratuit cu cod": free companion tickets need a paid ticket of
        // this event. The seated flow only carries the seat selections.
        var freeError = this.validateFreeSelection({ seatedOnly: hasSelectedSeats });
        if (freeError) {
            this.showFreeError(freeError);
            return;
        }

        if (hasSelectedSeats) {
            // Seats already match the cart (e.g. user clicked back from /cos
            // via bfcache without touching anything) — no need to re-hold,
            // just navigate.
            if (this.areSelectedSeatsInCart()) {
                window.location.href = '/cos';
                return;
            }
            // Otherwise (cart was emptied, or selection diverged) — clear any
            // stale items for this event, hold via API, write seats to cart,
            // then redirect.
            this.clearEventFromCart();
            this.addToCartWithSeats().then(function() {
                window.location.href = '/cos';
            }).catch(function(err) {
                console.error('[EventPage] handleCheckout addToCartWithSeats failed:', err);
            });
            return;
        }

        // No seating involved — original flow.
        this.addToCart();
    },

    /**
     * Add selected tickets to cart
     */
    addToCart() {
        var addedAny = false;
        var self = this;
        // Keep event-level defaults for fallback
        var defaultCommissionRate = this.event.commission_rate || 5;
        var defaultCommissionMode = this.event.commission_mode || 'included';

        console.log('[EventPage] addToCart called');
        console.log('[EventPage] Event taxes to add:', self.event.taxes);

        // Multi-day events: require performance selection before adding to cart
        if (this.event.duration_mode === 'multi_day' && this.event.performances && this.event.performances.length > 1 && !this.event.selectedPerformanceId) {
            if (typeof AmbiletNotifications !== 'undefined') {
                AmbiletNotifications.warning('Te rugăm să alegi o reprezentare înainte de a adăuga bilete în coș.');
            } else {
                alert('Te rugăm să alegi o reprezentare înainte de a adăuga bilete în coș.');
            }
            // Scroll to performance list
            var perfSection = document.getElementById('perf-list-section');
            if (perfSection) perfSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }

        // "Bilet gratuit cu cod": defensive re-check (handleCheckout already
        // validated). No-op when the page has no free-with-code type.
        var freeError = this.validateFreeSelection();
        if (freeError) {
            this.showFreeError(freeError);
            return;
        }

        // Reconcile lines the user zeroed out before checking out: the selector
        // mirrors the cart after a bfcache "back", so a ticket type left at 0
        // must be removed from the cart to keep the two in sync.
        var selectedPerfForKey = (this.getSelectedPerformance() && this.getSelectedPerformance().id) || 0;
        for (var zeroTtId in this.quantities) {
            if ((this.quantities[zeroTtId] || 0) <= 0) {
                var zeroKey = this.event.id + '_' + zeroTtId + (selectedPerfForKey ? '_' + selectedPerfForKey : '');
                AmbiletCart.updateQuantity(zeroKey, 0);
            }
        }

        for (var ticketId in this.quantities) {
            var qty = this.quantities[ticketId];
            if (qty > 0) {
                var tt = this.ticketTypes.find(function(t) { return String(t.id) === String(ticketId); });
                if (tt) {
                    var targetPrice = self.event.target_price ? parseFloat(self.event.target_price) : null;

                    var eventData = {
                        id: self.event.id,
                        title: self.event.title,
                        slug: self.event.slug,
                        start_date: self.event.start_date || self.event.date,
                        start_time: self.event.start_time,
                        // Forward the schedule shape so /cos can render a date
                        // range for festivals instead of just the start day.
                        duration_mode: self.event.duration_mode || null,
                        end_date: self.event.end_date || null,
                        range_start_date: self.event.range_start_date || null,
                        range_end_date: self.event.range_end_date || null,
                        range_start_time: self.event.range_start_time || null,
                        range_end_time: self.event.range_end_time || null,
                        image: self.event.image,
                        venue: self.event.venue,
                        taxes: self.event.taxes || [],
                        target_price: targetPrice,
                        commission_rate: defaultCommissionRate,
                        commission_mode: defaultCommissionMode,
                        preview_token: self.previewToken || null
                    };
                    console.log('[EventPage] eventData for cart:', eventData);

                    // Store BASE price in cart (with performance override if applicable)
                    var basePrice = self.getEffectivePrice(tt);
                    var baseOriginalPrice = tt.original_price;

                    // Use target_price as original_price if applicable
                    if (targetPrice && basePrice < targetPrice) {
                        baseOriginalPrice = targetPrice;
                    }

                    // Add performance data to event data
                    var selectedPerf = self.getSelectedPerformance();
                    if (selectedPerf) {
                        eventData.performance_id = selectedPerf.id;
                        eventData.performance_date = selectedPerf.date;
                        eventData.performance_time = selectedPerf.start_time;
                        eventData.performance_label = selectedPerf.label;
                    }

                    // Include per-ticket commission settings if present
                    var ticketTypeData = {
                        id: tt.id,
                        name: tt.name,
                        price: basePrice,
                        original_price: baseOriginalPrice,
                        description: tt.description,
                        min_per_order: tt.min_per_order || 1,
                        max_per_order: tt.max_per_order || 10,
                        multiplier: tt.multiplier || 1, // Step increment for cart +/- buttons
                        // Per-ticket commission (null means use event defaults)
                        commission: tt.commission || null,
                        commission_floor: Number(tt.commission_floor) || 0,
                        is_refundable: tt.is_refundable || false
                    };
                    if (tt.is_free_with_code) {
                        ticketTypeData.is_free_with_code = true;
                    }
                    if (tt.offer) {
                        ticketTypeData.offer = tt.offer;
                    }
                    AmbiletCart.addItem(self.event.id, eventData, tt.id, ticketTypeData, qty, null, { replace: true });
                    addedAny = true;
                }
            }
        }

        // Carry the flyer code with the cart (dropped when no free lines).
        this.syncCartFreeCode();

        if (addedAny) {
            setTimeout(function() {
                window.location.href = '/cos';
            }, 300);
        }
    },

    /**
     * Setup lazy loading for related events using Intersection Observer
     */
    setupLazyRelatedEvents() {
        var self = this;
        // Use the always-visible sentinel div placed before the hidden sections
        var sentinel = document.getElementById('related-events-sentinel');
        if (!sentinel) {
            this.loadRelatedEvents();
            return;
        }
        if ('IntersectionObserver' in window) {
            var observer = new IntersectionObserver(function(entries) {
                if (entries[0].isIntersecting) {
                    observer.disconnect();
                    self.loadRelatedEvents();
                }
            }, { rootMargin: '400px' }); // Start loading 400px before visible
            observer.observe(sentinel);
        } else {
            this.loadRelatedEvents();
        }
    },

    /**
     * Load related events from the same category
     */
    async loadRelatedEvents() {
        try {
            // First, check for custom related events
            if (this.event.has_custom_related && this.event.custom_related_events?.length) {
                this.renderCustomRelatedEvents(this.event.custom_related_events);
            }

            // Then load regular related events from the same category
            const params = new URLSearchParams({ limit: 8 });
            if (this.event.category_slug) {
                params.append('category', this.event.category_slug);
            }

            const response = await AmbiletAPI.get('/events?' + params.toString());
            if (response.success && response.data?.length) {
                const currentId = this.event.id;
                const currentSlug = this.event.slug;
                // Also exclude custom related events from regular related
                const customIds = (this.event.custom_related_event_ids || []).map(id => parseInt(id));
                const filtered = response.data.filter(function(e) {
                    // Cancelled events stay in category listings (with an Anulat
                    // badge) but should never surface as a "Sugestie" / suggestion.
                    if (e.is_cancelled) return false;
                    return e.id !== currentId && e.slug !== currentSlug && !customIds.includes(e.id);
                }).slice(0, 4);

                if (filtered.length > 0) {
                    this.renderRelatedEvents(filtered);
                }
            }
        } catch (e) {
            console.error('Failed to load related events:', e);
        }
    },

    /**
     * Render custom related events (Îți recomandăm section) - Premium style
     */
    renderCustomRelatedEvents(events) {
        if (!events || events.length === 0) return;

        const section = document.getElementById(this.elements.customRelatedSection);
        const container = document.getElementById(this.elements.customRelatedEvents);

        if (!section || !container) return;

        section.style.display = 'block';

        // Render premium cards
        var self = this;
        container.innerHTML = events.map(function(event) {
            return self.renderPremiumEventCard(event);
        }).join('');
    },

    /**
     * Render a premium event card for recommended events
     */
    renderPremiumEventCard(event) {
        var months = ['Ian', 'Feb', 'Mar', 'Apr', 'Mai', 'Iun', 'Iul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        var weekdays = ['Dum', 'Lun', 'Mar', 'Mie', 'Joi', 'Vin', 'Sâm'];

        var dateStr = event.starts_at || event.date;
        var date = dateStr ? new Date(dateStr) : new Date();
        var day = date.getDate();
        var month = months[date.getMonth()];
        var weekday = weekdays[date.getDay()];
        var year = date.getFullYear();

        var image = event.image || event.image_url || '/assets/images/default-event.jpg';
        var title = event.name || event.title || 'Eveniment';
        var slug = event.slug || '';
        var venue = event.venue_name || (event.venue ? event.venue.name : '');
        var city = event.venue_city || (event.venue ? event.venue.city : '');
        var location = city ? (venue ? venue + ', ' + city : city) : venue;
        var category = event.category?.name || event.category || '';
        var priceFrom = event.price_from ? event.price_from : null;

        // Escape HTML helper
        function esc(str) {
            if (!str) return '';
            var div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }

        return '<a href="/bilete/' + slug + '" class="group relative block overflow-hidden bg-white rounded-2xl shadow-lg hover:shadow-2xl transition-all duration-500 transform hover:-translate-y-2">' +
            // Glow effect on hover
            '<div class="absolute inset-0 opacity-0 group-hover:opacity-100 transition-opacity duration-500 bg-gradient-to-t from-primary/20 via-transparent to-transparent pointer-events-none"></div>' +

            // Image container with overlay
            '<div class="relative h-52 overflow-hidden">' +
                '<img src="' + image + '" alt="' + esc(title) + '" class="object-cover w-full h-full transition-transform duration-700 group-hover:scale-110" loading="lazy" width="400" height="208">' +

                // Gradient overlay
                '<div class="absolute inset-0 bg-gradient-to-t from-black/60 via-black/20 to-transparent"></div>' +

                // Category badge
                (category ? '<div class="absolute top-3 left-3"><span class="px-3 py-1 text-[10px] font-bold text-white uppercase bg-secondary/80 backdrop-blur-sm rounded-full">' + esc(category) + '</span></div>' : '') +

                // Date badge - floating style
                '<div class="absolute bottom-3 right-3">' +
                    '<div class="px-3 py-2 text-center bg-white/95 backdrop-blur-sm rounded-xl shadow-lg">' +
                        '<span class="block text-2xl font-black text-secondary leading-none">' + day + '</span>' +
                        '<span class="block text-[10px] font-bold text-primary uppercase tracking-wide">' + month + '</span>' +
                    '</div>' +
                '</div>' +
            '</div>' +

            // Content
            '<div class="relative p-5">' +
                // Title
                '<h3 class="mb-2 text-lg font-bold leading-tight text-secondary line-clamp-2 group-hover:text-primary transition-colors">' + esc(title) + '</h3>' +

                // Location
                (location ? '<p class="flex items-center gap-2 mb-3 text-sm text-muted">' +
                    '<svg class="flex-shrink-0 w-4 h-4 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/></svg>' +
                    '<span class="truncate">' + esc(location) + '</span>' +
                '</p>' : '') +

                // Footer with price and CTA
                '<div class="flex items-center justify-between pt-3 mt-auto border-t border-border/50">' +
                    (priceFrom ?
                        '<div>' +
                            '<span class="block text-xs text-muted">De la</span>' +
                            '<span class="text-xl font-black text-primary">' + priceFrom + ' <span class="text-sm font-semibold">lei</span></span>' +
                        '</div>' :
                        '<span class="text-sm font-medium text-muted">Vezi detalii</span>'
                    ) +
                    '<div class="flex items-center justify-center w-10 h-10 transition-all duration-300 rounded-full bg-primary/10 group-hover:bg-primary group-hover:scale-110">' +
                        '<svg class="w-5 h-5 text-primary group-hover:text-white transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>' +
                    '</div>' +
                '</div>' +
            '</div>' +
        '</a>';
    },

    /**
     * Render ticket terms section (HTML from WYSIWYG editor)
     */
    renderTicketTerms(termsHtml) {
        var section = document.getElementById('ticket-terms-section');
        var content = document.getElementById('ticket-terms-content');
        if (!section || !content || !termsHtml) return;

        content.innerHTML = termsHtml;
        section.style.display = 'block';

        // Also populate mobile drawer version
        var drawerSection = document.getElementById('drawer-ticket-terms-section');
        var drawerContent = document.getElementById('drawer-ticket-terms-content');
        if (drawerSection && drawerContent) {
            drawerContent.innerHTML = termsHtml;
            drawerSection.style.display = 'block';
        }
    },

    /**
     * Toggle ticket terms accordion open/closed
     */
    toggleTicketTerms() {
        var content = document.getElementById('ticket-terms-content');
        var chevron = document.getElementById('ticket-terms-chevron');
        if (!content) return;

        var isHidden = content.classList.contains('hidden');
        content.classList.toggle('hidden', !isHidden);
        if (chevron) chevron.style.transform = isHidden ? 'rotate(180deg)' : '';
    },

    /**
     * Render tour events section
     */
    renderTourEvents(tourEvents, tourName, tourType) {
        var section = document.getElementById('tour-events-section');
        var container = document.getElementById('tour-events-list');
        if (!section || !container || !tourEvents || tourEvents.length === 0) return;

        // Update section title based on grouping type
        var sectionTitle = document.getElementById('tour-section-title');
        var isTour = tourType === 'turneu';
        if (sectionTitle) {
            sectionTitle.textContent = isTour ? 'Alte date din turneu' : 'Alte date din serie';
        }

        // Update subtitle with tour name if available
        var nameDisplay = document.getElementById('tour-name-display');
        var nameFallback = document.getElementById('tour-name-fallback');
        if (tourName && nameDisplay) {
            nameDisplay.textContent = tourName;
            if (nameFallback) nameFallback.style.display = 'none';
        } else if (nameFallback) {
            nameFallback.textContent = isTour
                ? 'Evenimentul face parte dintr-un turneu. Alege și alte date.'
                : 'Evenimentul face parte dintr-o serie. Alege și alte date.';
        }

        var MONTHS_SHORT = ['Ian', 'Feb', 'Mar', 'Apr', 'Mai', 'Iun', 'Iul', 'Aug', 'Sep', 'Oct', 'Noi', 'Dec'];
        var now = new Date();

        // doar datele care n-au trecut (cele de azi rămân până la finalul zilei)
        var todayStr = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
        tourEvents = tourEvents.filter(function (te) {
            return !te.event_date || String(te.event_date).slice(0, 10) >= todayStr;
        });
        if (tourEvents.length === 0) {
            section.style.display = 'none';
            return;
        }

        // Sort: upcoming first (closest date first), then past (most recent first)
        tourEvents.sort(function(a, b) {
            var aDate = a.event_date ? new Date(a.event_date) : new Date(0);
            var bDate = b.event_date ? new Date(b.event_date) : new Date(0);
            var aUpcoming = aDate >= now, bUpcoming = bDate >= now;
            if (aUpcoming && !bUpcoming) return -1;
            if (!aUpcoming && bUpcoming) return 1;
            return aUpcoming ? aDate - bDate : bDate - aDate;
        });

        var html = '';
        for (var i = 0; i < tourEvents.length; i++) {
            var te = tourEvents[i];
            var date = te.event_date ? new Date(te.event_date) : null;
            var isPast = !!te.event_date && String(te.event_date).slice(0, 10) < todayStr;
            var dayNum = date ? date.getDate() : '';
            var monthStr = date ? MONTHS_SHORT[date.getMonth()] : '';
            var yearNum = date ? date.getFullYear() : '';
            var timeStr = te.start_time ? te.start_time.substring(0, 5) : '';
            var city = te.city || '';
            var venueName = te.venue_name || '';
            var location = city ? (venueName ? venueName : city) : venueName;
            var imgSrc = te.image_url || '/assets/images/default-event.jpg';
            var eventUrl = '/bilete/' + (te.slug || te.id);

            if (isPast) {
                // Past event: muted, no link
                html += '<div class="flex items-center gap-4 p-3 rounded-xl opacity-50">';
            } else {
                html += '<a href="' + eventUrl + '" class="flex items-center gap-4 p-3 transition-colors rounded-xl hover:bg-gray-50 group">';
            }
            // Date badge
            var badgeBg = isPast ? 'background: #94a3b8;' : 'background: linear-gradient(135deg, #A51C30 0%, #8B1728 100%);';
            html += '<div class="flex-shrink-0 flex flex-col items-center justify-center w-14 h-14 rounded-xl text-white text-center" style="' + badgeBg + '">';
            html += '<span class="text-xl font-bold leading-none">' + dayNum + '</span>';
            html += '<span class="text-xs font-semibold uppercase">' + monthStr + '</span>';
            html += '</div>';
            // Image
            html += '<div class="flex-shrink-0 w-16 h-12 rounded-lg overflow-hidden hidden sm:block' + (isPast ? ' grayscale' : '') + '">';
            html += '<img src="' + imgSrc + '" alt="' + te.name + '" class="w-full h-full object-cover" width="64" height="48">';
            html += '</div>';
            // Info
            html += '<div class="flex-1 min-w-0">';
            if (location) {
                html += '<p class="font-semibold truncate ' + (isPast ? 'text-muted' : 'text-secondary group-hover:text-primary transition-colors') + '">';
                html += city ? city : '';
                html += '<svg class="' + (isPast ? 'text-muted' : 'text-primary') + ' inline w-3.5 h-3.5 ml-1 mr-1 -mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>';
                html += '<span class="' + (isPast ? 'text-muted' : 'text-primary') + '">' + location + '</span></p>';
            }
            html += '<p class="text-sm text-muted">' + (te.name || 'Eveniment') + '</p>';
            html += '</div>';
            if (!isPast) {
                // Arrow only for upcoming
                html += '<svg class="flex-shrink-0 w-5 h-5 text-gray-300 group-hover:text-primary transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>';
            }
            html += isPast ? '</div>' : '</a>';
        }

        container.innerHTML = html;
        section.style.display = 'block';
    },

    /**
     * Render related events grid using AmbiletEventCard component
     */
    renderRelatedEvents(events) {
        document.getElementById(this.elements.relatedEventsSection).style.display = 'block';

        var category = this.event.category;
        var categorySlug = this.event.category_slug;
        var seeAllLink = document.getElementById(this.elements.seeAllLink);

        if (category && categorySlug) {
            document.getElementById(this.elements.relatedCategoryText).textContent = 'Evenimente similare din categoria ' + category;
            seeAllLink.href = '/evenimente?categorie=' + encodeURIComponent(categorySlug);
        } else if (category) {
            document.getElementById(this.elements.relatedCategoryText).textContent = 'Evenimente similare din categoria ' + category;
            var slug = category.toLowerCase().replace(/[^\w\s-]/g, '').replace(/\s+/g, '-');
            seeAllLink.href = '/evenimente?categorie=' + encodeURIComponent(slug);
        } else {
            document.getElementById(this.elements.relatedCategoryText).textContent = 'Evenimente similare';
            seeAllLink.href = '/evenimente';
        }

        // Use AmbiletEventCard component for consistent rendering
        document.getElementById(this.elements.relatedEvents).innerHTML = AmbiletEventCard.renderMany(events, {
            showCategory: true,
            showPrice: true,
            showVenue: true,
            urlPrefix: '/bilete/'
        });
    },

    /**
     * Update header cart badge
     */
    updateHeaderCart() {
        const count = typeof AmbiletCart !== 'undefined' ? AmbiletCart.getItemCount() : 0;
        const cartBadge = document.getElementById(this.elements.cartBadge);
        const cartDrawerCount = document.getElementById(this.elements.cartDrawerCount);

        if (cartBadge) {
            if (count > 0) {
                cartBadge.textContent = count > 99 ? '99+' : count;
                cartBadge.classList.remove('hidden');
                cartBadge.classList.add('flex');
            } else {
                cartBadge.classList.add('hidden');
                cartBadge.classList.remove('flex');
            }
        }

        if (cartDrawerCount) {
            if (count > 0) {
                cartDrawerCount.textContent = count;
                cartDrawerCount.classList.remove('hidden');
            } else {
                cartDrawerCount.classList.add('hidden');
            }
        }
    },

    // ==================== "BILET GRATUIT CU COD" (flyer free-companion code) ====================
    // An organizer prints one code per event on flyers. A buyer with at least
    // one PAID ticket of this event who enters the code may add 1..N free
    // tickets of a hidden ticket type (N = its max_per_order), each with its
    // own seat on the map. The API only returns that type when the event call
    // carries ?free_code=CODE. Every method below is a no-op for events
    // without has_free_code_tickets; the backend enforces all rules at checkout.

    _freeCodeStorageKey() {
        return 'ambilet_free_code_' + (this.event && this.event.id ? this.event.id : this.slug);
    },

    sanitizeFreeCode(raw) {
        return String(raw == null ? '' : raw).replace(/[^A-Za-z0-9-]/g, '').slice(0, 50);
    },

    _readStoredFreeCode() {
        try { return this.sanitizeFreeCode(localStorage.getItem(this._freeCodeStorageKey()) || ''); } catch (e) { return ''; }
    },

    _storeFreeCode(code) {
        try { localStorage.setItem(this._freeCodeStorageKey(), code); } catch (e) { /* ignore */ }
    },

    _clearStoredFreeCode() {
        try { localStorage.removeItem(this._freeCodeStorageKey()); } catch (e) { /* ignore */ }
    },

    /**
     * Code to auto-apply on load: ?cod= in the URL first, then the code this
     * page saved for the event, then the one travelling with the cart.
     */
    getInitialFreeCode() {
        try {
            var params = new URLSearchParams(window.location.search);
            var fromUrl = this.sanitizeFreeCode(params.get('cod') || '');
            if (fromUrl) return fromUrl;
        } catch (e) { /* ignore */ }
        var stored = this._readStoredFreeCode();
        if (stored) return stored;
        if (typeof AmbiletCart !== 'undefined' && typeof AmbiletCart.getFreeCode === 'function' && this.event) {
            try { return this.sanitizeFreeCode(AmbiletCart.getFreeCode(this.event.id) || ''); } catch (e) { /* ignore */ }
        }
        return '';
    },

    /**
     * Called from render(). Re-merges already unlocked types (render() resets
     * this.ticketTypes from the payload) or auto-applies a remembered code.
     */
    initFreeCode() {
        if (!this.event || !this.event.has_free_code_tickets || this.eventEnded) return;
        if (this.purchaseBlockedLabel() || this.event.door_sales_only) return;
        if (this.freeCodeTypes && this.freeCodeTypes.length) {
            this._mergeFreeCodeTypes();
            this._rebuildSeatMaps();
            this.renderTicketTypes();
            return;
        }
        if (this._freeCodeAutoTried) return;
        this._freeCodeAutoTried = true;
        var code = this.getInitialFreeCode();
        if (code) {
            this._freeCodeDraft = code;
            this.applyFreeCode(code, { auto: true });
        }
    },

    /** Replace any free-with-code types in the page lists with the unlocked ones. */
    _mergeFreeCodeTypes() {
        var free = this.freeCodeTypes || [];
        var strip = function(list) {
            return (list || []).filter(function(t) { return !t.is_free_with_code; });
        };
        this.ticketTypes = strip(this.ticketTypes).concat(free);
        if (this.event) {
            this.event.ticket_types = strip(this.event.ticket_types).concat(free);
        }
    },

    _rebuildSeatMaps() {
        if (!this.seatingLayout) return;
        this.sectionToTicketTypeMap = this.buildSectionToTicketTypeMap();
        this.rowToTicketTypeMap = this.buildRowToTicketTypeMap();
    },

    /**
     * Add free-with-code types to the rows they cover, AFTER the regular
     * mapping (so a row's primary type — and therefore its colour — never
     * changes). Uses the type's seating_rows, else every row of its sections.
     */
    _appendFreeTypesToRowMap(map) {
        var self = this;
        (this.ticketTypes || []).forEach(function(tt) {
            if (!tt.is_free_with_code) return;
            var rowIds = [];
            if (tt.seating_rows && tt.seating_rows.length > 0) {
                rowIds = tt.seating_rows.map(function(r) { return r.id; });
            } else if (tt.seating_sections && tt.seating_sections.length > 0 && self.seatingLayout && self.seatingLayout.sections) {
                var sectionIds = tt.seating_sections.map(function(s) { return String(s.id); });
                self.seatingLayout.sections.forEach(function(section) {
                    if (sectionIds.indexOf(String(section.id)) === -1) return;
                    (section.rows || []).forEach(function(row) { rowIds.push(row.id); });
                });
            }
            rowIds.forEach(function(rowId) {
                if (!map[rowId]) map[rowId] = [];
                if (!map[rowId].some(function(existing) { return existing.id === tt.id; })) {
                    map[rowId].push(tt);
                }
            });
        });
    },

    isSeatedType(tt) {
        return !!(tt && tt.has_seating && this.seatingLayout);
    },

    /** Absolute cap for a free type: max_per_order, bounded by stock. */
    getFreeHardMax(tt) {
        if (!tt) return 0;
        var max = parseInt(tt.max_per_order, 10);
        if (!(max > 0)) max = 1;
        var available = (typeof tt.available === 'number' && isFinite(tt.available)) ? tt.available : max;
        return Math.max(0, Math.min(max, available));
    },

    /** Current cap: the hard max, lowered to the count the buyer chose (seated). */
    getFreeTypeLimit(tt) {
        var limit = this.getFreeHardMax(tt);
        if (tt && this.isSeatedType(tt)) {
            var target = this.freeTargets[String(tt.id)];
            if (target !== undefined && target !== null) {
                limit = Math.min(limit, parseInt(target, 10) || 0);
            }
        }
        return Math.max(0, limit);
    },

    getSelectedCount(tt) {
        if (!tt) return 0;
        if (this.isSeatedType(tt)) return (this.selectedSeats[String(tt.id)] || []).length;
        return this.quantities[tt.id] || 0;
    },

    getFreeRemaining(tt) {
        return Math.max(0, this.getFreeTypeLimit(tt) - this.getSelectedCount(tt));
    },

    _freeRemainingLabel(tt) {
        var rem = this.getFreeRemaining(tt);
        return rem === 1 ? '1 rămas' : rem + ' rămase';
    },

    /** Toast that also shows above the seat map modal (z-index 9999). */
    _showFreeNotice(message) {
        this.flashNotice(message);
        var el = document.getElementById('ep-flash-notice');
        if (el) el.style.zIndex = '10060';
    },

    showFreeError(message) {
        this._showFreeNotice(message);
    },

    freeLimitNotice(tt) {
        if (!tt) return;
        var limit = this.getFreeTypeLimit(tt);
        var hardMax = this.getFreeHardMax(tt);
        var name = tt.name || '';
        var msg;
        if (limit < hardMax) {
            msg = limit > 0
                ? 'Ai ales deja ' + limit + ' ' + (limit === 1 ? 'loc' : 'locuri') + ' pentru «' + name + '». Mărește numărul de bilete gratuite dorite pentru a alege mai multe.'
                : 'Alege mai întâi câte bilete «' + name + '» gratuite dorești.';
        } else {
            msg = 'Poți adăuga maximum ' + hardMax + ' ' + (hardMax === 1 ? 'bilet' : 'bilete') + ' «' + name + '» ' + (hardMax === 1 ? 'gratuit' : 'gratuite') + ' pe comandă.';
        }
        this._showFreeNotice(msg);
    },

    /**
     * Error message when the selection holds free-with-code tickets without a
     * qualifying paid ticket of this event (price > 0; one of
     * free_trigger_ticket_type_ids when that list is non-empty), else null.
     * Non-seated free quantities above max_per_order are clamped silently.
     * opts.seatedOnly: only seat selections count (seated add-to-cart flow).
     */
    validateFreeSelection(opts) {
        opts = opts || {};
        var self = this;
        var freeTypes = (this.ticketTypes || []).filter(function(t) { return t.is_free_with_code; });
        if (freeTypes.length === 0) return null;

        var countOf = function(tt) {
            if (self.isSeatedType(tt)) return (self.selectedSeats[String(tt.id)] || []).length;
            return opts.seatedOnly ? 0 : (self.quantities[tt.id] || 0);
        };

        for (var i = 0; i < freeTypes.length; i++) {
            var ft = freeTypes[i];
            var freeQty = countOf(ft);
            if (freeQty <= 0) continue;

            var hardMax = this.getFreeHardMax(ft);
            if (freeQty > hardMax) {
                if (this.isSeatedType(ft)) {
                    return 'Poți adăuga maximum ' + hardMax + ' ' + (hardMax === 1 ? 'bilet' : 'bilete') + ' «' + ft.name + '» ' + (hardMax === 1 ? 'gratuit' : 'gratuite') + ' pe comandă.';
                }
                this.quantities[ft.id] = hardMax;
                this.renderTicketTypes();
                this.updateCart();
            }

            var triggers = (ft.free_trigger_ticket_type_ids || []).map(String);
            var hasPaid = (this.ticketTypes || []).some(function(tt) {
                if (tt.is_free_with_code) return false;
                if (!(self.getEffectivePrice(tt) > 0)) return false;
                if (triggers.length > 0 && triggers.indexOf(String(tt.id)) === -1) return false;
                return countOf(tt) > 0;
            });
            if (!hasPaid) {
                return 'Adaugă și un bilet plătit pentru a primi biletele gratuite.';
            }
        }
        return null;
    },

    /** Mirror the applied flyer code into the cart storage (or drop it). */
    syncCartFreeCode() {
        if (typeof AmbiletCart === 'undefined' || !this.event) return;
        try {
            var eventId = this.event.id;
            var hasFree = typeof AmbiletCart.hasFreeItemsForEvent === 'function' && AmbiletCart.hasFreeItemsForEvent(eventId);
            if (hasFree && this.freeCode && this.freeCode.valid && this.freeCode.code && typeof AmbiletCart.setFreeCode === 'function') {
                AmbiletCart.setFreeCode(eventId, this.freeCode.code);
            } else if (typeof AmbiletCart.removeFreeCode === 'function') {
                AmbiletCart.removeFreeCode(eventId);
            }
        } catch (e) { /* never break add-to-cart */ }
    },

    applyFreeCodeFromInput(el) {
        var block = el && el.closest ? el.closest('[data-free-code-block]') : null;
        var input = block ? block.querySelector('[data-free-code-input]') : null;
        this.applyFreeCode(input ? input.value : this._freeCodeDraft, {});
    },

    /**
     * Re-fetch the event with ?free_code= (never cached) and merge the
     * unlocked free type(s) — normalized exactly like the page's own ticket
     * types via transformApiData — into the list and the seat maps.
     */
    async applyFreeCode(rawCode, opts) {
        opts = opts || {};
        if (!this.event || !this.event.has_free_code_tickets || this._freeCodeBusy) return;

        var code = this.sanitizeFreeCode(rawCode);
        if (!code) {
            this.freeCode = { code: '', valid: false, message: 'Introdu codul de pe flyer.' };
            this._refreshFreeCodeUI();
            return;
        }

        this._freeCodeBusy = true;
        this._freeCodeDraft = code;
        this._refreshFreeCodeUI();

        var self = this;
        try {
            var response = await AmbiletAPI.request('/marketplace-events/' + this.slug + '?free_code=' + encodeURIComponent(code), { method: 'GET', noCache: true });
            var data = response && response.data;
            if (!response || !response.success || !data) {
                throw new Error('empty response');
            }
            var fresh = this.transformApiData(data);
            var fc = fresh.free_code || null;
            var unlocked = (fresh.ticket_types || []).filter(function(t) { return t.is_free_with_code; });

            if (fc && fc.valid === true && unlocked.length > 0) {
                this.freeCode = { code: this.sanitizeFreeCode(fc.code) || code, valid: true, message: fc.message || '' };
                this.freeCodeTypes = unlocked;
                // Chosen counts only survive for types that are still unlocked.
                var keptTargets = {};
                unlocked.forEach(function(t) {
                    var key = String(t.id);
                    if (self.freeTargets[key] !== undefined) keptTargets[key] = self.freeTargets[key];
                });
                this.freeTargets = keptTargets;
                this._storeFreeCode(this.freeCode.code);
                this._mergeFreeCodeTypes();
                this._rebuildSeatMaps();
            } else {
                this._dropFreeCodeState();
                this.freeCode = {
                    code: code,
                    valid: false,
                    message: (fc && fc.message) || 'Codul introdus nu este valid pentru acest eveniment.'
                };
            }
        } catch (err) {
            var status = err && typeof err.status === 'number' ? err.status : 0;
            var message = (status >= 400 && status < 500 && err.message && err.message !== 'An error occurred')
                ? err.message
                : 'Nu am putut verifica codul acum. Încearcă din nou.';
            this.freeCode = { code: code, valid: false, message: message };
        } finally {
            this._freeCodeBusy = false;
            this._freeCodeDraft = (this.freeCode && this.freeCode.valid) ? '' : code;
            this._refreshFreeCodeUI({ cart: true });
        }
    },

    /**
     * Remove the free types plus their quantities / picked seats from the
     * page state and forget the saved code. Returns the dropped type ids.
     */
    _dropFreeCodeState() {
        var self = this;
        var ids = {};
        (this.freeCodeTypes || []).forEach(function(t) { ids[String(t.id)] = true; });
        (this.ticketTypes || []).forEach(function(t) { if (t.is_free_with_code) ids[String(t.id)] = true; });
        if (typeof AmbiletCart !== 'undefined' && this.event) {
            AmbiletCart.getItems().forEach(function(item) {
                if (item.eventId === self.event.id && item.ticketType && item.ticketType.is_free_with_code) {
                    ids[String(item.ticketTypeId)] = true;
                }
            });
        }
        Object.keys(ids).forEach(function(id) {
            delete self.quantities[id];
            delete self.selectedSeats[id];
            delete self.freeTargets[id];
        });
        this.freeCodeTypes = [];
        this._clearStoredFreeCode();
        this._mergeFreeCodeTypes();
        this._rebuildSeatMaps();
        return Object.keys(ids);
    },

    /** "Elimină codul": drop the free type, its seats and its cart lines. */
    removeFreeCode() {
        this._dropFreeCodeState();
        this.freeCode = null;
        this._freeCodeDraft = '';
        if (typeof AmbiletCart !== 'undefined' && this.event) {
            var eventId = this.event.id;
            AmbiletCart.getItems().filter(function(item) {
                return item.eventId === eventId && item.ticketType && item.ticketType.is_free_with_code;
            }).forEach(function(item) {
                AmbiletCart.removeItem(item.key); // releases held seats
            });
            if (typeof AmbiletCart.removeFreeCode === 'function') AmbiletCart.removeFreeCode(eventId);
        }
        this._refreshFreeCodeUI({ cart: true });
    },

    /**
     * "Câte bilete «X» dorești?" — seated: sets the target (= cap on the map,
     * extra picked seats are released); non-seated: sets the quantity.
     * Clicking the active count again sets it to 0.
     */
    setFreeTarget(ticketTypeId, count) {
        var tt = (this.ticketTypes || []).find(function(t) { return String(t.id) === String(ticketTypeId); });
        if (!tt || !tt.is_free_with_code) return;
        var id = String(tt.id);
        var hardMax = this.getFreeHardMax(tt);
        var n = Math.max(0, Math.min(hardMax, parseInt(count, 10) || 0));

        if (this.isSeatedType(tt)) {
            var current = this.freeTargets[id];
            if (current !== undefined && (parseInt(current, 10) || 0) === n) n = 0;
            this.freeTargets[id] = n;
            var seats = this.selectedSeats[id] || [];
            if (seats.length > n) {
                seats.splice(n);
                this.selectedSeats[id] = seats;
                this.quantities[tt.id] = seats.length;
            }
        } else {
            if ((this.quantities[tt.id] || 0) === n) n = 0;
            this.quantities[tt.id] = n;
        }
        this._refreshFreeCodeUI({ cart: true });
    },

    /** Re-render every surface that shows free-code state. */
    _refreshFreeCodeUI(opts) {
        opts = opts || {};
        this.renderTicketTypes();
        this.renderSeatModalFreeCodeBar();
        var modal = document.getElementById('seat-selection-modal');
        if (modal && !modal.classList.contains('hidden')) {
            this.refreshSeatingMap();
        }
        if (opts.cart) {
            this.updateCart();
            this.renderCartSeatBanner();
            this.updateHeaderCart();
        }
        if (typeof syncDrawerSummary === 'function') {
            var drawer = document.getElementById('ticketDrawer');
            if (drawer && drawer.classList.contains('open')) syncDrawerSummary();
        }
    },

    /**
     * Markup of the flyer-code block. context 'list' = ticket list (also
     * cloned into the mobile drawer, hence data-attributes, no ids);
     * 'modal' = compact bar inside the seat map modal.
     */
    renderFreeCodeBlock(context) {
        var self = this;
        var esc = function(v) { return self.escapeHtml(v == null ? '' : String(v)); };
        var isModal = context === 'modal';
        var fc = this.freeCode;
        var applied = !!(fc && fc.valid && this.freeCodeTypes && this.freeCodeTypes.length);
        var html = '<div data-free-code-block style="border:1px dashed #6ee7b7;background:#ecfdf5;border-radius:12px;padding:' + (isModal ? '10px 12px' : '12px') + ';' + (isModal ? '' : 'margin-bottom:12px;') + '">';

        if (!applied) {
            var busy = this._freeCodeBusy;
            html += '<label style="display:block;font-size:14px;font-weight:600;color:#1e293b;margin-bottom:6px;">Ai un cod de pe flyer?</label>' +
                '<div style="display:flex;gap:8px;">' +
                    '<input type="text" data-free-code-input value="' + esc(this._freeCodeDraft) + '" maxlength="50" placeholder="Introdu codul" autocomplete="off" autocapitalize="characters" spellcheck="false" aria-label="Cod de pe flyer"' +
                        ' oninput="EventPage._freeCodeDraft=this.value"' +
                        ' onkeydown="if(event.key===\'Enter\'){event.preventDefault();EventPage.applyFreeCodeFromInput(this);}"' +
                        ' style="flex:1;min-width:0;padding:8px 12px;font-size:14px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;color:#1e293b;"' +
                        (busy ? ' disabled' : '') + '>' +
                    '<button type="button" onclick="EventPage.applyFreeCodeFromInput(this)"' + (busy ? ' disabled' : '') +
                        ' style="flex-shrink:0;padding:8px 16px;font-size:14px;font-weight:600;color:#fff;background:#059669;border:0;border-radius:8px;cursor:pointer;' + (busy ? 'opacity:.6;' : '') + '">' +
                        (busy ? 'Se verifică...' : 'Aplică') +
                    '</button>' +
                '</div>';
            if (fc && !fc.valid && fc.message) {
                html += '<p style="margin-top:6px;font-size:12px;font-weight:500;color:#dc2626;">' + esc(fc.message) + '</p>';
            }
            return html + '</div>';
        }

        // Code applied: success line(s) + remove link
        html += '<div style="display:flex;align-items:flex-start;justify-content:space-between;gap:8px;">' +
            '<div style="font-size:13px;color:#065f46;line-height:1.45;">' +
                this.freeCodeTypes.map(function(ft) {
                    var max = self.getFreeHardMax(ft);
                    return '<div><strong>Cod aplicat:</strong> poți adăuga până la ' + max + ' ' + (max === 1 ? 'bilet' : 'bilete') + ' «' + esc(ft.name) + '» ' + (max === 1 ? 'gratuit' : 'gratuite') + '.</div>';
                }).join('') +
            '</div>' +
            '<button type="button" onclick="EventPage.removeFreeCode()" style="flex-shrink:0;font-size:12px;font-weight:600;color:#475569;background:none;border:0;text-decoration:underline;cursor:pointer;">Elimină codul</button>' +
        '</div>';

        // Count picker per free type
        this.freeCodeTypes.forEach(function(ft) {
            var id = String(ft.id);
            var max = self.getFreeHardMax(ft);
            var seated = self.isSeatedType(ft);
            var active;
            if (seated) {
                active = self.freeTargets[id] !== undefined ? (parseInt(self.freeTargets[id], 10) || 0) : -1;
            } else {
                active = self.quantities[ft.id] || 0;
            }

            html += '<div style="margin-top:10px;">' +
                '<div style="font-size:13px;font-weight:600;color:#1e293b;margin-bottom:6px;">Câte bilete «' + esc(ft.name) + '» dorești?</div>' +
                '<div style="display:flex;flex-wrap:wrap;gap:6px;">';
            for (var n = 1; n <= max; n++) {
                var isActive = n === active;
                html += '<button type="button" onclick="EventPage.setFreeTarget(\'' + esc(id) + '\', ' + n + ')"' +
                    (isActive ? ' title="Apasă din nou pentru a renunța" aria-pressed="true"' : ' aria-pressed="false"') +
                    ' style="min-width:40px;padding:6px 12px;font-size:14px;font-weight:700;border-radius:8px;cursor:pointer;border:1px solid ' + (isActive ? '#059669' : '#cbd5e1') + ';background:' + (isActive ? '#059669' : '#fff') + ';color:' + (isActive ? '#fff' : '#1e293b') + ';">' + n + '</button>';
            }
            html += '</div>';

            if (seated) {
                var picked = self.selectedSeats[id] || [];
                var status;
                if (picked.length > 0) {
                    status = 'Locuri gratuite alese: ' + picked.length + (active > 0 ? ' din ' + active : '') + ' — ' +
                        picked.map(function(s) {
                            return [s.section, s.row ? 'R' + s.row : '', s.seat ? 'L' + s.seat : ''].filter(Boolean).join(' · ');
                        }).join('; ');
                } else if (active === 0) {
                    status = 'Nu ai ales bilete gratuite. Alege un număr de mai sus pentru a le adăuga.';
                } else if (active > 0) {
                    status = 'Alege ' + active + ' ' + (active === 1 ? 'loc' : 'locuri') + ' pe hartă și selectează «' + ft.name + '» (Gratuit) la fiecare loc.';
                } else {
                    status = 'Pe hartă, la locurile eligibile, vei putea alege «' + ft.name + '» (Gratuit).';
                }
                html += '<p style="margin-top:6px;font-size:12px;color:#475569;">' + esc(status) + '</p>';
            }
            html += '</div>';
        });

        html += '<p style="margin-top:8px;font-size:11px;color:#64748b;">Biletele gratuite se acordă doar împreună cu cel puțin un bilet plătit, o singură dată per client.</p>';
        return html + '</div>';
    },

    /** Compact flyer-code bar inside the seat map modal (mobile opens the map directly). */
    renderSeatModalFreeCodeBar() {
        var bar = document.getElementById('seat-free-code-bar');
        if (!bar) return;
        if (!this.event || !this.event.has_free_code_tickets || this.purchaseBlockedLabel() || this.event.door_sales_only) {
            bar.style.display = 'none';
            bar.innerHTML = '';
            return;
        }
        bar.innerHTML = this.renderFreeCodeBlock('modal');
        bar.style.display = '';
    },

    /**
     * Build a mapping of section ID to ticket type(s) that can use it
     */
    buildSectionToTicketTypeMap() {
        var map = {};
        var self = this;
        this.ticketTypes.forEach(function(tt) {
            if (tt.seating_sections && tt.seating_sections.length > 0) {
                tt.seating_sections.forEach(function(section) {
                    if (!map[section.id]) {
                        map[section.id] = [];
                    }
                    map[section.id].push(tt);
                });
            }
        });
        return map;
    },

    /**
     * Build a mapping of row ID to ticket type(s) that can use it.
     * Uses seating_rows (row-level) if available, falls back to seating_sections (section-level).
     */
    buildRowToTicketTypeMap() {
        var map = {};
        var hasRowData = false;

        // Try row-level assignments first (new model). Free-with-code types
        // ("bilet gratuit cu cod") are skipped here and appended at the end so
        // they never change a row's primary type/colour or the data source.
        this.ticketTypes.forEach(function(tt) {
            if (tt.is_free_with_code) return;
            if (tt.seating_rows && tt.seating_rows.length > 0) {
                hasRowData = true;
                tt.seating_rows.forEach(function(row) {
                    if (!map[row.id]) {
                        map[row.id] = [];
                    }
                    map[row.id].push(tt);
                });
            }
        });

        // Track which data source was used
        this._rowDataSource = hasRowData ? 'row' : 'section';

        // Fallback: derive row assignments from section-level assignments
        if (!hasRowData && this.seatingLayout && this.seatingLayout.sections) {
            console.warn('[EventPage] No row-level data found, using section-level fallback.');
            var sectionMap = this.buildSectionToTicketTypeMap();
            this.seatingLayout.sections.forEach(function(section) {
                var tts = (sectionMap[section.id] || []).filter(function(tt) { return !tt.is_free_with_code; });
                if (tts && tts.length > 0 && section.rows) {
                    // If section has only 1 ticket type, assign all rows to it
                    // If multiple, distribute rows proportionally among ticket types
                    // but ALL ticket types are still "available" for every row (for clicking)
                    section.rows.forEach(function(row, rowIdx) {
                        if (!map[row.id]) {
                            map[row.id] = [];
                        }
                        // Reorder so the "primary" ticket type for this row comes first
                        // This determines the row's display color
                        var primaryIdx = rowIdx % tts.length;
                        var reordered = [tts[primaryIdx]];
                        tts.forEach(function(tt, i) {
                            if (i !== primaryIdx && !map[row.id].some(function(existing) { return existing.id === tt.id; })) {
                                reordered.push(tt);
                            }
                        });
                        reordered.forEach(function(tt) {
                            if (!map[row.id].some(function(existing) { return existing.id === tt.id; })) {
                                map[row.id].push(tt);
                            }
                        });
                    });
                }
            });
        }

        // "Bilet gratuit cu cod": append unlocked free types (no-op otherwise).
        this._appendFreeTypesToRowMap(map);

        console.log('[EventPage] Row-to-TicketType map built. Source: ' + this._rowDataSource + ', rows mapped: ' + Object.keys(map).length);
        // Log per-ticket-type row counts
        var self = this;
        this.ticketTypes.forEach(function(tt) {
            var rowCount = 0;
            Object.keys(map).forEach(function(rowId) {
                if (map[rowId].some(function(t) { return t.id === tt.id; })) rowCount++;
            });
            console.log('[EventPage]   TT#' + tt.id + ' "' + tt.name + '" color=' + (tt.color || 'null') + ' rows=' + (tt.seating_rows ? tt.seating_rows.length : 0) + ' mapped_rows=' + rowCount);
        });

        return map;
    },

    /**
     * Re-fetch fresh seat statuses before opening the modal so seats
     * another tab/session held in the meantime show up as unavailable.
     * The page-load snapshot becomes stale very quickly on a contested
     * event; without this, a second browser could pick a seat that's
     * already held and would then fail at the hold API with an opaque
     * "add to cart" error.
     */
    async refreshSeatStatuses() {
        if (!this.seatingLayout || !this.slug) return;
        try {
            const response = await AmbiletAPI.request('/marketplace-events/' + this.slug, { method: 'GET', noCache: true });
            const freshLayout = response && response.data && response.data.seating_layout;
            if (!freshLayout || !Array.isArray(freshLayout.sections)) return;

            // Build a seat_uid → status map from the fresh payload
            const freshStatus = {};
            freshLayout.sections.forEach(function (section) {
                (section.rows || []).forEach(function (row) {
                    (row.seats || []).forEach(function (seat) {
                        if (seat.seat_uid) {
                            freshStatus[seat.seat_uid] = seat.status;
                        }
                    });
                });
            });

            // Patch statuses into the in-memory layout so the renderer sees them.
            (this.seatingLayout.sections || []).forEach(function (section) {
                (section.rows || []).forEach(function (row) {
                    (row.seats || []).forEach(function (seat) {
                        if (seat.seat_uid && freshStatus[seat.seat_uid] !== undefined) {
                            seat.status = freshStatus[seat.seat_uid];
                        }
                    });
                });
            });
        } catch (e) {
            console.warn('[EventPage] Failed to refresh seat statuses:', e);
        }
    },

    /**
     * Open seat selection modal - shows ALL available seats
     */
    /**
     * Central gate: returns a short label if the event is NOT purchasable
     * (cancelled / postponed / ended / sold out), else null. Every purchase
     * entry point (ticket cards, mobile sticky bar, seat-map opener, checkout)
     * consults this so no channel can start a sale on a blocked event — the
     * seat map in particular must not open on a Sold Out seating event.
     */
    purchaseBlockedLabel() {
        var e = this.event || {};
        if (e.is_cancelled) return 'Anulat';
        if (e.is_postponed) return 'Amânat';
        if (this.eventEnded) return 'Încheiat';
        if (e.is_sold_out) return 'Sold Out';
        return null;
    },

    /**
     * Small transient toast (top-center), used when a blocked action is
     * attempted. Non-destructive: auto-dismisses, no layout impact.
     */
    flashNotice(message) {
        var el = document.getElementById('ep-flash-notice');
        if (!el) {
            el = document.createElement('div');
            el.id = 'ep-flash-notice';
            el.style.cssText = 'position:fixed;top:1rem;left:50%;transform:translateX(-50%);z-index:2000;' +
                'background:#111827;color:#fff;padding:10px 16px;border-radius:10px;font-size:14px;' +
                'font-weight:600;box-shadow:0 8px 24px rgba(0,0,0,.25);max-width:90%;text-align:center;' +
                'opacity:0;transition:opacity .2s ease;';
            document.body.appendChild(el);
        }
        el.textContent = message;
        el.style.display = 'block';
        requestAnimationFrame(function () { el.style.opacity = '1'; });
        clearTimeout(el._t);
        el._t = setTimeout(function () {
            el.style.opacity = '0';
            setTimeout(function () { el.style.display = 'none'; }, 250);
        }, 3200);
    },

    async openSeatSelection(ticketTypeId) {
        var self = this;
        if (!this.seatingLayout) return;

        // Hard gate: never open the seat map for a non-purchasable event.
        // This is the authoritative block — it covers every entry point
        // (mobile sticky bar, ticket cards, checkout button) regardless of
        // how the per-ticket availability was computed.
        var blocked = this.purchaseBlockedLabel();
        if (blocked) {
            this.flashNotice(blocked === 'Sold Out'
                ? 'Toate biletele au fost vândute (Sold Out).'
                : 'Biletele nu mai sunt disponibile pentru acest eveniment.');
            return;
        }

        // Pull fresh seat statuses before rendering so holds made by
        // other tabs/sessions after the page loaded are reflected.
        await this.refreshSeatStatuses();

        console.log('[EventPage] Opening seat selection modal');
        console.log('[EventPage] Seating layout sections:', (this.seatingLayout?.sections || []).length);
        console.log('[EventPage] Ticket types from API:');
        this.ticketTypes.forEach(function(tt) {
            console.log('  TT#' + tt.id + ' "' + tt.name + '"' +
                ' | color=' + JSON.stringify(tt.color) +
                ' | seating_rows=' + (tt.seating_rows ? tt.seating_rows.length : 0) +
                ' | seating_sections=' + (tt.seating_sections ? tt.seating_sections.length : 0) +
                ' | resolved_color=' + EventPage.getTicketTypeColor(tt));
        });

        // Build section and row to ticket type mappings
        this.sectionToTicketTypeMap = this.buildSectionToTicketTypeMap();
        this.rowToTicketTypeMap = this.buildRowToTicketTypeMap();

        // Get ALL section IDs that have ticket types assigned
        var allAssignedSectionIds = Object.keys(this.sectionToTicketTypeMap).map(function(id) { return parseInt(id); });

        // Create modal if not exists
        if (!this.seatSelectionModal) {
            this.createSeatSelectionModal();
        }

        // Store the initially selected ticket type (for reference)
        this.currentTicketTypeId = ticketTypeId;

        // Don't wipe existing selections — the cart-restore flow puts
        // already-picked seats into this.selectedSeats on page mount, and
        // wiping them here would empty both the right-side list and the
        // map highlighting the moment the user reopens the picker.
        // (Originally the clear was here to start fresh — we accomplish
        // that now via "Resetează selecția" button if/when needed.)

        // Reset zoom and pan
        this.mapZoom = 1;
        this.mapPan = { x: 0, y: 0 };

        // Render ticket types in sidebar
        this.renderModalTicketTypes(ticketTypeId);

        // Render selected tickets panel
        this.renderSelectedTicketsPanel();

        // "Bilet gratuit cu cod" bar (hidden for events without the feature)
        this.renderSeatModalFreeCodeBar();

        // Render the seating map with ALL assigned sections
        this.renderSeatingMapAllSections(allAssignedSectionIds);

        // Update summary
        this.updateSeatSelectionSummary();

        // Show modal
        document.getElementById('seat-selection-modal').classList.remove('hidden');
        document.body.style.overflow = 'hidden';

        // Auto-center map after modal is visible (double rAF to ensure layout is settled on mobile)
        requestAnimationFrame(function() {
            requestAnimationFrame(function() {
                self.centerMapToContent();
            });
        });
    },

    // Zoom level for seating map
    mapZoom: 1,
    mapPan: { x: 0, y: 0 },

    /**
     * Create the seat selection modal
     */
    createSeatSelectionModal() {
        var self = this;
        var modal = document.createElement('div');
        modal.id = 'seat-selection-modal';
        modal.className = 'fixed inset-0 hidden';
        modal.style.zIndex = '9999'; // Above navigation
        modal.innerHTML =
            // Scoped styles: on mobile, the two sidebars overlay the map when toggled.
            // Media query thresholds match the sidebar visibility breakpoints below
            // (#seat-modal-sidebar is md:block, #seat-selected-sidebar is lg:flex).
            '<style>' +
                '@media (max-width: 767px) {' +
                    '#seat-modal-sidebar.ticket-types-mobile-open { position: absolute !important; inset: 0; z-index: 10; display: block !important; }' +
                '}' +
                '@media (max-width: 1023px) {' +
                    '#seat-selected-sidebar.selected-tickets-mobile-open { position: absolute !important; inset: 0; z-index: 10; display: flex !important; flex-direction: column; }' +
                '}' +
            '</style>' +
            '<div class="absolute inset-0 bg-black/60 backdrop-blur-sm" onclick="EventPage.closeSeatSelection()"></div>' +
            // Full-screen on mobile (inset-0), padded on larger screens
            '<div class="absolute inset-0 md:inset-4 lg:inset-8 bg-white md:rounded-2xl shadow-2xl flex flex-col overflow-hidden">' +
                // Header
                '<div class="flex items-center justify-between px-4 md:px-6 py-3 border-b border-border mobile:bg-primary">' +
                    '<div class="flex-1 min-w-0">' +
                        '<h2 id="seat-selection-title" class="text-base md:text-xl font-bold text-secondary truncate mobile:text-white">Alege locurile</h2>' +
                        '<p class="text-xs md:text-sm text-muted mobile:text-white" id="seat-selection-subtitle">Selectează locurile dorite pe hartă</p>' +
                    '</div>' +
                    '<button onclick="EventPage.closeSeatSelection()" aria-label="Închide" class="p-2 transition-colors rounded-lg hover:bg-surface flex-shrink-0" aria-label="Închide">' +
                        '<svg class="w-6 h-6 text-muted mobile:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>' +
                    '</button>' +
                '</div>' +
                // "Bilet gratuit cu cod" bar — filled by renderSeatModalFreeCodeBar(),
                // stays display:none for events without the feature.
                '<div id="seat-free-code-bar" style="display:none;padding:8px 12px;border-bottom:1px solid #e5e7eb;background:#fff;max-height:38vh;overflow-y:auto;flex-shrink:0;"></div>' +
                // Mobile-only toggle that exposes the ticket-types legend (desktop has it in the left sidebar)
                '<button type="button" id="seat-mobile-legend-toggle" aria-expanded="false" aria-controls="seat-modal-sidebar" class="md:hidden w-full flex items-center justify-between px-4 py-2.5 border-b border-border bg-white text-left">' +
                    '<span class="flex items-center gap-2 text-sm font-semibold text-secondary">' +
                        '<svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h7"/></svg>' +
                        'Legendă locuri' +
                    '</span>' +
                    '<svg id="seat-mobile-legend-chevron" class="w-4 h-4 text-muted transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>' +
                '</button>' +
                // Content area with sidebar and map (relative so the mobile overlays position correctly)
                '<div class="flex-1 flex overflow-hidden relative">' +
                    // Left sidebar - ticket types (hidden on mobile)
                    '<div class="w-48 lg:w-64 border-r border-border bg-white overflow-y-auto hidden md:block mobile:w-64" id="seat-modal-sidebar">' +
                        '<div class="p-4 border-b border-border mobile:py-0 mobile:px-4 mobile:flex mobile:items-center mobile:h-[49px]">' +
                            '<h3 class="font-bold text-secondary text-sm">Tipuri de bilete</h3>' +
                        '</div>' +
                        '<div id="seat-modal-ticket-types" class="flex-1 overflow-y-auto p-3 space-y-2"></div>' +
                    '</div>' +
                    // Map container
                    '<div class="flex-1 flex flex-col bg-surface/50 overflow-hidden">' +
                        // Zoom controls
                        '<div class="flex items-center justify-between px-3 md:px-4 py-2 bg-white border-b border-border">' +
                            '<div class="flex items-center gap-1 md:gap-2">' +
                                '<button onclick="EventPage.zoomMap(-0.2)" class="p-1.5 md:p-2 rounded-lg bg-surface hover:bg-gray-200 transition-colors" title="Zoom out" aria-label="Zoom out" name="zoom-out">' +
                                    '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12H4"/></svg>' +
                                '</button>' +
                                '<span id="zoom-level" class="text-sm font-medium text-muted w-12 text-center">100%</span>' +
                                '<button onclick="EventPage.zoomMap(0.2)" class="p-1.5 md:p-2 rounded-lg bg-surface hover:bg-gray-200 transition-colors" title="Zoom in" aria-label="Zoom in" name="zoom-in">' +
                                    '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>' +
                                '</button>' +
                                '<button onclick="EventPage.resetMapZoom()" class="ml-1 md:ml-2 p-1.5 md:p-2 rounded-lg bg-surface hover:bg-gray-200 transition-colors text-xs" title="Reset zoom" aria-label="Reset zoom" name="reset-zoom">' +
                                    '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>' +
                                '</button>' +
                            '</div>' +
                            '<div class="text-xs text-muted hidden md:block">Scroll pentru zoom, drag pentru panoramare</div>' +
                            '<div class="text-xs text-muted md:hidden">Ciupește pentru zoom</div>' +
                        '</div>' +
                        // Map SVG container with legend
                        '<div class="flex-1 overflow-hidden p-1 md:p-2 relative" id="seat-map-container">' +
                            '<div id="seat-map-wrapper" class="relative w-full h-full overflow-hidden touch-none" style="cursor: grab; min-width: 0; min-height: 0;">' +
                                '<div id="seat-map-svg" class="absolute top-0 left-0" style="transform-origin: 0 0;">' +
                                    '<div class="text-center text-muted">' +
                                        '<svg class="w-12 h-12 mx-auto mb-2 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/></svg>' +
                                        'Se încarcă harta...' +
                                    '</div>' +
                                '</div>' +
                            '</div>' +
                            // Legend in bottom-left corner of map
                            '<div class="absolute bottom-3 left-3 flex flex-wrap items-center gap-2 md:gap-4 text-[10px] md:text-sm bg-white/90 backdrop-blur-sm rounded-lg px-2 md:px-3 py-1.5 md:py-2 shadow-sm mobile:text-sm mobile:w-full mobile:justify-center">' +
                                '<div class="flex items-center gap-1"><span class="w-3 h-3 md:w-4 md:h-4 rounded" style="background-color: #a51c30;"></span> Selectat</div>' +
                                '<div class="flex items-center gap-1"><span class="w-3 h-3 md:w-4 md:h-4 rounded bg-gray-300"></span> Ocupat</div>' +
                                '<div class="flex items-center gap-1"><span class="w-3 h-3 md:w-4 md:h-4 rounded relative" style="background-color: #D1D5DB;"><span class="absolute inset-0 flex items-center justify-center text-gray-500 font-bold" style="font-size:8px;line-height:1">&times;</span></span> Indisponibil</div>' +
                            '</div>' +
                        '</div>' +
                    '</div>' +
                    // Right sidebar - selected tickets (hidden on mobile, uses mobile bottom bar)
                    '<div class="w-64 lg:w-80 border-l border-border bg-white overflow-y-auto hidden lg:flex flex-col mobile:border-l-0 mobile:border-r" id="seat-selected-sidebar">' +
                        '<div class="py-4 px-3 border-b border-border flex items-center justify-between mobile:h-[49px] mobile:py-0 mobile:px-4">' +
                            '<h3 class="font-bold text-secondary text-sm" id="selected-tickets-count-header">0 bilete</h3>' +
                            // Close button visible only on mobile/tablet (under lg) when sidebar is shown as overlay
                            '<button type="button" id="seat-selected-close" class="lg:hidden p-1 rounded hover:bg-surface" aria-label="Închide">' +
                                '<svg class="w-5 h-5 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>' +
                            '</button>' +
                        '</div>' +
                        '<div id="seat-selected-tickets" class="flex-1 overflow-y-auto p-3 space-y-2"></div>' +
                        '<div class="p-3 border-t border-border bg-surface/30 mobile:hidden">' +
                            '<div class="mb-3 text-center">' +
                                '<span class="text-sm text-muted">Locuri selectate: </span>' +
                                '<span id="selected-seats-count" class="font-bold text-secondary">0</span>' +
                                '<span class="mx-2 text-muted">|</span>' +
                                '<span class="text-sm text-muted">Total: </span>' +
                                '<span id="selected-seats-total" class="font-bold text-primary">0 lei</span>' +
                            '</div>' +
                            '<div class="flex gap-2">' +
                                '<button onclick="EventPage.confirmSeatSelection()" class="flex-1 px-4 py-2.5 text-sm font-semibold text-white bg-primary rounded-xl hover:bg-primary-dark transition-colors" name="buy-tickets">Cumpără bilete</button>' +
                                '<button onclick="EventPage.clearAllSelections()" aria-label="Golește coșul" class="p-2.5 text-secondary border border-secondary rounded-xl opacity-50 hover:bg-red-50 hover:opacity-100 hover:border-red-600 hover:text-red-600 transition-all" title="Golește coșul" aria-label="Golește coșul">' +
                                    '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>' +
                                '</button>' +
                            '</div>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
                // Mobile bottom bar - shows selected seats count and buy button (visible on < lg)
                '<div class="lg:hidden border-t border-border bg-white px-4 py-3 flex items-center justify-between gap-3" id="seat-mobile-bottom-bar">' +
                    // Click on the summary opens the selected-tickets overlay.
                    // The chevron + "Vezi bilete" hint appear only after at least
                    // one seat is picked, so the user gets a visual cue that the
                    // summary is tap-able.
                    '<button type="button" id="seat-mobile-selected-toggle" class="flex-1 min-w-0 flex items-center justify-between gap-2 text-left" aria-expanded="false" aria-controls="seat-selected-sidebar">' +
                        '<span class="min-w-0 mobile:flex mobile:flex-col">' +
                            '<span class="text-sm font-bold text-secondary" id="mobile-seats-count">0 locuri</span>' +
                            '<span class="text-sm text-muted ml-2 mobile:ml-0" id="mobile-seats-total">0 lei</span>' +
                        '</span>' +
                        // JS toggles between "hidden" and "inline-flex" on this hint
                        '<span id="seat-mobile-selected-hint" class="hidden items-center gap-1 text-xs font-semibold text-primary uppercase tracking-wide flex-shrink-0">' +
                            'Vezi bilete' +
                            '<svg class="w-4 h-4 animate-bounce" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"/></svg>' +
                        '</span>' +
                    '</button>' +
                    '<div class="flex gap-2 flex-shrink-0">' +
                        '<button onclick="EventPage.clearAllSelections()" aria-label="Golește" class="p-2.5 text-muted border border-gray-200 rounded-xl hover:bg-red-50 hover:border-red-300 hover:text-red-600 transition-all" title="Golește" aria-label="Golește">' +
                            '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>' +
                        '</button>' +
                        '<button onclick="EventPage.confirmSeatSelection()" class="px-5 py-2.5 text-sm font-semibold text-white bg-primary rounded-xl hover:bg-primary-dark transition-colors" id="mobile-seats-buy-btn" aria-label="Cumpără bilete">Cumpără bilete</button>' +
                    '</div>' +
                '</div>' +
            '</div>';

        document.body.appendChild(modal);
        this.seatSelectionModal = modal;

        // Mobile-only toggles: show/hide the two sidebars as overlays over the map.
        // The scoped <style> block above only applies the overlay classes inside the
        // appropriate media queries, so desktop behavior is untouched.
        (function wireMobileSidebarToggles() {
            var legendBtn = document.getElementById('seat-mobile-legend-toggle');
            var legendChev = document.getElementById('seat-mobile-legend-chevron');
            var ticketSidebar = document.getElementById('seat-modal-sidebar');
            if (legendBtn && ticketSidebar) {
                legendBtn.addEventListener('click', function () {
                    var isOpen = ticketSidebar.classList.toggle('ticket-types-mobile-open');
                    legendBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                    if (legendChev) legendChev.classList.toggle('rotate-180', isOpen);
                });
            }

            var selectedBtn = document.getElementById('seat-mobile-selected-toggle');
            var selectedSidebar = document.getElementById('seat-selected-sidebar');
            var selectedClose = document.getElementById('seat-selected-close');
            if (selectedBtn && selectedSidebar) {
                selectedBtn.addEventListener('click', function () {
                    var isOpen = selectedSidebar.classList.toggle('selected-tickets-mobile-open');
                    selectedBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                });
            }
            if (selectedClose && selectedSidebar) {
                selectedClose.addEventListener('click', function () {
                    selectedSidebar.classList.remove('selected-tickets-mobile-open');
                    if (selectedBtn) selectedBtn.setAttribute('aria-expanded', 'false');
                });
            }
        })();

        // Setup zoom with mouse wheel — anchored at cursor position
        var mapWrapper = document.getElementById('seat-map-wrapper');
        mapWrapper.addEventListener('wheel', function(e) {
            e.preventDefault();
            var delta = e.deltaY > 0 ? -0.1 : 0.1;
            var rect = mapWrapper.getBoundingClientRect();
            self.zoomMap(delta, e.clientX - rect.left, e.clientY - rect.top);
        }, { passive: false });

        // Setup pan with mouse drag (using transform instead of scroll for better zoom support)
        var isDragging = false;
        var startX, startY, startPanX, startPanY;

        mapWrapper.addEventListener('mousedown', function(e) {
            isDragging = true;
            mapWrapper.style.cursor = 'grabbing';
            startX = e.clientX;
            startY = e.clientY;
            startPanX = self.mapPan.x;
            startPanY = self.mapPan.y;
        });

        mapWrapper.addEventListener('mouseleave', function() {
            isDragging = false;
            mapWrapper.style.cursor = 'grab';
        });

        mapWrapper.addEventListener('mouseup', function() {
            isDragging = false;
            mapWrapper.style.cursor = 'grab';
        });

        mapWrapper.addEventListener('mousemove', function(e) {
            if (!isDragging) return;
            e.preventDefault();
            var dx = e.clientX - startX;
            var dy = e.clientY - startY;
            self.mapPan.x = startPanX + dx;
            self.mapPan.y = startPanY + dy;
            self.applyMapTransform();
        });

        // Touch events for mobile pan and pinch-zoom
        var touchStartDist = 0;
        var touchStartZoom = 1;
        var isTouchDragging = false;
        var touchStartX, touchStartY, touchStartPanX, touchStartPanY;

        mapWrapper.addEventListener('touchstart', function(e) {
            if (e.touches.length === 2) {
                // Pinch zoom start
                e.preventDefault();
                var dx = e.touches[0].clientX - e.touches[1].clientX;
                var dy = e.touches[0].clientY - e.touches[1].clientY;
                touchStartDist = Math.sqrt(dx * dx + dy * dy);
                touchStartZoom = self.mapZoom;
                isTouchDragging = false;
            } else if (e.touches.length === 1) {
                // Single finger pan
                isTouchDragging = true;
                touchStartX = e.touches[0].clientX;
                touchStartY = e.touches[0].clientY;
                touchStartPanX = self.mapPan.x;
                touchStartPanY = self.mapPan.y;
            }
        }, { passive: false });

        mapWrapper.addEventListener('touchmove', function(e) {
            if (e.touches.length === 2) {
                // Pinch zoom — anchor at midpoint between the two fingers
                e.preventDefault();
                var dx = e.touches[0].clientX - e.touches[1].clientX;
                var dy = e.touches[0].clientY - e.touches[1].clientY;
                var dist = Math.sqrt(dx * dx + dy * dy);
                if (touchStartDist > 0) {
                    var scale = dist / touchStartDist;
                    var newZoom = Math.max(0.5, Math.min(3, touchStartZoom * scale));
                    if (newZoom !== self.mapZoom) {
                        var rect = mapWrapper.getBoundingClientRect();
                        var focalX = ((e.touches[0].clientX + e.touches[1].clientX) / 2) - rect.left;
                        var focalY = ((e.touches[0].clientY + e.touches[1].clientY) / 2) - rect.top;
                        var ratio = newZoom / self.mapZoom;
                        self.mapPan.x = focalX - (focalX - self.mapPan.x) * ratio;
                        self.mapPan.y = focalY - (focalY - self.mapPan.y) * ratio;
                        self.mapZoom = newZoom;
                        self.applyMapTransform();
                        var zoomEl = document.getElementById('zoom-level');
                        if (zoomEl) zoomEl.textContent = Math.round(self.mapZoom * 100) + '%';
                    }
                }
            } else if (e.touches.length === 1 && isTouchDragging) {
                // Single finger pan
                e.preventDefault();
                var panDx = e.touches[0].clientX - touchStartX;
                var panDy = e.touches[0].clientY - touchStartY;
                self.mapPan.x = touchStartPanX + panDx;
                self.mapPan.y = touchStartPanY + panDy;
                self.applyMapTransform();
            }
        }, { passive: false });

        mapWrapper.addEventListener('touchend', function(e) {
            if (e.touches.length < 2) {
                touchStartDist = 0;
            }
            if (e.touches.length === 0) {
                isTouchDragging = false;
            }
        });
    },

    /**
     * Apply map transform (zoom + pan)
     */
    applyMapTransform() {
        var svgContainer = document.getElementById('seat-map-svg');
        if (svgContainer) {
            svgContainer.style.transform = 'translate(' + this.mapPan.x + 'px, ' + this.mapPan.y + 'px) scale(' + this.mapZoom + ')';
        }
    },

    /**
     * Zoom the map, keeping a focal point stationary in wrapper coordinates.
     * When focalX/focalY are omitted, zooms around the wrapper center so the
     * +/- buttons feel natural.
     */
    zoomMap(delta, focalX, focalY) {
        var wrapper = document.getElementById('seat-map-wrapper');
        if (!wrapper) return;

        if (typeof focalX !== 'number' || typeof focalY !== 'number') {
            var rect = wrapper.getBoundingClientRect();
            focalX = rect.width / 2;
            focalY = rect.height / 2;
        }

        var oldZoom = this.mapZoom;
        var newZoom = Math.max(0.5, Math.min(3, oldZoom + delta));
        if (newZoom === oldZoom) return;

        // Keep the focal point fixed: newPan = focal - (focal - oldPan) * (newZoom / oldZoom)
        var ratio = newZoom / oldZoom;
        this.mapPan.x = focalX - (focalX - this.mapPan.x) * ratio;
        this.mapPan.y = focalY - (focalY - this.mapPan.y) * ratio;
        this.mapZoom = newZoom;

        this.applyMapTransform();
        document.getElementById('zoom-level').textContent = Math.round(this.mapZoom * 100) + '%';
    },

    /**
     * Reset map zoom
     */
    resetMapZoom() {
        this.mapZoom = 1;
        this.mapPan = { x: 0, y: 0 };
        this.applyMapTransform();
        document.getElementById('zoom-level').textContent = '100%';
    },

    /**
     * Center and fit the seating map within the visible container
     */
    centerMapToContent() {
        var wrapper = document.getElementById('seat-map-wrapper');
        var svgEl = document.querySelector('#seat-map-svg svg');
        if (!wrapper || !svgEl) return;

        var wrapperRect = wrapper.getBoundingClientRect();
        var canvasW = this.seatingLayout?.canvas_width || 1920;
        var canvasH = this.seatingLayout?.canvas_height || 1080;

        // Calculate zoom to fit the canvas in the visible area with some padding
        var isMobile = wrapperRect.width < 768;
        var padX = isMobile ? 10 : 40;
        var padY = isMobile ? 10 : 40;
        var availW = wrapperRect.width - padX;
        var availH = wrapperRect.height - padY;
        var fitZoom = Math.min(availW / canvasW, availH / canvasH);
        fitZoom = Math.max(0.5, Math.min(2, fitZoom));

        // Calculate pan to center
        var scaledW = canvasW * fitZoom;
        var scaledH = canvasH * fitZoom;
        var panX = (wrapperRect.width - scaledW) / 2;
        var panY = (wrapperRect.height - scaledH) / 2;

        this.mapZoom = fitZoom;
        this.mapPan = { x: panX, y: panY };
        this.applyMapTransform();
        document.getElementById('zoom-level').textContent = Math.round(fitZoom * 100) + '%';
    },

    /**
     * Render ticket types in modal sidebar
     */
    renderModalTicketTypes(currentTicketTypeId) {
        var container = document.getElementById('seat-modal-ticket-types');
        if (!container) return;

        var self = this;
        // Perks (beneficii) are on the desktop ticket-types cards; they belong
        // on the seat-modal legend too so the buyer sees the same value
        // proposition when picking a category on the map. Gated by
        // event.enable_ticket_perks like the main card.
        var perksEnabled = self.event && self.event.enable_ticket_perks;
        var targetPrice = self.event && self.event.target_price ? parseFloat(self.event.target_price) : null;
        var html = this.ticketTypes.filter(function(tt) {
            return tt.has_seating && !tt.is_sold_out;
        }).map(function(tt) {
            var isActive = String(tt.id) === String(currentTicketTypeId);
            var seatColor = self.getTicketTypeColor(tt);

            // Same crossed-out price rule as the ticket cards: target_price first,
            // then the ticket's original_price.
            var crossedOutPrice = null;
            if (!tt.is_free_with_code) {
                if (targetPrice && tt.price < targetPrice) {
                    crossedOutPrice = targetPrice;
                } else if (tt.original_price && tt.original_price > tt.price) {
                    crossedOutPrice = parseFloat(tt.original_price);
                }
            }
            var priceHtml = tt.is_free_with_code
                ? '<span class="font-bold" style="color:#059669;">Gratuit</span>'
                : '<span class="flex flex-col items-end flex-shrink-0 ml-2 leading-tight">' +
                    (crossedOutPrice
                        ? '<span class="text-xs text-muted line-through">' + crossedOutPrice.toFixed(0) + ' lei</span>'
                        : '') +
                    '<span class="font-bold text-primary">' + tt.price.toFixed(0) + ' lei</span>' +
                  '</span>';

            var perksHtml = '';
            if (perksEnabled && tt.perks && tt.perks.length > 0) {
                perksHtml = '<ul class="mt-2 space-y-1">' +
                    tt.perks.map(function(perk) {
                        var perkText = typeof perk === 'string' ? perk : (perk.text || perk);
                        return '<li class="flex items-start gap-1.5 text-xs text-muted">' +
                            '<svg class="w-3 h-3 mt-0.5 text-green-500 shrink-0" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>' +
                            '<span>' + self.escapeHtml(perkText) + '</span>' +
                        '</li>';
                    }).join('') +
                '</ul>';
            }

            return '<div class="p-3 rounded-xl border-2 cursor-pointer transition-all ' +
                (isActive ? 'border-primary bg-primary/5' : 'border-border hover:border-primary/50') + '" ' +
                'onclick="EventPage.switchTicketType(\'' + tt.id + '\')">' +
                '<div class="flex justify-between items-start mb-1">' +
                    '<span class="flex items-center gap-1.5 font-semibold text-secondary text-sm"><span class="w-3 h-3 rounded flex-shrink-0" style="background-color: ' + seatColor + '"></span>' + tt.name + '</span>' +
                    priceHtml +
                '</div>' +
                '<div class="text-xs text-muted">' + (tt.description || 'Acces general') + '</div>' +
                perksHtml +
            '</div>';
        }).join('');

        container.innerHTML = html || '<p class="text-sm text-muted">Nu există bilete cu locuri pentru acest eveniment.</p>';
    },

    /**
     * Render selected tickets panel in right sidebar
     */
    renderSelectedTicketsPanel() {
        var self = this;
        var container = document.getElementById('seat-selected-tickets');
        var headerEl = document.getElementById('selected-tickets-count-header');
        if (!container) return;

        var totalCount = 0;
        var html = '';

        // Group by ticket type
        this.ticketTypes.filter(function(tt) {
            return tt.has_seating && !tt.is_sold_out;
        }).forEach(function(tt) {
            var seats = self.selectedSeats[tt.id] || [];
            if (seats.length === 0) return;

            totalCount += seats.length;

            // Category header
            html += '<div class="mb-2">' +
                '<div class="flex items-center justify-between mb-1">' +
                    '<span class="text-xs font-semibold text-secondary">' + tt.name + '</span>' +
                    (tt.is_free_with_code
                        ? '<span class="text-xs font-bold" style="color:#059669;">Gratuit</span>'
                        : '<span class="text-xs font-bold text-primary">' + tt.price.toFixed(0) + ' lei</span>') +
                '</div>';

            // Individual seats
            seats.forEach(function(seat, index) {
                html += '<div class="flex items-center justify-between p-2 bg-surface rounded-lg mb-1">' +
                    '<div class="text-xs">' +
                        '<div class="font-medium text-secondary">' + seat.section + '</div>' +
                        '<div class="text-muted">Rând ' + seat.row + ', Loc ' + seat.seat + '</div>' +
                    '</div>' +
                    '<button onclick="EventPage.removeSeat(\'' + tt.id + '\', ' + index + ')" aria-label="Șterge" class="p-1 text-red-500 hover:bg-red-50 rounded transition-colors" title="Șterge" aria-label="Șterge">' +
                        '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>' +
                    '</button>' +
                '</div>';
            });

            html += '</div>';
        });

        container.innerHTML = html || '<p class="text-xs text-muted text-center py-4">Selectează locuri pe hartă</p>';

        if (headerEl) {
            headerEl.textContent = totalCount + ' bilet' + (totalCount !== 1 ? 'e' : '');
        }
    },

    /**
     * Remove a seat from selection
     */
    removeSeat(ticketTypeId, index) {
        if (this.selectedSeats[ticketTypeId] && this.selectedSeats[ticketTypeId][index]) {
            this.selectedSeats[ticketTypeId].splice(index, 1);
            this.quantities[ticketTypeId] = this.selectedSeats[ticketTypeId].length;
            this.refreshSeatingMap();
        }
    },

    /**
     * Clear all seat selections
     */
    clearAllSelections() {
        var self = this;

        // Clear all selected seats
        this.ticketTypes.forEach(function(tt) {
            if (tt.has_seating) {
                self.selectedSeats[tt.id] = [];
                self.quantities[tt.id] = 0;
            }
        });

        this.refreshSeatingMap();
    },

    /**
     * Switch to different ticket type in modal
     */
    switchTicketType(ticketTypeId) {
        var tt = this.ticketTypes.find(function(t) { return String(t.id) === String(ticketTypeId); });
        if (!tt) return;

        this.currentTicketTypeId = ticketTypeId;
        // Just update the sidebar highlight, keep all sections available
        this.renderModalTicketTypes(ticketTypeId);
    },

    /**
     * Render a decorative section (text, line, polygon) as SVG markup
     * Used by both renderSeatingMap and renderSeatingMapAllSections
     */
    renderDecorativeSectionSvg(section) {
        var metadata = section.metadata || {};
        // Default to 'rect' so zones saved via the "Add Decorative Zone" modal
        // (which leaves metadata empty) render as the rectangle the operator
        // sees in the designer, instead of dropping into the polygon branch
        // and silently producing no SVG when metadata.points is missing.
        var shape = metadata.shape || 'rect';
        var opacity = parseFloat(metadata.opacity) || 0.3;
        var color = section.background_color || section.color_hex || '#10B981';

        var svg = '';

        if (shape === 'rect') {
            // Decorative rectangle (stage, dance floor, VIP lounge, etc.).
            // Geometry comes from the top-level section fields, not metadata.
            var rectW = section.width || 100;
            var rectH = section.height || 60;
            var cornerR = section.corner_radius || metadata.corner_radius || 0;
            var bgImage = section.background_image || metadata.background_image || null;

            svg += '<g transform="translate(' + section.x + ',' + section.y + ')">';
            svg += '<rect x="0" y="0" width="' + rectW + '" height="' + rectH + '" rx="' + cornerR + '" ry="' + cornerR + '" fill="' + color + '" fill-opacity="' + opacity + '" stroke="' + color + '" stroke-width="1.5" stroke-opacity="0.7"/>';
            if (bgImage) {
                svg += '<image href="' + bgImage + '" x="0" y="0" width="' + rectW + '" height="' + rectH + '" preserveAspectRatio="xMidYMid slice" opacity="0.9"/>';
            }
            var labelText = metadata.label || section.name;
            if (labelText) {
                var labelFontSize = Math.max(11, Math.min(18, Math.round(Math.min(rectW, rectH) * 0.18)));
                svg += '<text x="' + (rectW / 2) + '" y="' + (rectH / 2) + '" text-anchor="middle" dominant-baseline="central" font-size="' + labelFontSize + '" font-family="Arial" font-weight="600" fill="#1f2937" opacity="0.85" class="pointer-events-none select-none">' + labelText + '</text>';
            }
            svg += '</g>';

        } else if (shape === 'polygon' && metadata.points) {
            // Draw filled polygon from stored points
            var points = metadata.points;
            var minX = section.x;
            var minY = section.y;

            // Convert absolute points to relative (offset by section position)
            var svgPoints = '';
            for (var i = 0; i < points.length; i += 2) {
                var px = points[i] - minX;
                var py = points[i + 1] - minY;
                svgPoints += px + ',' + py + ' ';
            }

            // Position group at section x,y so relative points align correctly
            svg += '<g transform="translate(' + section.x + ',' + section.y + ')">';
            svg += '<polygon points="' + svgPoints.trim() + '" fill="' + color + '" opacity="' + opacity + '" stroke="' + color + '" stroke-width="1"/>';

            // Label inside polygon if it has a name
            if (metadata.label || section.name) {
                svg += '<text x="10" y="20" font-size="12" font-family="Arial" fill="#1f2937" opacity="0.8">' + (metadata.label || section.name) + '</text>';
            }
            svg += '</g>';

        } else if (shape === 'text') {
            // Draw text label — centered vertically in section bounds
            var fontSize = parseInt(metadata.fontSize) || 16;
            var fontFamily = metadata.fontFamily || 'Arial';
            var fontWeight = metadata.fontWeight || 'normal';
            var textContent = metadata.text || section.name || 'Text';
            var textY = section.height > 0 ? section.y + section.height / 2 : section.y + fontSize;

            svg += '<text x="' + section.x + '" y="' + textY + '" dominant-baseline="central" font-size="' + fontSize + '" font-family="' + fontFamily + '" font-weight="' + fontWeight + '" fill="' + color + '">' + textContent + '</text>';

        } else if (shape === 'line') {
            // Draw line from stored points
            var linePoints = metadata.points || [0, 0, 100, 0];
            var strokeWidth = parseInt(metadata.strokeWidth) || 2;
            var strokeColor = metadata.strokeColor || color;

            // Points are relative to section position
            var x1 = section.x + (linePoints[0] || 0);
            var y1 = section.y + (linePoints[1] || 0);
            var x2 = section.x + (linePoints[2] || 100);
            var y2 = section.y + (linePoints[3] || 0);

            svg += '<line x1="' + x1 + '" y1="' + y1 + '" x2="' + x2 + '" y2="' + y2 + '" stroke="' + strokeColor + '" stroke-width="' + strokeWidth + '" stroke-linecap="round"/>';
        }

        return svg;
    },

    /**
     * Render the seating map SVG
     */
    renderSeatingMap(allowedSectionIds, ticketTypeId) {
        var self = this;
        var layout = this.seatingLayout;
        var container = document.getElementById('seat-map-svg');

        if (!layout || !layout.sections) {
            container.innerHTML = '<div class="text-center text-muted">Nu există hartă de locuri disponibilă.</div>';
            return;
        }

        // Get ticket type color for available seats
        var currentTT = this.ticketTypes.find(function(t) { return String(t.id) === String(ticketTypeId); });
        var ttColor = currentTT ? this.getTicketTypeColor(currentTT) : '#3B82F6';

        // Calculate viewBox
        var canvasW = layout.canvas_width || 1920;
        var canvasH = layout.canvas_height || 1080;

        // Build SVG with tooltip styles and seat shapes
        var svg = '<svg viewBox="0 0 ' + canvasW + ' ' + canvasH + '" class="w-full h-full" style="min-width: ' + canvasW + 'px; min-height: ' + canvasH + 'px;" overflow="visible" preserveAspectRatio="xMidYMid meet">';
        svg += '<style>' +
            '.seat-hover { transition: all 0.2s ease; }' +
            '.seat-hover:hover { transform: scale(1.15); filter: brightness(1.2); }' +
        '</style>';

        // Background image if exists
        if (layout.background_image) {
            var bgScale = layout.background_scale || 1;
            var bgX = layout.background_x || 0;
            var bgY = layout.background_y || 0;
            var bgOpacity = layout.background_opacity || 0.5;
            var bgW = canvasW * bgScale;
            var bgH = canvasH * bgScale;
            svg += '<image href="' + layout.background_image + '" x="' + bgX + '" y="' + bgY + '" width="' + bgW + '" height="' + bgH + '" opacity="' + bgOpacity + '" preserveAspectRatio="xMidYMid meet"/>';
        }

        // Render ALL sections (not just allowed ones)
        layout.sections.forEach(function(section) {
            var isAllowed = allowedSectionIds.includes(section.id);

            // Calculate rotation transform around section center
            var rotation = section.rotation || 0;
            var rcx = section.x + section.width / 2;
            var rcy = section.y + section.height / 2;
            var transform = rotation !== 0 ? ' transform="rotate(' + rotation + ' ' + rcx + ' ' + rcy + ')"' : '';

            svg += '<g' + transform + '>';

            // Handle ICON sections differently
            if (section.section_type === 'icon') {
                var metadata = section.metadata || {};
                var iconSize = metadata.icon_size || 40;
                var bgColor = metadata.background_color || section.color_hex || '#3B82F6';
                var iconColor = metadata.icon_color || '#FFFFFF';
                var iconX = section.x;
                var iconY = section.y;

                // Icon background circle
                var radius = iconSize / 2;
                svg += '<circle cx="' + (iconX + radius) + '" cy="' + (iconY + radius) + '" r="' + radius + '" fill="' + bgColor + '"/>';

                // Render the SVG icon if available
                if (section.icon_svg) {
                    // Calculate scale to fit the icon inside the circle (70% of diameter)
                    var innerSize = iconSize * 0.6;
                    var iconOffset = (iconSize - innerSize) / 2;

                    // Parse and embed the SVG icon
                    var iconSvgContent = section.icon_svg;
                    // Extract path/content from full SVG or use as path data
                    if (iconSvgContent.indexOf('<svg') !== -1) {
                        // Full SVG - extract viewBox and inner content
                        var viewBoxMatch = iconSvgContent.match(/viewBox="([^"]+)"/);
                        var viewBox = viewBoxMatch ? viewBoxMatch[1] : '0 0 512 512';
                        var innerMatch = iconSvgContent.match(/<g[^>]*>([\s\S]*?)<\/g>/);
                        var innerContent = innerMatch ? innerMatch[1] : '';

                        // If no <g> found, try to get content between <svg> and </svg>
                        if (!innerContent) {
                            innerMatch = iconSvgContent.match(/<svg[^>]*>([\s\S]*?)<\/svg>/);
                            innerContent = innerMatch ? innerMatch[1] : '';
                        }

                        svg += '<svg x="' + (iconX + iconOffset) + '" y="' + (iconY + iconOffset) + '" width="' + innerSize + '" height="' + innerSize + '" viewBox="' + viewBox + '">';
                        // Apply icon color by wrapping in a group with fill
                        svg += '<g fill="' + iconColor + '">' + innerContent.replace(/fill="[^"]*"/g, 'fill="' + iconColor + '"') + '</g>';
                        svg += '</svg>';
                    } else {
                        // Just path data
                        svg += '<svg x="' + (iconX + iconOffset) + '" y="' + (iconY + iconOffset) + '" width="' + innerSize + '" height="' + innerSize + '" viewBox="0 0 24 24">';
                        svg += '<path d="' + iconSvgContent + '" fill="' + iconColor + '"/>';
                        svg += '</svg>';
                    }
                }

                // Icon label below
                var labelY = iconY + iconSize + 12;
                var labelX = iconX + (iconSize / 2);
                svg += '<text x="' + labelX + '" y="' + labelY + '" text-anchor="middle" font-size="10" font-weight="500" fill="#1F2937" style="text-shadow: 0 0 3px white, 0 0 3px white;">' + (section.icon_label || section.name) + '</text>';

                svg += '</g>'; // Close section group
                return; // Skip rest of section rendering for icons
            }

            // Handle DECORATIVE sections (text, line, polygon)
            if (section.section_type === 'decorative') {
                svg += self.renderDecorativeSectionSvg(section);
                svg += '</g>';
                return;
            }

            // Seat size from section metadata (matching admin designer)
            var sectionMeta2 = section.metadata || {};
            var seatSize2 = parseInt(sectionMeta2.seat_size) || 15;
            var seatRadius2 = seatSize2 / 2;
            var seatFontSize2 = Math.round(seatRadius2 * 0.85 * 10) / 10;
            var xOff2 = Math.round(seatRadius2 * 0.5 * 10) / 10;

            // Section-wide seat X bounds + gap for aligned row labels (same as admin preview)
            var allSeatXs2 = [];
            var seatGap2 = seatRadius2 * 3;
            var gapDetected2 = false;
            if (section.rows) {
                section.rows.forEach(function(_r) {
                    if (!_r.seats) return;
                    _r.seats.forEach(function(_s) { allSeatXs2.push(_s.x || 0); });
                    if (!gapDetected2 && _r.seats.length >= 2) {
                        var sortedXs2 = _r.seats.map(function(s) { return s.x || 0; }).sort(function(a, b) { return a - b; });
                        seatGap2 = Math.abs(sortedXs2[1] - sortedXs2[0]);
                        gapDetected2 = true;
                    }
                });
            }
            var secMinX2 = allSeatXs2.length > 0 ? Math.min.apply(null, allSeatXs2) : 0;
            var secMaxX2 = allSeatXs2.length > 0 ? Math.max.apply(null, allSeatXs2) : 0;
            var leftLabelX2 = section.x + secMinX2 - seatGap2;
            var rightLabelX2 = section.x + secMaxX2 + seatGap2;
            var rowLabelSize2 = Math.max(10, Math.round(seatFontSize2 * 1.1 * 10) / 10);
            var autoShowRowLabels2 = (sectionMeta2.auto_show_row_labels !== false);

            // Render seats using actual x/y coordinates
            if (section.rows) {
                section.rows.forEach(function(row) {
                    // Draw table shape if this row is a table. Must run BEFORE
                    // the empty-seats early return below: in the current data
                    // model, a "table" row carries the table geometry and zero
                    // seats — the surrounding chairs are stored as separate
                    // sibling rows. If we bail on empty seats we never paint
                    // the table.
                    if (row.is_table) {
                        var tableColor = section.background_color || section.color_hex || '#94A3B8';
                        var tcx = section.x + (row.center_x || 0);
                        var tcy = section.y + (row.center_y || 0);

                        if (row.table_type === 'round') {
                            var tr = row.radius || 30;
                            svg += '<circle cx="' + tcx + '" cy="' + tcy + '" r="' + tr + '" fill="' + tableColor + '" fill-opacity="0.45" stroke="' + tableColor + '" stroke-width="1.5" stroke-opacity="0.85"/>';
                        } else {
                            var tw = row.table_width || 80;
                            var th = row.table_height || 30;
                            svg += '<rect x="' + (tcx - tw/2) + '" y="' + (tcy - th/2) + '" width="' + tw + '" height="' + th + '" rx="4" fill="' + tableColor + '" fill-opacity="0.45" stroke="' + tableColor + '" stroke-width="1.5" stroke-opacity="0.85"/>';
                        }
                        // Table label
                        svg += '<text x="' + tcx + '" y="' + (tcy + 4) + '" text-anchor="middle" font-size="10" font-weight="700" fill="rgba(0,0,0,0.55)" class="pointer-events-none select-none">' + row.label + '</text>';
                    }

                    // Nothing more to draw for a row with no seats.
                    if (!row.seats || row.seats.length === 0) return;

                    // Row labels aligned on section-wide left/right columns (opt-out via metadata)
                    if (!row.is_table && autoShowRowLabels2) {
                        var firstSeat = row.seats[0];
                        if (firstSeat) {
                            var rlY = section.y + firstSeat.y + seatRadius2 * 0.4;
                            svg += '<text x="' + leftLabelX2 + '" y="' + rlY + '" text-anchor="end" font-size="' + rowLabelSize2 + '" font-weight="600" fill="rgba(0,0,0,0.7)" class="pointer-events-none select-none">' + row.label + '</text>';
                            svg += '<text x="' + rightLabelX2 + '" y="' + rlY + '" text-anchor="start" font-size="' + rowLabelSize2 + '" font-weight="600" fill="rgba(0,0,0,0.7)" class="pointer-events-none select-none">' + row.label + '</text>';
                        }
                    }

                    row.seats.forEach(function(seat) {
                        var seatCX = section.x + seat.x;
                        var seatCY = section.y + seat.y;

                        var isSelected = self.isSeatSelected(ticketTypeId, seat.id, seat.seat_uid);
                        var status = seat.status || 'available';
                        var isDisabled = (status === 'disabled' || seat.base_status === 'imposibil');

                        var seatColor, strokeColor, cursor, isClickable;

                        if (isDisabled) {
                            seatColor = '#D1D5DB';
                            strokeColor = '#9CA3AF';
                            cursor = 'not-allowed';
                            isClickable = false;
                        } else if (status === 'blocked') {
                            seatColor = '#D1D5DB';
                            strokeColor = '#9CA3AF';
                            cursor = 'not-allowed';
                            isClickable = false;
                        } else if (!isAllowed) {
                            seatColor = '#E5E7EB';
                            strokeColor = '#D1D5DB';
                            cursor = 'not-allowed';
                            isClickable = false;
                        } else if (isSelected) {
                            seatColor = '#a51c30';
                            strokeColor = '#7a141f';
                            cursor = 'pointer';
                            isClickable = true;
                        } else if (status === 'available') {
                            seatColor = ttColor;
                            strokeColor = '#fff';
                            cursor = 'pointer';
                            isClickable = true;
                        } else if (status === 'sold' || status === 'held') {
                            seatColor = '#9CA3AF';
                            strokeColor = '#6B7280';
                            cursor = 'not-allowed';
                            isClickable = false;
                        } else {
                            seatColor = '#E5E7EB';
                            strokeColor = '#D1D5DB';
                            cursor = 'not-allowed';
                            isClickable = false;
                        }

                        var clickHandler = isClickable ?
                            'onclick="EventPage.toggleSeat(\'' + ticketTypeId + '\', ' + seat.id + ', \'' + section.name.replace(/'/g, "\\'") + '\', \'' + row.label + '\', \'' + seat.label + '\', \'' + (seat.seat_uid || '') + '\')"' : '';

                        // Tooltip
                        var tooltipText;
                        if (isDisabled || status === 'blocked') {
                            tooltipText = 'Indisponibil';
                        } else {
                            tooltipText = section.name + ', Rând ' + row.label + ', Loc ' + seat.label;
                            if (!isAllowed) tooltipText += ' — indisponibil pentru acest bilet';
                            else if (status === 'sold') tooltipText += ' — vândut';
                            else if (status === 'held') tooltipText += ' — rezervat';
                        }

                        // Selected seats: larger radius and font
                        var drawRadius = isSelected ? seatRadius2 * 1.4 : seatRadius2;
                        var drawFontSize = isSelected ? Math.round(seatRadius2 * 1.2 * 10) / 10 : seatFontSize2;
                        var drawStrokeWidth = isSelected ? '1.5' : '0.5';

                        svg += '<g class="seat-hover" ' + clickHandler + ' style="cursor: ' + cursor + ';">' +
                            '<title>' + tooltipText + '</title>' +
                            '<circle cx="' + seatCX + '" cy="' + seatCY + '" r="' + drawRadius + '" fill="' + seatColor + '" stroke="' + strokeColor + '" stroke-width="' + drawStrokeWidth + '"/>';

                        if (!isDisabled && status !== 'blocked') {
                            svg += '<text x="' + seatCX + '" y="' + (seatCY + drawRadius * 0.35) + '" text-anchor="middle" font-size="' + drawFontSize + '" font-weight="600" fill="white" class="pointer-events-none select-none">' + seat.label + '</text>';
                        }

                        if (isDisabled || status === 'blocked') {
                            svg += '<line x1="' + (seatCX - xOff2) + '" y1="' + (seatCY - xOff2) + '" x2="' + (seatCX + xOff2) + '" y2="' + (seatCY + xOff2) + '" stroke="#6B7280" stroke-width="1.5" stroke-linecap="round"/>' +
                                   '<line x1="' + (seatCX + xOff2) + '" y1="' + (seatCY - xOff2) + '" x2="' + (seatCX - xOff2) + '" y2="' + (seatCY + xOff2) + '" stroke="#6B7280" stroke-width="1.5" stroke-linecap="round"/>';
                        }

                        svg += '</g>';
                    });
                });
            }

            svg += '</g>'; // Close section group
        });

        svg += '</svg>';
        container.innerHTML = svg;

        this.updateSeatSelectionSummary();
    },

    /**
     * Render seating map showing ALL sections using actual seat coordinates
     * Colors seats based on row-level ticket type assignments
     */
    renderSeatingMapAllSections(assignedSectionIds) {
        var self = this;
        var layout = this.seatingLayout;
        var container = document.getElementById('seat-map-svg');

        if (!layout || !layout.sections) {
            container.innerHTML = '<div class="text-center text-muted">Nu există hartă de locuri disponibilă.</div>';
            return;
        }

        var canvasW = layout.canvas_width || 1920;
        var canvasH = layout.canvas_height || 1080;

        var svg = '<svg viewBox="0 0 ' + canvasW + ' ' + canvasH + '" class="w-full h-full" style="min-width: ' + canvasW + 'px; min-height: ' + canvasH + 'px;" overflow="visible" preserveAspectRatio="xMidYMid meet">';
        svg += '<style>' +
            '.seat-hover { transition: transform 0.15s ease, filter 0.15s ease; }' +
            '.seat-hover:hover { filter: brightness(1.2); }' +
        '</style>';

        // Background image if exists
        if (layout.background_image) {
            var bgScale = layout.background_scale || 1;
            var bgX = layout.background_x || 0;
            var bgY = layout.background_y || 0;
            var bgOpacity = layout.background_opacity || 0.5;
            var bgW = canvasW * bgScale;
            var bgH = canvasH * bgScale;
            svg += '<image href="' + layout.background_image + '" x="' + bgX + '" y="' + bgY + '" width="' + bgW + '" height="' + bgH + '" opacity="' + bgOpacity + '" preserveAspectRatio="xMidYMid meet"/>';
        }

        // Render ALL sections
        layout.sections.forEach(function(section) {
            var rotation = section.rotation || 0;
            var cx = section.x + section.width / 2;
            var cy = section.y + section.height / 2;
            var transform = rotation !== 0 ? ' transform="rotate(' + rotation + ' ' + cx + ' ' + cy + ')"' : '';

            svg += '<g' + transform + '>';

            // Handle ICON sections (unchanged)
            if (section.section_type === 'icon') {
                var metadata = section.metadata || {};
                var iconSize = metadata.icon_size || 40;
                var bgColor = metadata.background_color || section.color_hex || '#3B82F6';
                var iconColor = metadata.icon_color || '#FFFFFF';
                var iconX = section.x;
                var iconY = section.y;

                var radius = iconSize / 2;
                svg += '<circle cx="' + (iconX + radius) + '" cy="' + (iconY + radius) + '" r="' + radius + '" fill="' + bgColor + '"/>';

                if (section.icon_svg) {
                    var innerSize = iconSize * 0.6;
                    var iconOffset = (iconSize - innerSize) / 2;
                    var iconSvgContent = section.icon_svg;
                    if (iconSvgContent.indexOf('<svg') !== -1) {
                        var viewBoxMatch = iconSvgContent.match(/viewBox="([^"]+)"/);
                        var viewBox = viewBoxMatch ? viewBoxMatch[1] : '0 0 512 512';
                        var innerMatch = iconSvgContent.match(/<g[^>]*>([\s\S]*?)<\/g>/);
                        var innerContent = innerMatch ? innerMatch[1] : '';
                        if (!innerContent) {
                            innerMatch = iconSvgContent.match(/<svg[^>]*>([\s\S]*?)<\/svg>/);
                            innerContent = innerMatch ? innerMatch[1] : '';
                        }
                        svg += '<svg x="' + (iconX + iconOffset) + '" y="' + (iconY + iconOffset) + '" width="' + innerSize + '" height="' + innerSize + '" viewBox="' + viewBox + '">';
                        svg += '<g fill="' + iconColor + '">' + innerContent.replace(/fill="[^"]*"/g, 'fill="' + iconColor + '"') + '</g>';
                        svg += '</svg>';
                    } else {
                        svg += '<svg x="' + (iconX + iconOffset) + '" y="' + (iconY + iconOffset) + '" width="' + innerSize + '" height="' + innerSize + '" viewBox="0 0 24 24">';
                        svg += '<path d="' + iconSvgContent + '" fill="' + iconColor + '"/>';
                        svg += '</svg>';
                    }
                }

                var labelY = iconY + iconSize + 12;
                var labelX = iconX + (iconSize / 2);
                svg += '<text x="' + labelX + '" y="' + labelY + '" text-anchor="middle" font-size="10" font-weight="500" fill="#1F2937" style="text-shadow: 0 0 3px white, 0 0 3px white;">' + (section.icon_label || section.name) + '</text>';

                svg += '</g>';
                return;
            }

            // Handle DECORATIVE sections (text, line, polygon)
            if (section.section_type === 'decorative') {
                svg += self.renderDecorativeSectionSvg(section);
                svg += '</g>';
                return;
            }

            // Handle GENERAL ACCESS sections (seatless, capacity-only): draw a
            // clickable zone. Clicking it routes to the linked ticket type in the
            // list, which sells via the normal quantity stepper + quota checkout
            // (no seat inventory involved).
            if (section.section_type === 'general') {
                var gaFill = section.color_hex || '#6366F1';
                var gaCx = section.x + section.width / 2;
                var gaCy = section.y + section.height / 2;
                svg += '<rect x="' + section.x + '" y="' + section.y + '" width="' + section.width + '" height="' + section.height + '" rx="' + (section.corner_radius || 8) + '" fill="' + gaFill + '" fill-opacity="0.16" stroke="' + gaFill + '" stroke-width="2" stroke-dasharray="6 4" style="cursor:pointer" onclick="EventPage.openGeneralAccessZone(' + section.id + ')"/>';
                svg += '<text x="' + gaCx + '" y="' + (gaCy - 3) + '" text-anchor="middle" font-size="14" font-weight="700" fill="' + gaFill + '" style="pointer-events:none;">' + (section.name || 'General Access') + '</text>';
                svg += '<text x="' + gaCx + '" y="' + (gaCy + 15) + '" text-anchor="middle" font-size="10" font-weight="500" fill="' + gaFill + '" style="pointer-events:none;">Acces general — click pentru bilete</text>';
                svg += '</g>';
                return;
            }

            // Seat size from section metadata (matching admin designer)
            var sectionMeta = section.metadata || {};
            var seatSize = parseInt(sectionMeta.seat_size) || 15;
            var seatRadius = seatSize / 2;
            var seatFontSize = Math.round(seatRadius * 0.85 * 10) / 10;
            var xOff = Math.round(seatRadius * 0.5 * 10) / 10;

            // Section-wide seat X bounds and gap — used to align row labels on a
            // single column per section (matches admin seating preview).
            var allSeatXs = [];
            var seatGap = seatRadius * 3;
            var gapDetected = false;
            if (section.rows) {
                section.rows.forEach(function(_r) {
                    if (!_r.seats) return;
                    _r.seats.forEach(function(_s) {
                        allSeatXs.push(_s.x || 0);
                    });
                    if (!gapDetected && _r.seats.length >= 2) {
                        var sortedXs = _r.seats.map(function(s) { return s.x || 0; }).sort(function(a, b) { return a - b; });
                        seatGap = Math.abs(sortedXs[1] - sortedXs[0]);
                        gapDetected = true;
                    }
                });
            }
            var secMinX = allSeatXs.length > 0 ? Math.min.apply(null, allSeatXs) : 0;
            var secMaxX = allSeatXs.length > 0 ? Math.max.apply(null, allSeatXs) : 0;
            var leftLabelX = section.x + secMinX - seatGap;
            var rightLabelX = section.x + secMaxX + seatGap;
            var rowLabelSize = Math.max(10, Math.round(seatFontSize * 1.1 * 10) / 10);
            var autoShowRowLabels = (sectionMeta.auto_show_row_labels !== false);

            // Render seats using actual x/y coordinates from the layout
            if (section.rows) {
                section.rows.forEach(function(row) {
                    // Draw table shape FIRST — table rows in the current data
                    // model have seats_count=0 (chairs are stored as sibling
                    // rows in the same section). The previous early-return on
                    // empty seats meant tables never painted on the public
                    // map. Color/opacity bumped from #6B7280 / 0.25 / 0.5 to
                    // #94A3B8 / 0.45 / 0.85 so tables read as real objects on
                    // a white background.
                    if (row.is_table) {
                        var tableColor2 = section.background_color || section.color_hex || '#94A3B8';
                        var tcx2 = section.x + (row.center_x || 0);
                        var tcy2 = section.y + (row.center_y || 0);

                        if (row.table_type === 'round') {
                            var tr2 = row.radius || 30;
                            svg += '<circle cx="' + tcx2 + '" cy="' + tcy2 + '" r="' + tr2 + '" fill="' + tableColor2 + '" fill-opacity="0.45" stroke="' + tableColor2 + '" stroke-width="1.5" stroke-opacity="0.85"/>';
                        } else {
                            var tw2 = row.table_width || 80;
                            var th2 = row.table_height || 30;
                            svg += '<rect x="' + (tcx2 - tw2/2) + '" y="' + (tcy2 - th2/2) + '" width="' + tw2 + '" height="' + th2 + '" rx="4" fill="' + tableColor2 + '" fill-opacity="0.45" stroke="' + tableColor2 + '" stroke-width="1.5" stroke-opacity="0.85"/>';
                        }
                        svg += '<text x="' + tcx2 + '" y="' + (tcy2 + 4) + '" text-anchor="middle" font-size="10" font-weight="700" fill="rgba(0,0,0,0.55)" class="pointer-events-none select-none">' + row.label + '</text>';
                    }

                    // Nothing more to draw for a row with no seats.
                    if (!row.seats || row.seats.length === 0) return;

                    // Row-based ticket type lookup (keep original order — first assigned type determines color)
                    var ticketTypesForRow = self.rowToTicketTypeMap[row.id] || [];
                    var isRowAssigned = ticketTypesForRow.length > 0;

                    // Seat color from the first ticket type assigned to this row
                    var availableSeatColor = isRowAssigned ? self.getTicketTypeColor(ticketTypesForRow[0]) : '#E5E7EB';

                    // Row labels aligned to section-wide leftmost/rightmost seat columns.
                    // Skipped when section opts out via metadata.auto_show_row_labels = false
                    // (organizers can add row names manually as decorative text instead).
                    if (!row.is_table && autoShowRowLabels) {
                        var firstSeat = row.seats[0];
                        if (firstSeat) {
                            var rlY = section.y + firstSeat.y + seatRadius * 0.4;
                            svg += '<text x="' + leftLabelX + '" y="' + rlY + '" text-anchor="end" font-size="' + rowLabelSize + '" font-weight="600" fill="rgba(0,0,0,0.7)" class="pointer-events-none select-none">' + row.label + '</text>';
                            svg += '<text x="' + rightLabelX + '" y="' + rlY + '" text-anchor="start" font-size="' + rowLabelSize + '" font-weight="600" fill="rgba(0,0,0,0.7)" class="pointer-events-none select-none">' + row.label + '</text>';
                        }
                    }

                    row.seats.forEach(function(seat) {
                        // Use actual x/y positions from layout data
                        var seatCX = section.x + seat.x;
                        var seatCY = section.y + seat.y;

                        var isSelected = self.isSeatSelectedAny(seat.id, seat.seat_uid);
                        var status = seat.status || 'available';
                        var isDisabled = (status === 'disabled' || seat.base_status === 'imposibil');

                        var seatColor, strokeColor, cursor, isClickable;

                        if (isDisabled) {
                            seatColor = '#D1D5DB';
                            strokeColor = '#9CA3AF';
                            cursor = 'not-allowed';
                            isClickable = false;
                        } else if (status === 'blocked') {
                            seatColor = '#D1D5DB';
                            strokeColor = '#9CA3AF';
                            cursor = 'not-allowed';
                            isClickable = false;
                        } else if (!isRowAssigned) {
                            seatColor = '#E5E7EB';
                            strokeColor = '#D1D5DB';
                            cursor = 'not-allowed';
                            isClickable = false;
                        } else if (isSelected) {
                            seatColor = '#a51c30';
                            strokeColor = '#7a141f';
                            cursor = 'pointer';
                            isClickable = true;
                        } else if (status === 'available') {
                            seatColor = availableSeatColor;
                            strokeColor = '#fff';
                            cursor = 'pointer';
                            isClickable = true;
                        } else if (status === 'sold' || status === 'held') {
                            seatColor = '#9CA3AF';
                            strokeColor = '#6B7280';
                            cursor = 'not-allowed';
                            isClickable = false;
                        } else {
                            seatColor = '#E5E7EB';
                            strokeColor = '#D1D5DB';
                            cursor = 'not-allowed';
                            isClickable = false;
                        }

                        // Click handler passes row ID for row-based ticket type detection
                        var clickHandler = isClickable ?
                            'onclick="EventPage.toggleSeatAuto(' + row.id + ', ' + seat.id + ', \'' + section.name.replace(/'/g, "\\'") + '\', \'' + row.label + '\', \'' + seat.label + '\', \'' + (seat.seat_uid || '') + '\')"' : '';

                        // Tooltip
                        var tooltipText;
                        if (isDisabled || status === 'blocked') {
                            tooltipText = 'Indisponibil';
                        } else {
                            tooltipText = section.name + ', Rând ' + row.label + ', Loc ' + seat.label;
                            if (ticketTypesForRow.length === 1) {
                                tooltipText += ' (' + ticketTypesForRow[0].name + ')';
                            } else if (ticketTypesForRow.length > 1) {
                                tooltipText += ' (' + ticketTypesForRow.map(function(t) { return t.name; }).join(' / ') + ')';
                            }
                            if (!isRowAssigned) {
                                tooltipText = 'Indisponibil';
                            } else if (status === 'sold') {
                                tooltipText += ' — vândut';
                            } else if (status === 'held') {
                                tooltipText += ' — rezervat';
                            }
                        }

                        // Selected seats: larger radius and font
                        var drawRadius = isSelected ? seatRadius * 1.4 : seatRadius;
                        var drawFontSize = isSelected ? Math.round(seatRadius * 1.2 * 10) / 10 : seatFontSize;
                        var drawStrokeWidth = isSelected ? '1.5' : '0.5';

                        // Render seat as circle at actual position (matching admin layout)
                        svg += '<g class="seat-hover" ' + clickHandler + ' style="cursor: ' + cursor + ';">' +
                            '<title>' + tooltipText + '</title>' +
                            '<circle cx="' + seatCX + '" cy="' + seatCY + '" r="' + drawRadius + '" fill="' + seatColor + '" stroke="' + strokeColor + '" stroke-width="' + drawStrokeWidth + '"/>';

                        // Seat label inside circle
                        if (!isDisabled && status !== 'blocked') {
                            svg += '<text x="' + seatCX + '" y="' + (seatCY + drawRadius * 0.35) + '" text-anchor="middle" font-size="' + drawFontSize + '" font-weight="600" fill="white" class="pointer-events-none select-none">' + seat.label + '</text>';
                        }

                        // X marker for disabled/blocked seats
                        if (isDisabled || status === 'blocked') {
                            svg += '<line x1="' + (seatCX - xOff) + '" y1="' + (seatCY - xOff) + '" x2="' + (seatCX + xOff) + '" y2="' + (seatCY + xOff) + '" stroke="#6B7280" stroke-width="1.5" stroke-linecap="round"/>' +
                                   '<line x1="' + (seatCX + xOff) + '" y1="' + (seatCY - xOff) + '" x2="' + (seatCX - xOff) + '" y2="' + (seatCY + xOff) + '" stroke="#6B7280" stroke-width="1.5" stroke-linecap="round"/>';
                        }

                        svg += '</g>';
                    });
                });
            }

            svg += '</g>';
        });

        svg += '</svg>';
        container.innerHTML = svg;

        this.updateSeatSelectionSummary();
    },

    /**
     * Check if a seat is selected for a ticket type
     */
    isSeatSelected(ticketTypeId, seatId, seatUid) {
        var seats = this.selectedSeats[ticketTypeId] || [];
        return seats.some(function(s) {
            // Compare on both id and seat_uid — cart-restored selections
            // carry seat_uid but NOT the per-render seat.id (it's only
            // assigned when the map renders), so an id-only check would
            // mark every restored seat as 'not selected' on the map.
            if (seatId != null && s.id === seatId) return true;
            if (seatUid && s.seat_uid === seatUid) return true;
            return false;
        });
    },

    /**
     * Check if a seat is selected in ANY ticket type
     */
    isSeatSelectedAny(seatId, seatUid) {
        var self = this;
        return Object.keys(this.selectedSeats).some(function(ttId) {
            return self.selectedSeats[ttId].some(function(s) {
                if (seatId != null && s.id === seatId) return true;
                if (seatUid && s.seat_uid === seatUid) return true;
                return false;
            });
        });
    },

    /**
     * Find ticket types for a row (row-based assignment)
     */
    findTicketTypesForRow(rowId) {
        return this.rowToTicketTypeMap[rowId] || [];
    },

    /**
     * Toggle seat selection - auto-detects ticket type from row
     * If row has multiple ticket types, shows a chooser popup
     */
    toggleSeatAuto(rowId, seatId, sectionName, rowLabel, seatLabel, seatUid) {
        var self = this;

        // First check if seat is already selected in any ticket type — if so, deselect
        var existingTtId = null;
        Object.keys(this.selectedSeats).forEach(function(ttId) {
            var seats = self.selectedSeats[ttId] || [];
            if (seats.some(function(s) { return s.id === seatId; })) {
                existingTtId = ttId;
            }
        });

        if (existingTtId) {
            var idx = this.selectedSeats[existingTtId].findIndex(function(s) { return s.id === seatId; });
            if (idx >= 0) {
                this.selectedSeats[existingTtId].splice(idx, 1);
                this.quantities[existingTtId] = this.selectedSeats[existingTtId].length;
            }
            this.refreshSeatingMap();
            return;
        }

        // Find ticket types for this row
        var ticketTypes = this.findTicketTypesForRow(rowId);

        if (!ticketTypes || ticketTypes.length === 0) {
            console.warn('[EventPage] No ticket type found for row:', rowId);
            return;
        }

        // "Bilet gratuit cu cod": a free-with-code type stops being offered
        // once its limit (max per order / chosen count) is reached. Rows
        // without such a type are untouched.
        if (ticketTypes.some(function(t) { return t.is_free_with_code; })) {
            var offered = ticketTypes.filter(function(t) {
                return !t.is_free_with_code || self.getFreeRemaining(t) > 0;
            });
            if (offered.length === 0) {
                self.freeLimitNotice(ticketTypes.find(function(t) { return t.is_free_with_code; }));
                return;
            }
            ticketTypes = offered;
        }

        if (ticketTypes.length === 1) {
            // Single ticket type — select directly
            this.selectSeatForTicketType(ticketTypes[0], seatId, sectionName, rowLabel, seatLabel, seatUid);
        } else {
            // Multiple ticket types — show chooser
            this.showTicketTypeChooser(ticketTypes, seatId, sectionName, rowLabel, seatLabel, seatUid);
        }
    },

    /**
     * Select a seat for a specific ticket type
     */
    selectSeatForTicketType(tt, seatId, sectionName, rowLabel, seatLabel, seatUid) {
        var ticketTypeId = String(tt.id);

        // "Bilet gratuit cu cod": the free type is capped (max_per_order and
        // the chosen count). Regular ticket types keep having no map limit.
        if (tt.is_free_with_code) {
            if ((this.selectedSeats[ticketTypeId] || []).length >= this.getFreeTypeLimit(tt)) {
                this.freeLimitNotice(tt);
                return;
            }
        }

        if (!this.selectedSeats[ticketTypeId]) {
            this.selectedSeats[ticketTypeId] = [];
        }

        this.selectedSeats[ticketTypeId].push({
            id: seatId,
            seat_uid: seatUid,
            section: sectionName,
            row: rowLabel,
            seat: seatLabel
        });

        this.quantities[ticketTypeId] = this.selectedSeats[ticketTypeId].length;
        console.log('[EventPage] Selected seat for', tt.name, ':', this.selectedSeats[ticketTypeId]);
        this.refreshSeatingMap();
    },

    /**
     * Show popup for choosing ticket type when a row has multiple types
     */
    showTicketTypeChooser(ticketTypes, seatId, sectionName, rowLabel, seatLabel, seatUid) {
        var existing = document.getElementById('tt-chooser-popup');
        if (existing) existing.remove();

        var popup = document.createElement('div');
        popup.id = 'tt-chooser-popup';
        popup.className = 'fixed inset-0 z-[9999] flex items-center justify-center';
        popup.style.background = 'rgba(0,0,0,0.4)';

        var html = '<div class="bg-white rounded-xl shadow-2xl p-5 max-w-xs w-full mx-4 mobile:max-w-md">';
        html += '<div class="text-sm font-semibold text-gray-700 mb-1">Alege tipul de bilet</div>';
        html += '<div class="text-xs text-gray-500 mb-2">' + sectionName + ', Rând ' + rowLabel + ', Loc ' + seatLabel + '</div>';
        html += '<div class="text-xs text-blue-600 bg-blue-50 rounded-lg px-3 py-2 mb-3">Acest loc are alocate mai multe tipuri de bilete. Alege-l pe cel care ți se potrivește.</div>';

        var self = this;
        ticketTypes.forEach(function(tt) {
            var color = self.getTicketTypeColor(tt);
            var sn = sectionName.replace(/'/g, "\\'");
            html += '<button onclick="EventPage.chooserSelect(' + tt.id + ', ' + seatId + ', \'' + sn + '\', \'' + rowLabel + '\', \'' + seatLabel + '\', \'' + (seatUid || '') + '\')" ' +
                'class="w-full text-left px-3 py-2.5 mb-1.5 rounded-lg border border-gray-200 hover:border-gray-400 hover:bg-gray-50 flex items-center gap-3 transition-colors" aria-label="Alege tipul de bilet: ' + tt.name + '">' +
                '<span class="w-4 h-4 rounded-full flex-shrink-0" style="background:' + color + '"></span>' +
                '<span class="text-sm font-medium text-gray-800">' + tt.name + '</span>' +
                (tt.is_free_with_code
                    ? '<span class="text-xs ml-auto" style="color:#059669;font-weight:700;">Gratuit <span style="font-weight:500;">(' + self._freeRemainingLabel(tt) + ')</span></span>'
                    : '<span class="text-xs text-gray-500 ml-auto">' + tt.price.toFixed(2) + ' lei</span>') +
                '</button>';
        });

        html += '<button onclick="document.getElementById(\'tt-chooser-popup\').remove()" class="w-full text-center text-xs text-gray-400 mt-2 py-1 hover:text-gray-600 transition-colors" aria-label="Anulează">Anulează</button>';
        html += '</div>';

        popup.innerHTML = html;
        popup.addEventListener('click', function(e) {
            if (e.target === popup) popup.remove();
        });
        document.body.appendChild(popup);
    },

    /**
     * Handle ticket type selection from chooser popup
     */
    chooserSelect(ticketTypeId, seatId, sectionName, rowLabel, seatLabel, seatUid) {
        var popup = document.getElementById('tt-chooser-popup');
        if (popup) popup.remove();

        var tt = this.ticketTypes.find(function(t) { return t.id === ticketTypeId; });
        if (tt) {
            this.selectSeatForTicketType(tt, seatId, sectionName, rowLabel, seatLabel, seatUid);
        }
    },

    /**
     * Refresh seating map and all related panels
     */
    refreshSeatingMap() {
        var allAssignedSectionIds = Object.keys(this.sectionToTicketTypeMap).map(function(id) { return parseInt(id); });
        this.renderSeatingMapAllSections(allAssignedSectionIds);
        this.renderSelectedTicketsPanel();
        this.renderModalTicketTypes(this.currentTicketTypeId);
        this.updateSeatSelectionSummary();
        // Keeps the free-seat counter in the modal bar current (no-op otherwise).
        this.renderSeatModalFreeCodeBar();
    },

    /**
     * Toggle seat selection (old method - kept for compatibility)
     */
    toggleSeat(ticketTypeId, seatId, sectionName, rowLabel, seatLabel, seatUid) {
        var self = this;
        if (!this.selectedSeats[ticketTypeId]) {
            this.selectedSeats[ticketTypeId] = [];
        }

        var tt = this.ticketTypes.find(function(t) { return String(t.id) === String(ticketTypeId); });

        var existingIndex = this.selectedSeats[ticketTypeId].findIndex(function(s) { return s.id === seatId; });

        if (existingIndex >= 0) {
            // Deselect
            this.selectedSeats[ticketTypeId].splice(existingIndex, 1);
        } else {
            // "Bilet gratuit cu cod": only the free type is capped.
            if (tt && tt.is_free_with_code && this.selectedSeats[ticketTypeId].length >= this.getFreeTypeLimit(tt)) {
                this.freeLimitNotice(tt);
                return;
            }
            // Select - no limit, user can select as many as they want
            this.selectedSeats[ticketTypeId].push({
                id: seatId,
                seat_uid: seatUid, // Include seat_uid for API calls
                section: sectionName,
                row: rowLabel,
                seat: seatLabel
            });
        }

        // Update quantities to match selected seats count
        this.quantities[ticketTypeId] = this.selectedSeats[ticketTypeId].length;

        console.log('[EventPage] Selected seats:', this.selectedSeats[ticketTypeId]);

        // Re-render map to update selection visual
        var allowedSectionIds = tt.seating_sections.map(function(s) { return s.id; });
        this.renderSeatingMap(allowedSectionIds, ticketTypeId);

        // Update sidebar to show selection count
        this.renderModalTicketTypes(ticketTypeId);
    },

    /**
     * Update seat selection summary in modal footer
     */
    updateSeatSelectionSummary() {
        var self = this;
        var totalSeats = 0;
        var totalPrice = 0;
        var seatDetails = [];

        // Calculate totals across ALL ticket types
        Object.keys(this.selectedSeats).forEach(function(ttId) {
            var seats = self.selectedSeats[ttId] || [];
            var tt = self.ticketTypes.find(function(t) { return String(t.id) === String(ttId); });
            var price = tt ? tt.price : 0;

            totalSeats += seats.length;
            totalPrice += seats.length * price;

            seats.forEach(function(s) {
                seatDetails.push({
                    ticketType: tt ? tt.name : 'Bilet',
                    section: s.section,
                    row: s.row,
                    seat: s.seat
                });
            });
        });

        // Update desktop sidebar
        var desktopCount = document.getElementById('selected-seats-count');
        var desktopTotal = document.getElementById('selected-seats-total');
        if (desktopCount) desktopCount.textContent = totalSeats;
        if (desktopTotal) desktopTotal.textContent = totalPrice.toFixed(2) + ' lei';

        // Update mobile bottom bar
        var mobileCount = document.getElementById('mobile-seats-count');
        var mobileTotal = document.getElementById('mobile-seats-total');
        var mobileBuyBtn = document.getElementById('mobile-seats-buy-btn');
        if (mobileCount) mobileCount.textContent = totalSeats + (totalSeats === 1 ? ' loc selectat' : ' locuri selectate');
        if (mobileTotal) mobileTotal.textContent = totalPrice.toFixed(2) + ' lei';
        if (mobileBuyBtn) {
            mobileBuyBtn.textContent = totalSeats > 0 ? 'Cumpără bilete' : 'Selectează locuri';
            mobileBuyBtn.disabled = totalSeats === 0;
            mobileBuyBtn.style.opacity = totalSeats > 0 ? '1' : '0.5';
        }
        // Show "Vezi bilete ↑" hint on the bottom-bar summary only after at least
        // one seat is picked, so the user knows that summary is tap-able.
        var mobileHint = document.getElementById('seat-mobile-selected-hint');
        if (mobileHint) {
            mobileHint.classList.toggle('hidden', totalSeats === 0);
            mobileHint.classList.toggle('inline-flex', totalSeats > 0);
        }

        // Update header count for desktop sidebar
        var headerCount = document.getElementById('selected-tickets-count-header');
        if (headerCount) headerCount.textContent = totalSeats + (totalSeats === 1 ? ' bilet' : ' bilete');

        // Update title & subtitle
        var title = document.getElementById('seat-selection-title');
        if (title) {
            title.textContent = totalSeats > 0 ? 'Ai selectat ' + totalSeats + (totalSeats === 1 ? ' loc' : ' locuri') : 'Alege locurile';
        }
        var subtitle = document.getElementById('seat-selection-subtitle');
        if (seatDetails.length > 0) {
            var details = seatDetails.map(function(d) {
                return d.section + ', rând ' + d.row + ', loc ' + d.seat;
            }).slice(0, 3).join('; ');
            if (seatDetails.length > 3) {
                details += ' și încă ' + (seatDetails.length - 3) + ' locuri';
            }
            subtitle.textContent = 'Selectate: ' + details;
        } else {
            subtitle.textContent = 'Selectează locurile dorite pe hartă';
        }
    },

    /** 
     * Close seat selection modal - syncs quantities with selected seats
     */
    closeSeatSelection() {
        var self = this;

        // Sync quantities for all ticket types based on selected seats
        Object.keys(this.selectedSeats).forEach(function(ttId) {
            self.quantities[ttId] = self.selectedSeats[ttId].length;
        });

        // Hide modal
        document.getElementById('seat-selection-modal').classList.add('hidden');
        document.body.style.overflow = '';

        // Re-render ticket types to show updated selections
        this.renderTicketTypes();

        // Update cart summary
        this.updateCart();

        // Update checkout button
        this.updateCheckoutButton();

        console.log('[EventPage] Modal closed, quantities synced:', this.quantities);
    },

    /**
     * General Access zone clicked on the seat map. GA sections have no seats — they
     * sell via the linked ticket type's normal quantity stepper + quota checkout.
     * So we close the seat map and jump to that ticket in the list (the proven,
     * non-seated purchase path). No seat/hold state is touched.
     */
    openGeneralAccessZone(sectionId) {
        var layout = this.seatingLayout;
        var sections = (layout && layout.sections) || [];
        var section = sections.find(function (s) { return Number(s.id) === Number(sectionId); });
        var ids = ((section && section.general_access_ticket_type_ids) || []).map(Number);

        // First linked ticket type that this event actually offers.
        var tt = (this.ticketTypes || []).find(function (t) { return ids.indexOf(Number(t.id)) !== -1; });

        // Close the seat map so the ticket list (with its quantity stepper) is visible.
        this.closeSeatSelection();

        if (!tt) return;

        setTimeout(function () {
            var card = document.querySelector('[data-ticket="' + tt.id + '"]');
            if (!card) return;
            card.scrollIntoView({ behavior: 'smooth', block: 'center' });
            card.classList.add('ring-2', 'ring-primary', 'ring-offset-2');
            setTimeout(function () { card.classList.remove('ring-2', 'ring-primary', 'ring-offset-2'); }, 2200);
        }, 200);
    },

    /**
     * Confirm seat selection, add to cart, and redirect to cart page
     */
    async confirmSeatSelection() {
        var self = this;

        // Check if any seats are selected across all ticket types
        var totalSeats = 0;
        Object.keys(this.selectedSeats).forEach(function(ttId) {
            totalSeats += self.selectedSeats[ttId].length;
        });

        if (totalSeats === 0) {
            alert('Te rugăm să selectezi cel puțin un loc.');
            return;
        }

        // "Bilet gratuit cu cod": free companion seats need a paid seat of
        // this event (no-op when the page has no free-with-code type).
        var freeError = this.validateFreeSelection({ seatedOnly: true });
        if (freeError) {
            this.showFreeError(freeError);
            return;
        }

        // Update quantities for all ticket types based on selected seats
        Object.keys(this.selectedSeats).forEach(function(ttId) {
            self.quantities[ttId] = self.selectedSeats[ttId].length;
        });

        // Hide modal (don't call closeSeatSelection to avoid double-syncing)
        document.getElementById('seat-selection-modal').classList.add('hidden');
        document.body.style.overflow = '';

        // Re-render ticket types to show updated count
        this.renderTicketTypes();

        // Update cart display
        this.updateCart();

        // Add to cart and redirect
        console.log('[EventPage] Seats confirmed, total:', totalSeats);
        console.log('[EventPage] Selected seats by ticket type:', this.selectedSeats);
        console.log('[EventPage] Quantities:', this.quantities);

        // IMPORTANT: Clear existing items for this event from cart first
        // This prevents the "adding to existing quantity" problem
        this.clearEventFromCart();

        // Add tickets to cart with seat information (wait for API to complete)
        await this.addToCartWithSeats();

        // Redirect to cart page (only after seats are successfully held)
        window.location.href = '/cos';
    },

    /**
     * Read the cart for this event and re-hydrate this.quantities and
     * this.selectedSeats. Without this the page mounts with everything
     * at zero even though the cart icon shows N items — when the user
     * clicks back from /checkout / /cos they need to see what they
     * already had picked, otherwise they may try to re-pick and end up
     * with an inconsistent cart.
     */
    restoreSelectionFromCart() {
        if (!this.event || !this.event.id || typeof AmbiletCart === 'undefined') return;

        var eventId = this.event.id;
        var self = this;

        // Reset state — cart is the source of truth on (re)mount / bfcache
        // restore. Without this, a user who emptied the cart but kept the
        // page in bfcache would still have stale selectedSeats in memory.
        this.quantities = {};
        this.selectedSeats = {};

        var items = AmbiletCart.getItems();
        items.forEach(function(item) {
            if (item.eventId !== eventId) return;
            var ttId = item.ticketTypeId;
            if (!ttId) return;
            // Quantity always restores
            self.quantities[ttId] = item.quantity || 0;
            // Seats restore only when the cart item carries them
            if (Array.isArray(item.seats) && item.seats.length > 0) {
                self.selectedSeats[ttId] = item.seats.map(function(s) {
                    return {
                        id: s.id || s.seat_uid,
                        seat_uid: s.seat_uid,
                        section: s.section || s.section_name,
                        row: s.row || s.row_label,
                        seat: s.seat || s.seat_label,
                    };
                });
            }
        });
        console.log('[EventPage] Restored from cart:', { quantities: this.quantities, selectedSeats: this.selectedSeats });
    },

    /**
     * Compare in-memory selectedSeats against what the cart actually holds
     * for this event. True only when every selected seat (by seat_uid) is
     * already present in the cart with the same ticket type.
     */
    areSelectedSeatsInCart() {
        if (!this.event || !this.event.id || typeof AmbiletCart === 'undefined') return false;
        var eventId = this.event.id;
        var ticketTypeIds = Object.keys(this.selectedSeats || {});
        if (ticketTypeIds.length === 0) return false;

        var items = AmbiletCart.getItems().filter(function(it) { return it.eventId === eventId; });

        for (var i = 0; i < ticketTypeIds.length; i++) {
            var ttId = ticketTypeIds[i];
            var memSeats = this.selectedSeats[ttId] || [];
            if (memSeats.length === 0) continue;

            var cartItem = items.find(function(it) { return String(it.ticketTypeId) === String(ttId); });
            if (!cartItem || !Array.isArray(cartItem.seats) || cartItem.seats.length !== memSeats.length) return false;

            var memUids = memSeats.map(function(s) { return s.seat_uid || s.id; }).sort();
            var cartUids = cartItem.seats.map(function(s) { return s.seat_uid || s.id; }).sort();
            for (var j = 0; j < memUids.length; j++) {
                if (memUids[j] !== cartUids[j]) return false;
            }
        }
        return true;
    },

    /**
     * Render an inline banner at the top of the ticket area listing
     * the seats currently held for this event. Lets the customer SEE
     * what they had picked before clicking back on the browser. Hidden
     * when there's nothing to show.
     */
    renderCartSeatBanner() {
        var container = document.getElementById('cart-seat-banner');
        if (!container) {
            // Inject the container once if the template doesn't include it
            var anchor = document.getElementById('ticket-types-container')
                || document.querySelector('[data-ticket-types]');
            if (!anchor) return;
            container = document.createElement('div');
            container.id = 'cart-seat-banner';
            anchor.parentNode.insertBefore(container, anchor);
        }

        if (!this.event || !this.event.id || typeof AmbiletCart === 'undefined') {
            container.innerHTML = '';
            return;
        }

        var eventId = this.event.id;
        var items = AmbiletCart.getItems().filter(function(item) {
            return item.eventId === eventId
                && Array.isArray(item.seats)
                && item.seats.length > 0;
        });

        if (items.length === 0) {
            container.innerHTML = '';
            return;
        }

        var seatRows = items.map(function(item) {
            var ttName = (item.ticketType && item.ticketType.name) || 'Bilet';
            var seatList = item.seats.map(function(s) {
                var section = s.section || s.section_name || '';
                var row = s.row || s.row_label || '';
                var seat = s.seat || s.seat_label || '';
                return [section, row ? 'R' + row : '', seat ? 'L' + seat : ''].filter(Boolean).join(' · ');
            }).join('<br>');
            return ''
                + '<div style="margin-bottom:8px;">'
                +   '<div style="font-weight:600;color:#0f172a;">' + ttName + ' (' + item.seats.length + ')</div>'
                +   '<div style="font-size:13px;color:#475569;line-height:1.5;">' + seatList + '</div>'
                + '</div>';
        }).join('');

        container.innerHTML = ''
            + '<div style="margin:0 0 16px;padding:14px 16px;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:12px;">'
            +   '<div style="display:flex;align-items:flex-start;gap:10px;">'
            +     '<svg style="width:20px;height:20px;color:#059669;flex-shrink:0;margin-top:2px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>'
            +     '<div style="flex:1;">'
            +       '<div style="font-weight:700;color:#065f46;margin-bottom:6px;">Ai locuri rezervate în coș</div>'
            +       seatRows
            +       '<div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap;">'
            +         '<a href="/checkout" style="display:inline-flex;align-items:center;gap:6px;padding:6px 14px;font-size:13px;font-weight:600;color:#fff;background:#059669;border-radius:8px;text-decoration:none;">Continuă plata</a>'
            +         '<a href="/cos" style="display:inline-flex;align-items:center;gap:6px;padding:6px 14px;font-size:13px;font-weight:600;color:#065f46;background:#fff;border:1px solid #a7f3d0;border-radius:8px;text-decoration:none;">Vezi coșul</a>'
            +       '</div>'
            +     '</div>'
            +   '</div>'
            + '</div>';
    },

    /**
     * Clear all items for the current event from the cart
     */
    clearEventFromCart() {
        if (!this.event || !this.event.id) return;

        var eventId = this.event.id;
        var items = AmbiletCart.getItems();
        var filteredItems = items.filter(function(item) {
            return item.eventId !== eventId;
        });

        // Only save if something was removed
        if (filteredItems.length !== items.length) {
            AmbiletCart.save(filteredItems);
            console.log('[EventPage] Cleared', items.length - filteredItems.length, 'items for event', eventId);
        }
    },

    /**
     * Add to cart with seat information (for seated events)
     * Calls API to hold seats before adding to local cart
     */
    async addToCartWithSeats() {
        var self = this;
        var commissionRate = this.event.commission_rate || 5;
        var commissionMode = this.event.commission_mode || 'included';
        var eventSeatingId = this.seatingLayout?.event_seating_id;

        console.log('[EventPage] addToCartWithSeats called');
        console.log('[EventPage] Selected seats:', this.selectedSeats);
        console.log('[EventPage] Event seating ID:', eventSeatingId);

        // Build event data once
        var targetPrice = self.event.target_price ? parseFloat(self.event.target_price) : null;
        var eventData = {
            id: self.event.id,
            title: self.event.title,
            slug: self.event.slug,
            start_date: self.event.start_date || self.event.date,
            start_time: self.event.start_time,
            // Forward the schedule shape so /cos can render a date range
            // for festivals (mirrors the non-seated path above).
            duration_mode: self.event.duration_mode || null,
            end_date: self.event.end_date || null,
            range_start_date: self.event.range_start_date || null,
            range_end_date: self.event.range_end_date || null,
            range_start_time: self.event.range_start_time || null,
            range_end_time: self.event.range_end_time || null,
            image: self.event.image,
            venue: self.event.venue,
            taxes: self.event.taxes || [],
            target_price: targetPrice,
            commission_rate: commissionRate,
            commission_mode: commissionMode,
            preview_token: self.previewToken || null
        };

        // Get cart once before the loop
        var cart = AmbiletCart.getCart();

        // For each ticket type with selected seats, hold via API then add to cart
        var ticketTypeIds = Object.keys(this.selectedSeats);

        for (var i = 0; i < ticketTypeIds.length; i++) {
            var ticketTypeId = ticketTypeIds[i];
            var seats = self.selectedSeats[ticketTypeId];
            if (!seats || seats.length === 0) continue;

            var tt = self.ticketTypes.find(function(t) { return String(t.id) === String(ticketTypeId); });
            if (!tt) {
                console.warn('[EventPage] Ticket type not found:', ticketTypeId);
                continue;
            }

            var basePrice = tt.price;
            var baseOriginalPrice = tt.original_price;

            if (targetPrice && basePrice < targetPrice) {
                baseOriginalPrice = targetPrice;
            }

            var ticketTypeData = {
                id: tt.id,
                name: tt.name,
                price: basePrice,
                original_price: baseOriginalPrice,
                description: tt.description,
                commission: tt.commission || null,
                commission_floor: Number(tt.commission_floor) || 0,
                is_refundable: tt.is_refundable || false
            };

            // Extract seat_uids for API call
            var seatUids = seats.map(function(s) { return s.seat_uid; }).filter(function(uid) { return uid; });

            // If we have event_seating_id and seat_uids, call API to hold seats
            if (eventSeatingId && seatUids.length > 0) {
                try {
                    console.log('[EventPage] Calling API to hold seats:', seatUids);

                    var apiPayload = {
                        event_id: self.event.id,
                        ticket_type_id: tt.id,
                        event_seating_id: eventSeatingId,
                        seat_uids: seatUids,
                        seats: seats.map(function(s) {
                            return {
                                seat_uid: s.seat_uid,
                                section_name: s.section,
                                row_label: s.row,
                                seat_label: s.seat
                            };
                        })
                    };
                    if (self.previewToken) {
                        apiPayload.preview_token = self.previewToken;
                    }
                    var response = await AmbiletAPI.post('/cart/items/with-seats', apiPayload);

                    if (response.success && response.data) {
                        console.log('[EventPage] Seats held successfully:', response.data);

                        // Get hold expiry from API response
                        var holdExpiresAt = response.data.hold_expires_at || null;

                        // Update cart items from API response (seats are now held server-side)
                        var itemKey = self.event.id + '_' + tt.id;
                        cart.items = cart.items.filter(function(item) { return item.key !== itemKey; });

                        cart.items.push({
                            key: itemKey,
                            eventId: self.event.id,
                            event: {
                                id: eventData.id,
                                title: eventData.title,
                                slug: eventData.slug,
                                date: eventData.start_date,
                                time: eventData.start_time,
                                image: eventData.image,
                                venue: eventData.venue,
                                city: eventData.venue?.city,
                                taxes: eventData.taxes,
                                target_price: eventData.target_price,
                                commission_rate: eventData.commission_rate,
                                commission_mode: eventData.commission_mode,
                                preview_token: eventData.preview_token
                            },
                            ticketTypeId: tt.id,
                            ticketType: {
                                id: ticketTypeData.id,
                                name: ticketTypeData.name,
                                price: ticketTypeData.price,
                                originalPrice: ticketTypeData.original_price,
                                description: ticketTypeData.description,
                                commission: ticketTypeData.commission || null,
                                commission_floor: Number(ticketTypeData.commission_floor) || 0,
                                is_refundable: ticketTypeData.is_refundable || false,
                                ...(tt.is_free_with_code ? { is_free_with_code: true } : {}),
                                ...(tt.offer ? { offer: tt.offer } : {})
                            },
                            quantity: seats.length,
                            seats: seats,
                            seat_uids: seatUids,
                            event_seating_id: eventSeatingId,
                            hold_expires_at: holdExpiresAt,
                            addedAt: new Date().toISOString()
                        });
                    } else {
                        // Handle API error — surface the server's message so
                        // "some seats no longer available" isn't hidden behind
                        // a generic banner.
                        var errorMsg = response.message || 'Locurile selectate nu mai sunt disponibile';
                        console.error('[EventPage] Failed to hold seats:', errorMsg, response.data);
                        alert(errorMsg);
                        // Refresh the map so the offending seats switch to the
                        // correct (held/sold) colour and the user can pick
                        // other ones immediately.
                        self.refreshSeatStatuses().then(function () {
                            if (self.seatSelectionModal) {
                                self.renderSeatingMapAllSections(Object.keys(self.sectionToTicketTypeMap || {}).map(function (id) { return parseInt(id); }));
                            }
                        });
                        return; // Stop processing
                    }
                } catch (error) {
                    // AmbiletAPI throws APIError for non-2xx responses — its
                    // .message comes from the server body, so prefer it over
                    // the opaque generic string.
                    console.error('[EventPage] API error holding seats:', error, error && error.data);
                    var serverMsg = (error && typeof error.message === 'string' && error.message.length > 0 && error.message !== 'An error occurred')
                        ? error.message
                        : 'A apărut o eroare la rezervarea locurilor. Vă rugăm încercați din nou.';
                    // Append the specific seats that couldn't be held when the
                    // server provided them, so the user sees which ones to swap.
                    var unavailable = error && error.data && error.data.unavailable_seats;
                    if (Array.isArray(unavailable) && unavailable.length > 0) {
                        var labels = unavailable.map(function (uid) {
                            var match = seats.find(function (s) { return s.seat_uid === uid; });
                            return match ? (match.section + ' · Rând ' + match.row + ' · Loc ' + match.seat) : uid;
                        });
                        serverMsg += '\n\nLocuri indisponibile: ' + labels.join(', ');
                    }
                    alert(serverMsg);
                    // Refresh map so already-held seats show as unavailable.
                    self.refreshSeatStatuses().then(function () {
                        if (self.seatSelectionModal) {
                            self.renderSeatingMapAllSections(Object.keys(self.sectionToTicketTypeMap || {}).map(function (id) { return parseInt(id); }));
                        }
                    });
                    return; // Stop processing
                }
            } else {
                // Fallback: no event_seating_id (shouldn't happen for seated events)
                console.warn('[EventPage] No event_seating_id, adding to cart without API hold');

                var itemKey = self.event.id + '_' + tt.id;
                cart.items = cart.items.filter(function(item) { return item.key !== itemKey; });

                cart.items.push({
                    key: itemKey,
                    eventId: self.event.id,
                    event: {
                        id: eventData.id,
                        title: eventData.title,
                        slug: eventData.slug,
                        date: eventData.start_date,
                        time: eventData.start_time,
                        image: eventData.image,
                        venue: eventData.venue,
                        city: eventData.venue?.city,
                        taxes: eventData.taxes,
                        target_price: eventData.target_price,
                        commission_rate: eventData.commission_rate,
                        commission_mode: eventData.commission_mode,
                        preview_token: eventData.preview_token
                    },
                    ticketTypeId: tt.id,
                    ticketType: {
                        id: ticketTypeData.id,
                        name: ticketTypeData.name,
                        price: ticketTypeData.price,
                        originalPrice: ticketTypeData.original_price,
                        description: ticketTypeData.description,
                        commission: ticketTypeData.commission || null,
                        commission_floor: Number(ticketTypeData.commission_floor) || 0,
                        is_refundable: ticketTypeData.is_refundable || false,
                        ...(tt.is_free_with_code ? { is_free_with_code: true } : {}),
                        ...(tt.offer ? { offer: tt.offer } : {})
                    },
                    quantity: seats.length,
                    seats: seats,
                    addedAt: new Date().toISOString()
                });
            }
        }

        // Save the cart once after all items are added
        AmbiletCart.save(cart.items);

        // "Bilet gratuit cu cod": carry the flyer code with the cart (after the
        // save, which prunes codes of events without free lines).
        self.syncCartFreeCode();

        // Start reservation timer (15 minutes)
        if (typeof AmbiletCart.startReservationTimer === 'function') {
            AmbiletCart.startReservationTimer();
        }

        // CAPI AddToCart for seated flow (Layer B bridge — backend forwards
        // to Meta Graph API). The seated flow bypasses AmbiletCart.addItem
        // (which has its own trackAddToCart hook), so we fire one event per
        // ticket type aggregating the held seats.
        try {
            if (window.EPASTracking && typeof EPASTracking.trackAddToCart === 'function') {
                for (var k = 0; k < ticketTypeIds.length; k++) {
                    var ttId = ticketTypeIds[k];
                    var sts = self.selectedSeats[ttId];
                    var ttRef = self.ticketTypes.find(function (t) { return String(t.id) === String(ttId); });
                    if (!ttRef || !sts || sts.length === 0) continue;
                    EPASTracking.trackAddToCart(
                        self.event.id,
                        ttRef.id,
                        sts.length,
                        ttRef.price || 0,
                        'RON',
                        {
                            marketplace_event_id: self.event.id,
                            content_name: ttRef.name || null,
                        }
                    );
                }
            }
        } catch (e) {
            // Tracking must never break the seating flow
        }

        console.log('[EventPage] Cart after adding seats:', AmbiletCart.getCart());
    },

    /**
     * Load and inject organizer-specific tracking scripts
     */
    async loadOrganizerTracking(organizerId) {
        // event.php already rendered this organizer's pixels server-side
        if (window.__ambOrgTrackingId && String(window.__ambOrgTrackingId) === String(organizerId)) return;
        try {
            var response = await fetch(
                window.AMBILET.apiUrl + '?action=tracking.organizer-scripts&organizer_id=' + organizerId
            );
            var data = await response.json();
            if (!data.success || !data.data) return;

            // Inject head scripts
            if (data.data.head_scripts) {
                var headDiv = document.createElement('div');
                headDiv.innerHTML = data.data.head_scripts;
                var scripts = headDiv.querySelectorAll('script');
                scripts.forEach(function(origScript) {
                    var newScript = document.createElement('script');
                    if (origScript.src) {
                        newScript.src = origScript.src;
                        newScript.async = true;
                    } else {
                        newScript.textContent = origScript.textContent;
                    }
                    document.head.appendChild(newScript);
                });
                // Append noscript/img elements too
                headDiv.querySelectorAll('noscript').forEach(function(el) {
                    document.head.appendChild(el.cloneNode(true));
                });
            }

            // Inject body scripts
            if (data.data.body_scripts) {
                var bodyDiv = document.createElement('div');
                bodyDiv.innerHTML = data.data.body_scripts;
                var bodyScripts = bodyDiv.querySelectorAll('script');
                bodyScripts.forEach(function(origScript) {
                    var newScript = document.createElement('script');
                    if (origScript.src) {
                        newScript.src = origScript.src;
                        newScript.async = true;
                    } else {
                        newScript.textContent = origScript.textContent;
                    }
                    document.body.appendChild(newScript);
                });
            }

            console.log('[EventPage] Organizer tracking scripts loaded for organizer #' + organizerId);
        } catch (e) {
            // Silently fail - tracking should never break the page
            console.warn('[EventPage] Failed to load organizer tracking:', e.message);
        }
    },

    escapeHtml(text) {
        if (!text) return '';
        var div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
};

// Make available globally
window.EventPage = EventPage;
