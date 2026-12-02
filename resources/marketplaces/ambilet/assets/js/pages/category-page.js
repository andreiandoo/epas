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
                const optionsHtml = '<option value="">Toate orașele</option>' +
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
     * Promoted events band (is_category_featured) - rendered by CxShowcase (components/category-showcase.js).
     */
    async loadCategoryFeaturedEvents() {
        if (!this.category || typeof CxShowcase === 'undefined') return;
        await CxShowcase.loadBand({
            params: { type: 'category', require_image: 'true', category: this.category, limit: 6 },
            rotateKey: 'cat_' + this.category
        });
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
