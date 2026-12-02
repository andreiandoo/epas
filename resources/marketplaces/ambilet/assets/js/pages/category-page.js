/**
 * Ambilet.ro - Category Page Controller
 * Handles category/event type listing page with genre filtering
 *
 * Dependencies: AmbiletAPI, AmbiletEventCard, AmbiletPagination, AmbiletEmptyState, AmbiletDataTransformer
 */

const CategoryPage = {
    // Configuration
    category: '',
    currentPage: 1,
    perPage: 24,
    totalEvents: 0,
    filters: {},

    // Month names in Romanian
    monthNames: [
        'Ianuarie', 'Februarie', 'Martie', 'Aprilie', 'Mai', 'Iunie',
        'Iulie', 'August', 'Septembrie', 'Octombrie', 'Noiembrie', 'Decembrie'
    ],

    // DOM element IDs
    elements: {
        grid: 'eventsGrid',
        pagination: 'pagination',
        eventsCount: 'eventsCount',
        citiesCount: 'citiesCount',
        pageTitle: 'pageTitle',
        pageDescription: 'pageDescription',
        breadcrumbTitle: 'breadcrumbTitle',
        categoryBanner: 'categoryBanner',
        genresSection: 'genresSection',
        genresPills: 'genresPills',
        filterCity: 'filterCity',
        filterDate: 'filterDate',
        filterPrice: 'filterPrice',
        sortEvents: 'sortEvents',
        categoryFeaturedSection: 'categoryFeaturedSection',
        categoryFeaturedEvents: 'categoryFeaturedEvents'
    },

    /**
     * Initialize the page
     * @param {string} categorySlug - Category slug from URL
     */
    async init(categorySlug) {
        this.category = categorySlug || '';

        // Set initial category filter
        if (this.category) {
            this.filters.category = this.category;
        }

        // Load data in parallel.
        // General featured events are rendered by FeaturedCarousel (see category.php);
        // loadCategoryFeaturedEvents() below still handles the premium "is_category_featured"
        // grid at the top of the page.
        await Promise.all([
            this.loadCategoryInfo(),
            this.loadGenres(),
            this.loadCities(),
            this.loadCategoryFeaturedEvents(),
            this.loadEvents()
        ]);

        this.bindEvents();
    },

    /**
     * Load category info from API
     */
    async loadCategoryInfo() {
        if (!this.category) return;

        try {
            const response = await AmbiletAPI.get('event-categories');
            if (response.data?.categories) {
                const cat = response.data.categories.find(c => c.slug === this.category);
                if (cat) {
                    const titleEl = document.getElementById(this.elements.pageTitle);
                    const breadcrumbEl = document.getElementById(this.elements.breadcrumbTitle);
                    const descEl = document.getElementById(this.elements.pageDescription);
                    const bannerEl = document.getElementById(this.elements.categoryBanner);

                    if (titleEl) titleEl.textContent = cat.name;
                    if (breadcrumbEl) breadcrumbEl.textContent = cat.name;
                    if (descEl && cat.description) descEl.textContent = cat.description;
                    if (bannerEl && cat.image) bannerEl.src = cat.image;
                }
            }
        } catch (e) {
            console.warn('Failed to load category info:', e);
        }
    },

    /**
     * Load genres for this category
     */
    async loadGenres() {
        const section = document.getElementById(this.elements.genresSection);
        const genresStat = document.getElementById('genresStat');
        const hideGenres = () => {
            if (section) section.style.display = 'none';
            if (genresStat) genresStat.style.display = 'none';
        };
        if (!this.category || !section) {
            hideGenres();
            return;
        }

        try {
            const response = await AmbiletAPI.get('/event-genres?category=' + this.category);
            const genres = response.data?.genres || response.data || [];
            if (genres.length > 0) {
                const container = document.getElementById(this.elements.genresPills);
                if (container) {
                    container.innerHTML = '<button type="button" class="genre-pill active" data-genre="">Toate</button>' +
                        genres.map(genre => '<a href="/gen/' + encodeURIComponent(genre.slug) + '" class="genre-pill">' + this.escapeHtml(genre.name) + '</a>').join('');
                }
                const genresCount = document.getElementById('genresCount');
                if (genresCount) genresCount.textContent = genres.length;
            } else {
                hideGenres();
            }
        } catch (e) {
            hideGenres();
        }
    },

    /**
     * Load cities for filter dropdown
     */
    async loadCities() {
        try {
            const params = this.category ? '?category=' + this.category : '';
            const response = await AmbiletAPI.get('/events/cities' + params);
            const cities = response.data?.cities || (Array.isArray(response.data) ? response.data : []);
            if (cities.length > 0) {
                const optionsHtml = '<option value="">Toate orasele</option>' +
                    cities.map(city => '<option value="' + city.name + '">' + city.name + ' (' + (city.event_count || 0) + ')</option>').join('');
                const select = document.getElementById(this.elements.filterCity);
                if (select) {
                    select.innerHTML = optionsHtml;
                }
                const selectMobile = document.getElementById('filterCityMobile');
                if (selectMobile) {
                    selectMobile.innerHTML = optionsHtml;
                }

                // Update cities count
                const citiesCountEl = document.getElementById(this.elements.citiesCount);
                if (citiesCountEl) {
                    citiesCountEl.textContent = cities.length;
                }
            }
        } catch (e) {
            console.warn('Failed to load cities:', e);
        }
    },

    /**
     * Promoted events band (is_category_featured).
     * 1 = billboard, 2 = pair, 3 = big card + two side cards (big slot rotates per view), 4+ = grid.
     * Below 769px, 2+ events become a horizontal carousel.
     */
    async loadCategoryFeaturedEvents() {
        const section = document.getElementById(this.elements.categoryFeaturedSection);
        const container = document.getElementById(this.elements.categoryFeaturedEvents);
        if (!section || !container || !this.category) return;

        try {
            const params = new URLSearchParams({
                type: 'category',
                require_image: 'true',
                category: this.category,
                limit: 6
            });

            const response = await AmbiletAPI.get('/events/featured?' + params.toString());
            let events = response.data?.events || (Array.isArray(response.data) ? response.data : []);
            events = events.filter(e => e && !e.is_cancelled);
            if (events.length === 0) {
                section.classList.add('hidden');
                return;
            }

            // Paid slots: rotate the order so each promoted event gets the big slot in turn.
            if (events.length > 1) {
                events = this.rotateFeatured(events);
            }

            if (events.length === 1) {
                container.innerHTML = this.renderFeaturedBillboard(events[0]);
            } else {
                const layout = events.length === 2 ? 'cx-n2' : (events.length === 3 ? 'cx-n3' : 'cx-nmany');
                container.innerHTML = '<div class="cx-grid ' + layout + '">' +
                    events.map(e => this.renderFeaturedCard(e)).join('') + '</div>';
            }

            this.setFeaturedBackdrop(events[0]);
            section.classList.remove('hidden');
            this.bindFeaturedCarousel(events);
        } catch (e) {
            console.warn('Failed to load category featured events:', e);
            section.classList.add('hidden');
        }
    },

    rotateFeatured(events) {
        let offset = 0;
        try {
            const key = 'amb_cat_feat_' + this.category;
            const seen = parseInt(localStorage.getItem(key) || '0', 10) || 0;
            offset = seen % events.length;
            localStorage.setItem(key, String(seen + 1));
        } catch (e) {
            offset = Math.floor(Math.random() * events.length);
        }
        return events.slice(offset).concat(events.slice(0, offset));
    },

    featuredImage(event) {
        return event.featured_image || event.hero_image_url || event.image || '/assets/images/default-event.png';
    },

    setFeaturedBackdrop(event) {
        const bg = document.getElementById('categoryFeaturedBg');
        if (!bg || !event) return;
        const src = this.featuredImage(event);
        if (bg.getAttribute('src') !== src) bg.setAttribute('src', src);
    },

    /**
     * Mobile carousel: dots + backdrop follow the card in view.
     */
    bindFeaturedCarousel(events) {
        const dots = document.getElementById('categoryFeaturedDots');
        const track = document.querySelector('#categoryFeaturedEvents .cx-grid');
        if (dots) dots.innerHTML = '';
        if (!dots || !track || events.length < 2) return;

        dots.innerHTML = events.map((_, i) => '<span' + (i === 0 ? ' class="is-active"' : '') + '></span>').join('');
        const dotEls = dots.querySelectorAll('span');
        let current = 0;
        let ticking = false;

        track.addEventListener('scroll', () => {
            if (ticking) return;
            ticking = true;
            requestAnimationFrame(() => {
                ticking = false;
                const first = track.firstElementChild;
                if (!first) return;
                const step = first.getBoundingClientRect().width + 14;
                const atEnd = track.scrollLeft + track.clientWidth >= track.scrollWidth - 4;
                const idx = atEnd ? events.length - 1 : Math.max(0, Math.min(events.length - 1, Math.round(track.scrollLeft / step)));
                if (idx === current) return;
                current = idx;
                dotEls.forEach((d, i) => d.classList.toggle('is-active', i === idx));
                this.setFeaturedBackdrop(events[idx]);
            });
        }, { passive: true });
    },

    /**
     * Date pieces for a featured event (local time).
     */
    featuredDate(event) {
        const dateStr = event.starts_at || event.date;
        const date = dateStr ? new Date(dateStr) : null;
        if (!date || isNaN(date.getTime())) return null;

        const wdShort = ['Dum', 'Lun', 'Mar', 'Mie', 'Joi', 'Vin', 'Sâm'];
        const wdLong = ['Duminică', 'Luni', 'Marți', 'Miercuri', 'Joi', 'Vineri', 'Sâmbătă'];
        const moShort = ['Ian', 'Feb', 'Mar', 'Apr', 'Mai', 'Iun', 'Iul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        const moLong = ['ianuarie', 'februarie', 'martie', 'aprilie', 'mai', 'iunie', 'iulie', 'august', 'septembrie', 'octombrie', 'noiembrie', 'decembrie'];

        const hasTime = !(date.getHours() === 0 && date.getMinutes() === 0);
        const time = hasTime ? String(date.getHours()).padStart(2, '0') + ':' + String(date.getMinutes()).padStart(2, '0') : '';

        const today = new Date();
        today.setHours(0, 0, 0, 0);
        const day = new Date(date);
        day.setHours(0, 0, 0, 0);
        const diff = Math.round((day - today) / 86400000);
        const soon = diff === 0 ? 'Azi' : (diff === 1 ? 'Mâine' : '');

        return {
            wd: wdShort[date.getDay()],
            day: date.getDate(),
            mo: moShort[date.getMonth()],
            longDate: wdLong[date.getDay()] + ', ' + date.getDate() + ' ' + moLong[date.getMonth()],
            shortDate: wdLong[date.getDay()],
            time: time,
            soon: soon
        };
    },

    featuredPrice(event) {
        const p = parseFloat(event.price_from);
        if (!p || isNaN(p)) return '';
        const txt = Number.isInteger(p) ? String(p) : p.toFixed(2).replace('.', ',');
        return txt + ' lei';
    },

    featuredPlace(event) {
        const venue = event.venue_name || (event.venue ? event.venue.name : '') || '';
        const city = event.venue_city || (event.venue ? event.venue.city : '') || '';
        if (venue && city && venue.indexOf(city) === -1) return venue + ', ' + city;
        return venue || city;
    },

    escAttr(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;').replace(/"/g, '&quot;')
            .replace(/</g, '&lt;').replace(/>/g, '&gt;');
    },

    featuredIcons: {
        calendar: '<svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>',
        clock: '<svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
        pin: '<svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>',
        arrow: '<svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M17 8l4 4m0 0l-4 4m4-4H3"/></svg>',
        star: '<svg width="13" height="13" fill="#E67E22" viewBox="0 0 20 20" aria-hidden="true"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>'
    },

    featuredChips(d) {
        if (!d) return '';
        return '<div class="cx-chips">' +
            '<div class="cx-date"><div class="cx-date__wd">' + d.wd + '</div><div class="cx-date__day">' + d.day + '</div><div class="cx-date__mo">' + d.mo + '</div></div>' +
            (d.soon ? '<span class="cx-soon">' + d.soon + '</span>' : '') +
        '</div>';
    },

    featuredCta(event, long) {
        if (event.is_sold_out) {
            return '<span class="cx-cta cx-cta--off">Sold out</span>';
        }
        return '<span class="cx-cta"><span>Cumpără' + (long ? '<span class="cx-cta__more"> bilete</span>' : '') + '</span>' + this.featuredIcons.arrow + '</span>';
    },

    /**
     * One promoted event: big image + full details. No "Recomandat" pill (the band already says it).
     */
    renderFeaturedBillboard(event) {
        const url = '/bilete/' + encodeURIComponent(event.slug || '');
        const title = event.name || event.title || 'Eveniment';
        const d = this.featuredDate(event);
        const place = this.featuredPlace(event);
        const price = this.featuredPrice(event);
        const desc = (event.short_description || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
        const when = d ? d.longDate + (d.time ? ' · ' + d.time : '') : '';

        return '<div class="cx-bill">' +
            '<a href="' + url + '" class="cx-bill__media" tabindex="-1" aria-hidden="true">' +
                '<img src="' + this.escAttr(this.featuredImage(event)) + '" alt="" loading="lazy" decoding="async">' +
                this.featuredChips(d) +
            '</a>' +
            '<div class="cx-bill__body">' +
                '<h3 class="cx-bill__title"><a href="' + url + '">' + this.escapeHtml(title) + '</a></h3>' +
                '<div class="cx-meta">' +
                    (when ? '<span>' + this.featuredIcons.calendar + this.escapeHtml(when) + '</span>' : '') +
                    (place ? '<span>' + this.featuredIcons.pin + this.escapeHtml(place) + '</span>' : '') +
                '</div>' +
                (desc ? '<p class="cx-bill__desc">' + this.escapeHtml(desc) + '</p>' : '') +
                '<div class="cx-bill__buy">' +
                    '<a href="' + url + '" class="' + (event.is_sold_out ? 'cx-cta cx-cta--off' : 'cx-cta') + '">' +
                        (event.is_sold_out ? 'Sold out' : 'Cumpără bilete' + this.featuredIcons.arrow) +
                    '</a>' +
                    (price ? '<div class="cx-price"><div class="cx-price__label">Bilete de la</div><div class="cx-price__value">' + price + '</div></div>' : '') +
                '</div>' +
            '</div>' +
        '</div>';
    },

    /**
     * Card for 2+ promoted events. Layout (overlay / side / carousel) is decided by CSS.
     */
    renderFeaturedCard(event) {
        const url = '/bilete/' + encodeURIComponent(event.slug || '');
        const title = event.name || event.title || 'Eveniment';
        const d = this.featuredDate(event);
        const place = this.featuredPlace(event);
        const price = this.featuredPrice(event);
        const when = d ? d.shortDate + (d.time ? ' · ' + d.time : '') : '';

        return '<a href="' + url + '" class="cx-card">' +
            '<div class="cx-card__media">' +
                '<img src="' + this.escAttr(this.featuredImage(event)) + '" alt="" loading="lazy" decoding="async">' +
                this.featuredChips(d) +
            '</div>' +
            '<div class="cx-card__body">' +
                '<span class="cx-pill">' + this.featuredIcons.star + 'Recomandat</span>' +
                '<h3 class="cx-card__title">' + this.escapeHtml(title) + '</h3>' +
                '<div class="cx-meta">' +
                    (when ? '<span>' + this.featuredIcons.clock + this.escapeHtml(when) + '</span>' : '') +
                    (place ? '<span>' + this.featuredIcons.pin + this.escapeHtml(place) + '</span>' : '') +
                '</div>' +
                '<div class="cx-card__foot">' +
                    (price ? '<div class="cx-price"><div class="cx-price__label">Bilete de la</div><div class="cx-price__value">' + price + '</div></div>' : '<div></div>') +
                    this.featuredCta(event, true) +
                '</div>' +
            '</div>' +
        '</a>';
    },

    /**
     * Escape HTML characters
     */
    escapeHtml(str) {
        if (!str) return '';
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    },

    /**
     * Load events from API
     */
    async loadEvents() {
        const container = document.getElementById(this.elements.grid);
        if (!container) return;

        // Show loading skeletons
        container.innerHTML = AmbiletEventCard.renderSkeletons(8);

        try {
            const sortEl = document.getElementById(this.elements.sortEvents);
            const params = new URLSearchParams({
                page: this.currentPage,
                per_page: this.perPage,
                sort: sortEl?.value || 'date_asc'
            });

            // Add filters
            Object.keys(this.filters).forEach(key => {
                if (this.filters[key]) params.append(key, this.filters[key]);
            });

            const response = await AmbiletAPI.get('/events?' + params.toString());
            if (response.data) {
                const events = response.data;
                const meta = response.meta || {};
                this.totalEvents = meta.total || events.length;

                // Update events count
                const eventsCountEl = document.getElementById(this.elements.eventsCount);
                if (eventsCountEl) {
                    eventsCountEl.textContent = this.totalEvents;
                }

                if (events.length > 0) {
                    const sortValue = sortEl?.value || 'date_asc';

                    if (sortValue.startsWith('date_')) {
                        // Group events by month for date sorts
                        const monthGroups = this.groupEventsByMonth(events);
                        if (sortValue === 'date_desc') {
                            monthGroups.reverse();
                        }

                        let html = '';
                        monthGroups.forEach(group => {
                            html += this.renderMonthGroup(group);
                        });

                        container.innerHTML = html;
                        container.classList.remove('grid');
                        container.classList.add('flex', 'flex-col', 'gap-8');
                    } else {
                        // Flat grid for price/popularity sorts — preserve API order
                        container.innerHTML = events.map(e => AmbiletEventCard.render(e)).join('');
                        container.classList.remove('flex', 'flex-col', 'gap-8');
                        container.classList.add('grid');
                    }
                } else {
                    container.innerHTML = AmbiletEmptyState.noEvents({
                        onButtonClick: () => this.clearFilters()
                    });
                }

                // Render pagination
                const pagination = AmbiletPagination.normalize(meta);
                AmbiletPagination.render({
                    containerId: this.elements.pagination,
                    currentPage: pagination.currentPage,
                    totalPages: pagination.totalPages,
                    mode: 'smart',
                    onPageChange: (page) => this.goToPage(page)
                });
            }
        } catch (e) {
            console.error('Failed to load events:', e);
            container.innerHTML = AmbiletEmptyState.error({
                onButtonClick: () => this.loadEvents()
            });
        }
    },

    /**
     * Group events by month
     */
    groupEventsByMonth(events) {
        const groups = {};

        events.forEach(event => {
            const dateStr = event.date || event.starts_at || event.event_date;
            if (!dateStr) return;

            const date = new Date(dateStr);
            const monthKey = date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0');
            const monthLabel = this.monthNames[date.getMonth()] + ' ' + date.getFullYear();

            if (!groups[monthKey]) {
                groups[monthKey] = {
                    key: monthKey,
                    label: monthLabel,
                    events: []
                };
            }

            groups[monthKey].events.push(event);
        });

        // Sort by month key and return as array
        return Object.values(groups).sort((a, b) => a.key.localeCompare(b.key));
    },

    /**
     * Render a month group with header and events grid
     */
    renderMonthGroup(group) {
        const eventsHtml = group.events.map(e => AmbiletEventCard.render(e)).join('');

        return '<div class="month-group">' +
            '<div class="flex items-center gap-4 mb-6">' +
                '<h2 class="text-2xl font-bold text-gray-900">' + group.label + '</h2>' +
                '<span class="px-3 py-1 text-sm font-medium text-gray-600 bg-gray-100 rounded-full">' +
                    group.events.length + ' ' + (group.events.length === 1 ? 'eveniment' : 'evenimente') +
                '</span>' +
                '<div class="flex-1 h-px bg-gray-200"></div>' +
            '</div>' +
            '<div class="grid grid-cols-2 gap-6 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">' + eventsHtml + '</div>' +
        '</div>';
    },

    /**
     * Navigate to specific page
     */
    goToPage(page) {
        this.currentPage = page;
        this.loadEvents();
        AmbiletPagination.scrollTo(300);
    },

    /**
     * Bind event listeners
     */
    bindEvents() {
        // Genre pills
        document.querySelectorAll('.genre-pill').forEach(pill => {
            pill.addEventListener('click', (e) => {
                if (e.target.tagName === 'A') return; // Let links work normally
                e.preventDefault();
                document.querySelectorAll('.genre-pill').forEach(p => p.classList.remove('active'));
                e.target.classList.add('active');
                this.filters.genre = e.target.dataset.genre || '';
                this.currentPage = 1;
                this.loadEvents();
            });
        });

        // Filter changes
        const cityEl = document.getElementById(this.elements.filterCity);
        const dateEl = document.getElementById(this.elements.filterDate);
        const priceEl = document.getElementById(this.elements.filterPrice);
        const sortEl = document.getElementById(this.elements.sortEvents);

        if (cityEl) cityEl.addEventListener('change', () => this.applyFilters());
        if (dateEl) dateEl.addEventListener('change', () => this.applyFilters());
        if (priceEl) priceEl.addEventListener('change', () => this.applyFilters());
        if (sortEl) sortEl.addEventListener('change', () => this.loadEvents());
    },

    /**
     * Apply filters and reload
     */
    applyFilters() {
        const city = document.getElementById(this.elements.filterCity)?.value;
        const dateFilter = document.getElementById(this.elements.filterDate)?.value;
        const priceRange = document.getElementById(this.elements.filterPrice)?.value;

        if (city) this.filters.city = city;
        else delete this.filters.city;

        if (dateFilter) this.filters.date_filter = dateFilter;
        else delete this.filters.date_filter;

        if (priceRange) {
            const [min, max] = priceRange.split('-');
            if (min) this.filters.min_price = min;
            else delete this.filters.min_price;
            if (max) this.filters.max_price = max;
            else delete this.filters.max_price;
        } else {
            delete this.filters.min_price;
            delete this.filters.max_price;
        }

        this.currentPage = 1;
        this.loadEvents();
    },

    /**
     * Clear all filters
     */
    clearFilters() {
        const cityEl = document.getElementById(this.elements.filterCity);
        const dateEl = document.getElementById(this.elements.filterDate);
        const priceEl = document.getElementById(this.elements.filterPrice);
        const sortEl = document.getElementById(this.elements.sortEvents);

        if (cityEl) cityEl.value = '';
        if (dateEl) dateEl.value = '';
        if (priceEl) priceEl.value = '';
        if (sortEl) sortEl.value = 'date_asc';

        // Reset genre filter
        document.querySelectorAll('.genre-pill').forEach(p => p.classList.remove('active'));
        const allGenrePill = document.querySelector('.genre-pill[data-genre=""]');
        if (allGenrePill) allGenrePill.classList.add('active');

        // Keep category filter
        this.filters = this.category ? { category: this.category } : {};
        this.currentPage = 1;
        this.loadEvents();
    }
};

// Make available globally
window.CategoryPage = CategoryPage;
