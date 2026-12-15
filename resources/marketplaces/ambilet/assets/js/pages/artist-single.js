/**
 * Ambilet.ro - Artist Single Page Controller
 * Handles artist detail page with events, stats, social links, videos, and similar artists
 *
 * Dependencies: AmbiletAPI
 */

const ArtistPage = {
    // Configuration
    artistSlug: '',
    artistData: null,
    isFollowing: false,
    articlesPage: 0,
    articlesLoading: false,

    // Month names for date formatting
    monthNames: ['IAN', 'FEB', 'MAR', 'APR', 'MAI', 'IUN', 'IUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'],

    // DOM element IDs
    elements: {
        artistHero: 'artistHero',
        heroImage: 'heroImage',
        artistName: 'artistName',
        genreTags: 'genreTags',
        statsContainer: 'statsContainer',
        spotifyListenersCountDiv: 'spotifyListenersCount',
        eventsList: 'eventsList',
        viewAllEventsLink: 'viewAllEventsLink',
        aboutCard: 'aboutCard',
        factsCard: 'factsCard',
        bookingAgencyCard: 'bookingAgencyCard',
        bookingAgencyContent: 'bookingAgencyContent',
        youtubeVideosSection: 'youtubeVideosSection',
        youtubeVideosGrid: 'youtubeVideosGrid',
        galleryGrid: 'galleryGrid',
        spotifySection: 'spotifySection',
        similarArtists: 'similarArtists',
        socialFacebook: 'socialFacebook',
        socialInstagram: 'socialInstagram',
        socialYoutube: 'socialYoutube',
        socialTiktok: 'socialTiktok',
        socialSpotify: 'socialSpotify',
        followBtn: 'follow-btn',
        followIcon: 'follow-icon',
        followText: 'follow-text'
    },

    /**
     * Initialize the page
     */
    init() {
        // Get slug from window variable (set by PHP)
        this.artistSlug = window.ARTIST_SLUG || '';
        this.loadArtistData();
        this.loadFollowStatus();

        // Close video modal on Escape key
        var self = this;
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') self.closeVideoModal();
        });
    },

    /**
     * Load artist data from API
     */
    async loadArtistData() {
        if (!this.artistSlug) {
            console.error('No artist slug provided');
            this.showNotFound();
            return;
        }

        try {
            var endpoint = '/artists/' + this.artistSlug;
            if (window.TOUR_SLUG) {
                endpoint += '?tour_slug=' + encodeURIComponent(window.TOUR_SLUG);
            }
            var response = await AmbiletAPI.get(endpoint);
            if (response.success && response.data) {
                // Artist exists but isn't a partner of this marketplace —
                // send the visitor to the artist listing instead of rendering
                // a half-empty profile.
                if (response.data.is_partner === false) {
                    window.location.href = '/artisti';
                    return;
                }
                // Check if this is a Core-only artist (coming soon)
                if (response.data.is_coming_soon) {
                    this.showComingSoon(response.data);
                    return;
                }
                this.artistData = response.data;
                this.artistTypes = response.data.types || [];
                this.render(this.transformApiData(response.data));

                // Apply type-specific layout overrides (theater takes
                // precedence, then comedy; otherwise the default dynamic card).
                if (typeof TheaterLayout !== 'undefined' && TheaterLayout.isTheater(this.artistTypes)) {
                    TheaterLayout.apply(this.transformApiData(response.data), response.data);
                } else if (typeof ComedyLayout !== 'undefined' && ComedyLayout.isComedy(this.artistTypes)) {
                    ComedyLayout.apply(this.transformApiData(response.data), response.data);
                }

                // Media-partner articles load on their own; the section stays hidden without any.
                this.loadArticles(1);
            } else {
                console.error('Artist not found');
                this.showNotFound();
            }
        } catch (e) {
            console.error('Failed to load artist:', e);
            this.showNotFound();
        }
    },

    /**
     * Ascunde blocurile paginii când nu avem artist de arătat (negăsit / în curând).
     */
    _hidePageBlocks() {
        ['profile-section', 'apMain', 'apSimilar', 'apBuyBar'].forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.style.display = 'none';
        });
    },

    /**
     * Show not found error
     */
    showNotFound() {
        var heroSection = document.getElementById(this.elements.artistHero);
        if (heroSection) {
            heroSection.classList.add('ap-hero--plain');
            heroSection.innerHTML =
                '<div class="flex flex-col items-center justify-center h-full bg-gradient-to-br from-gray-100 to-gray-200">' +
                    '<svg class="w-24 h-24 mb-6 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">' +
                        '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>' +
                    '</svg>' +
                    '<h1 class="mb-3 text-3xl font-bold text-gray-700">Artist negăsit</h1>' +
                    '<p class="mb-8 text-gray-500">Ne pare rău, nu am putut găsi artistul căutat.</p>' +
                    '<a href="/artisti" class="inline-flex items-center gap-2 px-6 py-3 font-semibold text-white transition-all rounded-xl bg-primary hover:bg-primary-dark hover:shadow-lg">' +
                        '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">' +
                            '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>' +
                        '</svg>' +
                        'Înapoi la artiști' +
                    '</a>' +
                '</div>';
        }

        this._hidePageBlocks();

        // Update page title
        document.title = 'Artist negăsit - ' + (window.AMBILET_CONFIG?.SITE_NAME || 'Ambilet');
    },

    /**
     * Show coming soon page for Core-only artists
     */
    showComingSoon(data) {
        var heroSection = document.getElementById(this.elements.artistHero);
        if (heroSection) {
            var imageHtml = data.image || data.portrait || data.logo
                ? '<img src="' + this.escapeHtml(data.image || data.portrait || data.logo) + '" alt="' + this.escapeHtml(data.name) + '" class="object-cover w-32 h-32 mb-6 rounded-full shadow-lg">'
                : '<svg class="w-32 h-32 mb-6 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">' +
                      '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>' +
                  '</svg>';

            heroSection.classList.add('ap-hero--plain');
            heroSection.innerHTML =
                '<div class="flex flex-col items-center justify-center h-full bg-gradient-to-br from-primary/5 to-primary/10">' +
                    imageHtml +
                    '<h1 class="mb-3 text-3xl font-bold text-gray-800">' + this.escapeHtml(data.name) + '</h1>' +
                    '<p class="mb-8 text-gray-600">Detalii despre artist vor fi disponibile în curând.</p>' +
                    '<a href="/artisti" class="inline-flex items-center gap-2 px-6 py-3 font-semibold text-white transition-all rounded-xl bg-primary hover:bg-primary-dark hover:shadow-lg">' +
                        '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">' +
                            '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>' +
                        '</svg>' +
                        'Înapoi la artiști' +
                    '</a>' +
                '</div>';
        }

        this._hidePageBlocks();

        // Update page title
        document.title = data.name + ' - ' + (window.AMBILET_CONFIG?.SITE_NAME || 'Ambilet');
    },

    /**
     * Transform API response to page format
     */
    transformApiData(api) {
        var self = this;

        // Tour filter: when window.TOUR_SLUG is set, the backend has already
        // narrowed upcoming_events to that serie_evenimente grouping. We only
        // need to hide the duplicate event_groupings section, sync the stat,
        // and append the tour name to the "Evenimente viitoare" heading.
        if (window.TOUR_SLUG) {
            var matchedTour = (api.event_groupings || []).find(function (g) {
                return g.slug === window.TOUR_SLUG && g.type === 'serie_evenimente';
            });
            if (matchedTour && matchedTour.name) {
                var titleEl = document.getElementById('upcomingEventsTitle');
                if (titleEl) titleEl.textContent = 'Evenimente viitoare - ' + matchedTour.name;
            }
            api.event_groupings = [];
            if (api.stats) api.stats.upcoming_events = (api.upcoming_events || []).length;
        }

        // Calculate total followers (sum of all social platforms)
        var totalFollowers = (api.stats?.spotify_listeners || 0) +
                            (api.stats?.instagram_followers || 0) +
                            (api.stats?.facebook_followers || 0) +
                            (api.stats?.youtube_subscribers || 0) +
                            (api.stats?.tiktok_followers || 0);

        // Transform events
        var events = (api.upcoming_events || []).map(function(event) {
            var date = new Date(event.event_date || event.starts_at);
            return {
                slug: event.slug,
                day: date.getDate().toString().padStart(2, '0'),
                month: self.monthNames[date.getMonth()],
                title: event.title || event.name,
                venue: event.venue_name ? (event.venue_name + (event.venue_city ? ', ' + event.venue_city : '')) : (event.venue ? event.venue.name + (event.venue.city ? ', ' + event.venue.city : '') : '-'),
                time: event.start_time ? event.start_time.substring(0, 5) : '-',
                price: event.min_price || event.price_from,
                currency: event.currency || 'RON',
                soldOut: event.is_sold_out || false,
                image: event.image || event.image_url
            };
        });

        // Bara de statistici: maximum 4 cifre, fiecare cu sursa ei. Cifrele
        // zero nu apar; ordinea: Spotify, YouTube, Instagram, TikTok, Facebook.
        var s = api.stats || {};
        var statCandidates = [
            { label: 'ascultători lunari Spotify', value: s.spotify_listeners || 0, icon: 'spotify' },
            { label: 'abonați YouTube', value: s.youtube_subscribers || 0, icon: 'youtube' },
            { label: 'vizualizări YouTube', value: s.youtube_total_views || 0, icon: 'views' },
            { label: 'urmăritori Instagram', value: s.instagram_followers || 0, icon: 'instagram' },
            { label: 'urmăritori TikTok', value: s.tiktok_followers || 0, icon: 'tiktok' },
            { label: 'urmăritori Facebook', value: s.facebook_followers || 0, icon: 'facebook' },
        ];
        var upcomingCount = s.upcoming_events || events.length;
        var dynamicStats = statCandidates
            .filter(function(c) { return c.value > 0; })
            .slice(0, 4)
            .map(function(c) { return { label: c.label, value: self.formatNumber(c.value), icon: c.icon }; });
        // Fallbacks so the card never renders empty: fill remaining slots (or a
        // lone stat) with the upcoming-events count when available.
        if (dynamicStats.length < 4 && upcomingCount > 0) {
            dynamicStats.push({ label: 'concerte viitoare', value: String(upcomingCount), icon: 'calendar' });
        }
        if (dynamicStats.length === 0) {
            dynamicStats.push({ label: 'Pe AmBilet', value: 'Nou', icon: 'star' });
        }

        var website = api.social?.website || '';
        var facts = [
            { label: 'Origine', value: [api.city, api.country].filter(Boolean).join(', ') || '-' },
            { label: 'Concerte viitoare', value: (api.stats?.upcoming_events || events.length).toString() },
        ];
        if (/^https?:\/\//i.test(website)) {
            facts.push({ label: 'Site oficial', value: website.replace(/^https?:\/\/(www\.)?/i, '').replace(/\/$/, ''), url: website });
        }

        return {
            name: api.name,
            slug: api.slug,
            image: api.image || api.main_image_url || api.portrait_url || 'https://images.unsplash.com/photo-1493225457124-a3eb161ffa5f?w=1920&h=800&fit=crop',
            portrait: api.portrait_url || api.portrait || null,
            verified: api.is_verified,
            genres: (api.genres || []).map(function(g) { return g.name || g; }),
            types: (api.types || []).map(function(t) { return t.name || t; }),
            stats: {
                spotifyListeners: this.formatNumber(api.stats?.spotify_listeners || 0),
                totalFollowers: this.formatNumber(totalFollowers),
                spotifyPopularity: api.stats?.spotify_popularity || 0,
                youtubeViews: this.formatNumber(api.stats?.youtube_total_views || 0),
                upcomingEvents: api.stats?.upcoming_events || events.length,
                spotifyListenersRaw: api.stats?.spotify_listeners || 0,
                dynamic: dynamicStats
            },
            about: api.biography ? [api.biography] : ['Informații despre acest artist vor fi adăugate în curând.'],
            aboutTranslations: api.biography_translations || {},
            facts: facts,
            spotifyId: api.external_ids?.spotify_id || api.spotify_id || null,
            events: events,
            // Store raw events for AmbiletEventCard which handles commission
            rawEvents: api.upcoming_events || [],
            eventGroupings: api.event_groupings || [],
            gallery: api.youtube_videos?.length > 0 ?
                api.youtube_videos.map(function(v) { return { url: v.thumbnail, isVideo: true }; }) :
                [],
            similarArtists: (api.similar_artists || []).map(function(a) {
                return {
                    slug: a.slug,
                    name: a.name,
                    genre: a.genres?.map(function(g) { return g.name || g; }).join(', ') || 'Artist',
                    image: a.image || a.portrait_url || 'https://images.unsplash.com/photo-1493225457124-a3eb161ffa5f?w=300&h=300&fit=crop'
                };
            }),
            social: api.social || {},
            youtubeVideos: api.youtube_videos || [],
            bookingAgency: api.booking_agency || null
        };
    },

    /**
     * Format number with K/M suffix
     */
    formatNumber(num) {
        if (!num || num === 0) return '0';
        if (num >= 1000000) {
            return (num / 1000000).toFixed(1).replace(/\.0$/, '') + 'M';
        }
        if (num >= 1000) {
            return (num / 1000).toFixed(1).replace(/\.0$/, '') + 'K';
        }
        return num.toString();
    },

    /**
     * Extract YouTube video ID from URL
     */
    extractYoutubeId(url) {
        if (!url) return null;
        var patterns = [
            /(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([^&\s?]+)/,
            /youtube\.com\/watch\?.*v=([^&\s]+)/
        ];
        for (var i = 0; i < patterns.length; i++) {
            var match = url.match(patterns[i]);
            if (match && match[1]) {
                return match[1];
            }
        }
        return null;
    },

    /**
     * Escape HTML to prevent XSS
     */
    escapeHtml(text) {
        if (!text) return '';
        var div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    },

    /**
     * „concerte” pentru muzică, „spectacole” pentru teatru și stand-up.
     */
    _noun(plural) {
        var types = this.artistTypes || [];
        var isShow = (typeof TheaterLayout !== 'undefined' && TheaterLayout.isTheater(types)) ||
                     (typeof ComedyLayout !== 'undefined' && ComedyLayout.isComedy(types));
        if (plural) return isShow ? 'spectacole' : 'concerte';
        return isShow ? 'spectacol' : 'concert';
    },

    /**
     * Render all artist content
     */
    render(data) {
        // Update page title
        document.title = data.name + ' - ' + (window.AMBILET_CONFIG?.SITE_NAME || 'Ambilet');

        // Update "Vezi toate" link to filter by artist
        var viewAllLink = document.getElementById(this.elements.viewAllEventsLink);
        if (viewAllLink) {
            viewAllLink.href = '/evenimente?artist=' + encodeURIComponent(data.slug || data.name);
        }

        // Hero image — use portrait on mobile if available
        var heroImage = document.getElementById(this.elements.heroImage);
        if (heroImage) {
            var isMobile = window.innerWidth < 768;
            heroImage.src = (isMobile && data.portrait) ? data.portrait : data.image;
            heroImage.alt = data.name;
            heroImage.onload = function() {
                heroImage.classList.remove('hidden');
                var skeleton = document.querySelector('.skeleton-hero');
                if (skeleton) skeleton.classList.add('hidden');
            };
        }

        // Artist name
        var nameEl = document.getElementById(this.elements.artistName);
        if (nameEl) nameEl.textContent = data.name;

        var aboutTitle = document.getElementById('aboutTitle');
        if (aboutTitle && data.name) aboutTitle.textContent = 'Despre ' + data.name;
        var similarKicker = document.getElementById('similarKicker');
        if (similarKicker && data.name) similarKicker.textContent = 'Dacă îți place ' + data.name;

        // Genurile stau în cardul „Pe scurt”, nu în hero
        this.renderGenreTags(data.genres, data.types);

        // Stats
        this.renderStats(data.stats);

        // Social links
        this.updateSocialLinks(data.social);

        // Spotify embed
        this.updateSpotifyEmbed(data.spotifyId, data.social?.spotify, data.stats?.spotifyListeners);

        // Turnee / serii: carduri + filtre deasupra listei
        this.renderEventGroupings(data.eventGroupings);

        // Events - use rawEvents for AmbiletEventCard which handles commission
        this.renderEvents(data.rawEvents && data.rawEvents.length > 0 ? data.rawEvents : data.events);

        // About
        this.renderAbout(data.about, data.aboutTranslations);

        // Facts
        this.renderFacts(data.facts);

        // Booking Agency
        this.renderBookingAgency(data.bookingAgency);

        // YouTube Videos
        this.renderYoutubeVideos(data.youtubeVideos, data.social?.youtube);

        // Gallery
        this.renderGallery(data.gallery);

        // Similar Artists
        this.renderSimilarArtists(data.similarArtists);
    },

    /**
     * Render genre tags (în „Pe scurt”) + tipul artistului
     */
    renderGenreTags(genres, types) {
        var container = document.getElementById(this.elements.genreTags);
        if (!container) return;

        var self = this;
        var html = (genres || []).map(function(genre) {
            return '<span class="ap-pill">' + self.escapeHtml(genre) + '</span>';
        }).join('');
        html += (types || []).map(function(type) {
            return '<span class="ap-pill ap-pill--type">' + self.escapeHtml(type) + '</span>';
        }).join('');
        container.innerHTML = html;
    },

    statIcons: {
        spotify: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 9.5c4-1.2 8.5-.8 12 1.2M6.8 13c3.3-.9 6.8-.5 9.6 1.1M7.5 16.3c2.5-.6 5-.3 7.2.9"/></svg>',
        youtube: '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M23.5 6.2a3 3 0 0 0-2.1-2.1C19.5 3.5 12 3.5 12 3.5s-7.5 0-9.4.6A3 3 0 0 0 .5 6.2 31 31 0 0 0 0 12a31 31 0 0 0 .5 5.8 3 3 0 0 0 2.1 2.1c1.9.6 9.4.6 9.4.6s7.5 0 9.4-.6a3 3 0 0 0 2.1-2.1A31 31 0 0 0 24 12a31 31 0 0 0-.5-5.8zM9.5 15.6V8.4l6.3 3.6z"/></svg>',
        views: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>',
        instagram: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor"/></svg>',
        tiktok: '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16.6 5.8A4.3 4.3 0 0 1 15.5 3h-3.1v12.4a2.6 2.6 0 1 1-2.6-2.6c.3 0 .5 0 .8.1V9.7a5.7 5.7 0 1 0 4.9 5.7V9a7.3 7.3 0 0 0 4.3 1.4V7.3a4.3 4.3 0 0 1-3.2-1.5z"/></svg>',
        facebook: '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M24 12a12 12 0 1 0-13.9 11.9v-8.4h-3V12h3V9.4c0-3 1.8-4.7 4.5-4.7 1.3 0 2.7.2 2.7.2v3h-1.5c-1.5 0-2 .9-2 1.9V12h3.3l-.5 3.5h-2.8v8.4A12 12 0 0 0 24 12z"/></svg>',
        calendar: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>',
        history: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/></svg>',
        users: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/></svg>',
        star: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>'
    },

    /**
     * Bara de statistici: fiecare cifră cu iconița și sursa ei.
     * Folosită și de TheaterLayout / ComedyLayout.
     * @param {Array} items - [{label, value, icon}]
     */
    renderStatItems(items) {
        var container = document.getElementById(this.elements.statsContainer);
        if (!container) return;

        var self = this;
        var tinted = { spotify: 'spotify', youtube: 'youtube', views: 'youtube', instagram: 'instagram', tiktok: 'tiktok', facebook: 'facebook' };
        container.innerHTML = (items || []).map(function(item) {
            var icon = self.statIcons[item.icon] ? item.icon : 'calendar';
            var tint = tinted[icon] ? ' ap-stat__ico--' + tinted[icon] : '';
            return '<div class="ap-stat">' +
                '<span class="ap-stat__ico' + tint + '">' + self.statIcons[icon] + '</span>' +
                '<div><div class="ap-stat__val">' + self.escapeHtml(String(item.value).replace('.', ',')) + '</div>' +
                '<div class="ap-stat__lbl">' + self.escapeHtml(item.label) + '</div></div>' +
            '</div>';
        }).join('');
    },

    /**
     * Render stats section
     */
    renderStats(stats) {
        var spotifyListenersCount = document.getElementById(this.elements.spotifyListenersCountDiv);
        if (spotifyListenersCount) spotifyListenersCount.innerText = stats.spotifyListenersRaw;

        // Render the dynamically-selected top metrics (always positive — no
        // "0 Spotify" for non-Spotify artists). Falls back to the legacy fixed
        // four only if the dynamic list is somehow missing.
        var items = (stats.dynamic && stats.dynamic.length)
            ? stats.dynamic
            : [
                { label: 'ascultători lunari Spotify', value: stats.spotifyListeners, icon: 'spotify' },
                { label: 'vizualizări YouTube', value: stats.youtubeViews, icon: 'views' },
            ];

        this.renderStatItems(items);
    },

    /**
     * Update social links visibility
     */
    updateSocialLinks(social) {
        var socialMap = {
            facebook: { id: this.elements.socialFacebook, url: social?.facebook },
            instagram: { id: this.elements.socialInstagram, url: social?.instagram },
            youtube: { id: this.elements.socialYoutube, url: social?.youtube },
            tiktok: { id: this.elements.socialTiktok, url: social?.tiktok },
            spotify: { id: this.elements.socialSpotify, url: social?.spotify },
            website: { id: 'socialWebsite', url: /^https?:\/\//i.test(social?.website || '') ? social.website : '' }
        };

        for (var key in socialMap) {
            var link = document.getElementById(socialMap[key].id);
            if (link) {
                if (socialMap[key].url) {
                    link.href = socialMap[key].url;
                    link.classList.remove('hidden');
                } else {
                    link.classList.add('hidden');
                }
            }
        }
    },

    /**
     * Update Spotify embed section
     */
    updateSpotifyEmbed(spotifyId, spotifyUrl, listeners) {
        var spotifySection = document.getElementById(this.elements.spotifySection);
        if (!spotifySection) return;

        // Update Spotify link
        var spotifyLink = spotifySection.querySelector('a[target="_blank"]');
        if (spotifyLink && spotifyUrl) {
            spotifyLink.href = spotifyUrl;
        } else if (spotifyLink && !spotifyUrl) {
            spotifyLink.classList.add('hidden');
        }

        // Update listeners text
        var listenersText = spotifySection.querySelector('p');
        if (listenersText && listeners && listeners !== '0') {
            listenersText.textContent = String(listeners).replace('.', ',') + ' ascultători lunari';
        }

        // Add Spotify embed player if spotifyId is available
        var embedContainer = spotifySection.querySelector('.bg-gray-50.rounded-xl');
        if (embedContainer) {
            if (spotifyId) {
                embedContainer.innerHTML = '<iframe style="border-radius:12px;display:block" src="https://open.spotify.com/embed/artist/' +
                    encodeURIComponent(spotifyId) + '?utm_source=generator&theme=0" width="100%" height="152" frameBorder="0" ' +
                    'allowfullscreen="" allow="autoplay; clipboard-write; encrypted-media; fullscreen; picture-in-picture" loading="lazy" title="Spotify"></iframe>';
            } else if (!spotifyUrl) {
                // Hide entire Spotify section if no spotify data
                spotifySection.style.display = 'none';
            } else {
                embedContainer.classList.add('hidden');
            }
        }
    },

    /**
     * URL imagine prin getStorageUrl (dacă există).
     */
    _img(src) {
        if (!src) return '';
        return typeof getStorageUrl === 'function' ? getStorageUrl(src) : src;
    },

    _weekdays: ['dum', 'lun', 'mar', 'mie', 'joi', 'vin', 'sâm'],

    /**
     * Normalizează un eveniment brut (prețul ține cont de comision, ca în cardurile din restul site-ului).
     */
    _normEvent(raw) {
        if (!raw) return null;
        if (raw._raw) return raw;
        if (typeof AmbiletEventCard !== 'undefined' && AmbiletEventCard.normalizeEvent) {
            return AmbiletEventCard.normalizeEvent(raw);
        }
        if (typeof AmbiletDataTransformer !== 'undefined') {
            return AmbiletDataTransformer.normalizeEvent(raw);
        }
        return null;
    },

    _eventUrl(e) {
        return e.redirectUrl ? e.redirectUrl : '/bilete/' + e.slug;
    },

    _eventWhen(e) {
        if (e.isDateRange && e.dateRangeMain) {
            return e.dateRangeMain + (e.dateRangeYear ? ' ' + e.dateRangeYear : '');
        }
        var d = (e.date instanceof Date && !isNaN(e.date)) ? e.date : null;
        var wd = d ? this._weekdays[d.getDay()] : '';
        return (e.day + ' ' + String(e.month || '').toUpperCase()).trim() + (wd ? ', ' + wd : '');
    },

    _eventPrice(e) {
        if (e.isSoldOut) return { from: '', amount: 'Sold out' };
        if (e.minPrice > 0) return { from: 'de la', amount: e.minPrice + ' lei' };
        return { from: '', amount: 'Gratuit' };
    },

    /**
     * Un rând de eveniment: afiș vertical în stânga, data, titlul, locul, prețul.
     */
    _eventRow(raw) {
        var e = this._normEvent(raw);
        if (!e || !e.slug) return '';

        var esc = this.escapeHtml.bind(this);
        var isRedirect = !!e.redirectUrl;
        var target = isRedirect ? ' target="_blank" rel="noopener noreferrer"' : '';
        var posterSrc = this._img(e.posterImage || e.image || e.heroImage);
        var poster = posterSrc
            ? '<img class="ap-ev__poster" src="' + esc(posterSrc) + '" alt="" loading="lazy">'
            : '<span class="ap-ev__poster"></span>';

        var dateHtml;
        if (e.isDateRange && e.dateRangeMain) {
            dateHtml = '<div class="ap-ev__date"><div class="ap-ev__day ap-ev__day--range">' + esc(e.dateRangeMain) + '</div>' +
                (e.dateRangeYear ? '<div class="ap-ev__wd">' + esc(e.dateRangeYear) + '</div>' : '') + '</div>';
        } else {
            var d = (e.date instanceof Date && !isNaN(e.date)) ? e.date : null;
            dateHtml = '<div class="ap-ev__date"><div class="ap-ev__day">' + esc(String(e.day)) + '</div>' +
                '<div class="ap-ev__mon">' + esc(String(e.month || '')) + '</div>' +
                (d ? '<div class="ap-ev__wd">' + this._weekdays[d.getDay()] + '</div>' : '') + '</div>';
        }

        var time = e.time ? String(e.time).substring(0, 5) : '';
        var meta = [e.venueName, e.venueCity].filter(Boolean);
        if (e.venueName && e.venueCity && String(e.venueName).indexOf(e.venueCity) !== -1) meta = [e.venueName];
        var metaText = meta.join(', ') + (time ? (meta.length ? ', ' : '') + 'ora ' + time : '');

        var flag = '';
        if (e.isCancelled) flag = '<span class="ap-ev__flag">Anulat</span>';
        else if (e.isPostponed) flag = '<span class="ap-ev__flag ap-ev__flag--warn">Amânat</span>';
        else if (e.isSoldOut) flag = '<span class="ap-ev__flag">Sold out</span>';

        var off = e.isSoldOut || e.isCancelled;
        var price = this._eventPrice(e);
        var cta = e.isCancelled ? 'Anulat' : (e.isSoldOut ? 'Indisponibil' : 'Cumpără bilete');
        var ctaM = e.isCancelled ? 'Anulat' : (e.isSoldOut ? 'Sold out' : 'Bilete');

        return '<a href="' + esc(this._eventUrl(e)) + '"' + target + ' class="ap-ev' + (off ? ' is-off' : '') + '">' +
            poster + dateHtml +
            '<div class="ap-ev__body">' +
                '<div class="ap-ev__mdate">' + esc(this._eventWhen(e)) + '</div>' +
                flag +
                '<h3 class="ap-ev__title">' + esc(e.title) + '</h3>' +
                '<div class="ap-ev__meta">' + esc(metaText) + '</div>' +
                '<div class="ap-ev__mbuy"><span>' + (price.from ? price.from + ' ' : '') + '<strong>' + esc(price.amount) + '</strong></span><span class="ap-ev__cta">' + ctaM + '</span></div>' +
            '</div>' +
            '<div class="ap-ev__buy">' +
                '<div class="ap-ev__price">' + (price.from ? '<div class="ap-ev__from">' + price.from + '</div>' : '') + '<div class="ap-ev__amount">' + esc(price.amount) + '</div></div>' +
                '<span class="ap-ev__cta">' + cta + '</span>' +
            '</div>' +
        '</a>';
    },

    /**
     * Render events list (modelul cu afiș vertical), cu filtre pe turnee și „Arată toate”.
     */
    renderEvents(events) {
        var container = document.getElementById(this.elements.eventsList);
        if (!container) return;

        this._events = Array.isArray(events) ? events : [];
        this._evAll = !!this._evAll;
        if (!this._evFilter) this._evFilter = 'all';

        var title = document.getElementById('upcomingEventsTitle');
        if (title && this._events.length > 0 && !title.querySelector('.ap-count')) {
            title.insertAdjacentHTML('beforeend', ' <span class="ap-count">(' + this._events.length + ')</span>');
        }

        if (this._events.length > 0) {
            this._drawEvents();
            this.renderNextConcerts(this._events);
            this.setupBuyBar(this._events);
        } else {
            container.innerHTML =
                '<div class="ap-empty">' +
                    '<svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">' +
                        '<rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>' +
                        '<line x1="16" y1="2" x2="16" y2="6"/>' +
                        '<line x1="8" y1="2" x2="8" y2="6"/>' +
                        '<line x1="3" y1="10" x2="21" y2="10"/>' +
                    '</svg>' +
                    '<h3>Niciun concert programat</h3>' +
                    '<p>Urmărește artistul pentru a fi notificat când apar concerte noi.</p>' +
                '</div>';
            var filters = document.getElementById('eventFilters');
            if (filters) filters.classList.add('hidden');
        }
    },

    /**
     * ID-urile evenimentelor dintr-un turneu / o serie.
     */
    _groupIds(group) {
        var ids = {};
        (group.events || []).forEach(function(ev) { ids[String(ev.id)] = true; });
        return ids;
    },

    _filteredEvents() {
        var list = this._events || [];
        var f = this._evFilter || 'all';
        if (f === 'all' || !this._groups || this._groups.length === 0) return list;

        var self = this;
        if (f === 'other') {
            var inAny = {};
            this._groups.forEach(function(g) { Object.assign(inAny, self._groupIds(g)); });
            return list.filter(function(ev) { return !inAny[String(ev.id)]; });
        }
        var g = this._groups[parseInt(String(f).replace('g', ''), 10)];
        if (!g) return list;
        var ids = this._groupIds(g);
        return list.filter(function(ev) { return ids[String(ev.id)]; });
    },

    _drawEvents() {
        var container = document.getElementById(this.elements.eventsList);
        if (!container) return;

        var self = this;
        var limit = 5;
        var list = this._filteredEvents();
        var shown = this._evAll ? list : list.slice(0, limit);
        container.innerHTML = shown.map(function(ev) { return self._eventRow(ev); }).join('');

        var more = document.getElementById('eventsMoreBtn');
        if (more) {
            if (!this._evAll && list.length > limit) {
                more.textContent = 'Arată toate cele ' + list.length + ' ' + (this._events.length === list.length ? 'evenimente' : 'date');
                more.onclick = function() { self._evAll = true; self._drawEvents(); };
                more.classList.remove('hidden');
            } else {
                more.classList.add('hidden');
            }
        }

        this._drawFilters();
    },

    _drawFilters() {
        var wrap = document.getElementById('eventFilters');
        if (!wrap) return;
        if (!this._groups || this._groups.length === 0 || !this._events || this._events.length === 0) {
            wrap.classList.add('hidden');
            return;
        }

        var self = this;
        var all = this._events;
        var inAny = {};
        var defs = [{ key: 'all', label: 'Toate (' + all.length + ')' }];
        this._groups.forEach(function(g, i) {
            var ids = self._groupIds(g);
            Object.assign(inAny, ids);
            var n = all.filter(function(ev) { return ids[String(ev.id)]; }).length;
            if (n > 0) defs.push({ key: 'g' + i, label: (g.name || 'Turneu') + ' (' + n + ')' });
        });
        var other = all.filter(function(ev) { return !inAny[String(ev.id)]; }).length;
        if (other > 0) defs.push({ key: 'other', label: 'Alte ' + this._noun(true) + ' (' + other + ')' });

        if (defs.length < 2) {
            wrap.classList.add('hidden');
            return;
        }

        wrap.innerHTML = defs.map(function(d) {
            return '<button type="button" role="tab" class="ap-chip" data-filter="' + d.key + '" aria-selected="' + (self._evFilter === d.key ? 'true' : 'false') + '">' + self.escapeHtml(d.label) + '</button>';
        }).join('');
        wrap.querySelectorAll('[data-filter]').forEach(function(btn) {
            btn.addEventListener('click', function() { self.setEventFilter(btn.getAttribute('data-filter'), false); });
        });
        wrap.classList.remove('hidden');
    },

    setEventFilter(key, showAll) {
        this._evFilter = key || 'all';
        this._evAll = !!showAll;
        this._drawEvents();
    },

    /**
     * Turnee / serii: card închis cu afiș, datele turneului și filtrul pe ele.
     * Un link cu #slug-ul turneului (ex. /qfeel#bucuresti) selectează direct turneul.
     */
    renderEventGroupings(groupings) {
        var container = document.getElementById('eventGroupings');
        var self = this;
        this._groups = (groupings || []).filter(function(g) { return g && Array.isArray(g.events) && g.events.length > 0; });
        if (!container || this._groups.length === 0) return;

        var MONTHS = ['ian', 'feb', 'mar', 'apr', 'mai', 'iun', 'iul', 'aug', 'sep', 'oct', 'nov', 'dec'];
        var esc = this.escapeHtml.bind(this);
        var upcoming = (this.artistData && this.artistData.upcoming_events) || [];

        container.innerHTML = this._groups.map(function(g, i) {
            var evs = g.events.slice().sort(function(a, b) { return new Date(a.starts_at) - new Date(b.starts_at); });
            var first = evs[0].starts_at ? new Date(evs[0].starts_at) : null;
            var last = evs[evs.length - 1].starts_at ? new Date(evs[evs.length - 1].starts_at) : null;
            var fmt = function(d) { return d && !isNaN(d) ? d.getDate() + ' ' + MONTHS[d.getMonth()] + ' ' + d.getFullYear() : ''; };
            var range = first && last && fmt(first) !== fmt(last) ? fmt(first) + ' – ' + fmt(last) : fmt(first);

            // prețul minim din evenimentele turneului care sunt și în lista de viitoare
            var ids = self._groupIds(g);
            var prices = upcoming.filter(function(ev) { return ids[String(ev.id)]; })
                .map(function(ev) { var n = self._normEvent(ev); return n && !n.isSoldOut ? n.minPrice : 0; })
                .filter(function(p) { return p > 0; });
            var minPrice = prices.length ? Math.min.apply(null, prices) : 0;

            var cityCount = {};
            evs.forEach(function(ev) { if (ev.venue_city) cityCount[ev.venue_city] = true; });
            var nCities = Object.keys(cityCount).length;
            var sub = (nCities > 1 ? nCities + ' orașe' : evs.length + (evs.length === 1 ? ' dată' : ' date')) +
                (range ? ', ' + range : '') + '.' + (minPrice > 0 ? ' Bilete de la ' + minPrice + ' lei.' : '');

            var posterSrc = self._img(evs[0].image);
            var dates = evs.map(function(ev) {
                var d = ev.starts_at ? new Date(ev.starts_at) : null;
                var when = d && !isNaN(d) ? d.getDate() + ' ' + MONTHS[d.getMonth()] : '';
                return '<span class="ap-tour__date"><b>' + esc(when) + '</b> ' + esc(ev.venue_city || ev.venue_name || '') + '</span>';
            }).join('');

            var url = g.type === 'turneu'
                ? '/turnee/' + encodeURIComponent(g.slug || '')
                : '/artist/' + encodeURIComponent(self.artistSlug) + '?tour_slug=' + encodeURIComponent(g.slug || '');
            var label = g.type === 'turneu' ? 'Turneu' : 'Serie de evenimente';

            return '<div class="ap-tour" id="' + esc(g.slug || ('group-' + g.id)) + '">' +
                (posterSrc ? '<img class="ap-tour__poster" src="' + esc(posterSrc) + '" alt="' + esc('Afiș ' + (g.name || '')) + '" loading="lazy">' : '<span class="ap-tour__poster"></span>') +
                '<div class="ap-tour__body">' +
                    '<div class="ap-tour__head">' +
                        '<span class="ap-tour__tag">' + label + '</span>' +
                        '<h3 class="ap-tour__name">' + esc(g.name || label) + '</h3>' +
                        '<div class="ap-tour__sub">' + esc(sub) + '</div>' +
                    '</div>' +
                    '<div class="ap-tour__dates">' + dates + '</div>' +
                    '<div class="ap-tour__btns">' +
                        (g.slug ? '<a class="ap-tour__btn" href="' + esc(url) + '">Vezi ' + (g.type === 'turneu' ? 'turneul' : 'seria') + '</a>' : '') +
                        '<button type="button" class="ap-tour__btn ap-tour__btn--ghost" data-tour="g' + i + '">Doar datele ' + (g.type === 'turneu' ? 'turneului' : 'seriei') + '</button>' +
                    '</div>' +
                '</div>' +
            '</div>';
        }).join('');

        container.querySelectorAll('[data-tour]').forEach(function(btn) {
            btn.addEventListener('click', function() {
                self.setEventFilter(btn.getAttribute('data-tour'), true);
                var list = document.getElementById('eventFilters');
                if (list && list.scrollIntoView) list.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        });

        // Hash anchor (e.g. /qfeel#ploiesti): selectează turneul și duce pagina la el
        var hash = decodeURIComponent(window.location.hash.replace('#', ''));
        if (hash) {
            var idx = -1;
            this._groups.forEach(function(g, i) { if ((g.slug || ('group-' + g.id)) === hash) idx = i; });
            if (idx > -1) {
                this._evFilter = 'g' + idx;
                this._evAll = true;
                var target = document.getElementById(hash);
                if (target) {
                    setTimeout(function() {
                        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        target.classList.add('is-hit');
                        setTimeout(function() { target.classList.remove('is-hit'); }, 3000);
                    }, 300);
                }
            }
        }
    },

    /**
     * Cardul „Următoarele concerte” din coloana dreaptă (sticky, doar desktop).
     */
    renderNextConcerts(events) {
        var card = document.getElementById('nextConcertsCard');
        if (!card) return;

        var self = this;
        var esc = this.escapeHtml.bind(this);
        var list = (events || []).map(function(ev) { return self._normEvent(ev); }).filter(function(e) { return e && e.slug; });
        if (list.length === 0) return;

        var top = list.slice(0, 3);
        var rows = top.map(function(e) {
            var src = self._img(e.posterImage || e.image || e.heroImage);
            var price = self._eventPrice(e);
            return '<a class="ap-next__row" href="' + esc(self._eventUrl(e)) + '"' + (e.redirectUrl ? ' target="_blank" rel="noopener noreferrer"' : '') + '>' +
                (src ? '<img class="ap-next__img" src="' + esc(src) + '" alt="" loading="lazy">' : '<span class="ap-next__img"></span>') +
                '<div class="ap-next__info">' +
                    '<div class="ap-next__when">' + esc(self._eventWhen(e)) + '</div>' +
                    '<div class="ap-next__city">' + esc(e.venueCity || e.title) + '</div>' +
                    '<div class="ap-next__venue">' + esc(e.venueName || '') + '</div>' +
                '</div>' +
                '<div class="ap-next__price">' + (price.from ? '<small>' + price.from + '</small>' : '') + esc(price.amount) + '</div>' +
            '</a>';
        }).join('');

        var noun = this._noun(true);
        card.innerHTML =
            '<div class="ap-next__head"><h2>Următoarele ' + noun + '</h2>' +
                (list.length > top.length ? '<span class="ap-next__n">' + top.length + ' din ' + list.length + '</span>' : '') +
            '</div>' + rows +
            '<a class="ap-next__all" href="#concerte">' + (list.length > top.length ? 'Toate cele ' + list.length + ' ' + noun : 'Vezi lista completă') + '</a>';
        card.classList.remove('hidden');
    },

    /**
     * Bara fixă de jos pe telefon: apare după ce bara cu statistici iese din ecran
     * și se ascunde cât timp lista de evenimente e vizibilă.
     */
    setupBuyBar(events) {
        var bar = document.getElementById('apBuyBar');
        if (!bar || this._buyBarReady) return;

        var self = this;
        var esc = this.escapeHtml.bind(this);
        var e = (events || []).map(function(ev) { return self._normEvent(ev); })
            .filter(function(x) { return x && x.slug && !x.isSoldOut && !x.isCancelled; })[0];
        if (!e) return;
        this._buyBarReady = true;

        var src = this._img(e.posterImage || e.image || e.heroImage);
        var price = this._eventPrice(e);
        var where = e.venueCity || e.venueName || '';
        bar.href = this._eventUrl(e);
        if (e.redirectUrl) { bar.target = '_blank'; bar.rel = 'noopener noreferrer'; }
        bar.innerHTML =
            (src ? '<img class="ap-buybar__img" src="' + esc(src) + '" alt="" loading="lazy">' : '') +
            '<div class="ap-buybar__info">' +
                '<div class="ap-buybar__kick">Următorul ' + this._noun(false) + '</div>' +
                '<div class="ap-buybar__when">' + esc(this._eventWhen(e).replace(/, \S+$/, '')) + (where ? ', ' + esc(where) : '') + '</div>' +
                '<div class="ap-buybar__price">' + (price.from ? price.from + ' ' : '') + esc(price.amount) + '</div>' +
            '</div>' +
            '<span class="ap-buybar__cta">Bilete</span>';

        var mq = window.matchMedia ? window.matchMedia('(max-width: 768px)') : null;
        if (!mq || !('IntersectionObserver' in window)) return;

        var pastBar = false;
        var eventsVisible = false;
        var update = function() {
            var on = mq.matches && pastBar && !eventsVisible;
            bar.classList.toggle('is-on', on);
            bar.setAttribute('aria-hidden', on ? 'false' : 'true');
            bar.setAttribute('tabindex', on ? '0' : '-1');
            document.body.classList.toggle('ap-has-buybar', mq.matches);
        };

        var profile = document.getElementById('profile-section');
        var section = document.getElementById('concerte');
        if (profile) {
            new IntersectionObserver(function(entries) {
                entries.forEach(function(en) { pastBar = !en.isIntersecting && en.boundingClientRect.top < 0; });
                update();
            }).observe(profile);
        }
        if (section) {
            new IntersectionObserver(function(entries) {
                entries.forEach(function(en) { eventsVisible = en.isIntersecting; });
                update();
            }, { rootMargin: '0px 0px -30% 0px' }).observe(section);
        }
        if (mq.addEventListener) mq.addEventListener('change', update);
        update();
    },

    /**
     * Render about section with RO/EN tabs if both translations exist.
     * If neither locale has content, hide the entire #aboutSection so we
     * don't show an empty "Despre" header above a blank card.
     * Note: Biography content comes from trusted admin panel and may contain HTML formatting
     */
    renderAbout(about, translations) {
        var container = document.getElementById(this.elements.aboutCard);
        if (!container) return;

        var bioRo = translations?.ro || '';
        var bioEn = translations?.en || '';
        // Strip HTML tags and whitespace to check for actual content
        var stripHtml = function(html) { var tmp = document.createElement('div'); tmp.innerHTML = html; return (tmp.textContent || tmp.innerText || '').trim(); };
        var hasRo = !!stripHtml(bioRo);
        var hasEn = !!stripHtml(bioEn);
        var hasAnyText = hasRo || hasEn || (Array.isArray(about) && about.some(stripHtml));
        var hasBoth = hasRo && hasEn;

        // No content in any locale — hide the entire section (header + card).
        if (!hasAnyText) {
            var section = document.getElementById('aboutSection');
            if (section) section.classList.add('hidden');
            return;
        }

        var tabsSlot = document.getElementById('aboutTabsSlot');
        var moreBtn = '<button type="button" id="aboutMoreBtn" class="ap-about-more hidden" onclick="ArtistPage.toggleAboutMore()">Citește tot</button>';

        if (hasBoth) {
            // Comutator Română / English în dreapta titlului
            if (tabsSlot) {
                tabsSlot.innerHTML =
                    '<div class="ap-about-tabs" id="aboutTabs" role="tablist" aria-label="Limba descrierii">' +
                        '<button type="button" role="tab" aria-selected="true" onclick="ArtistPage.switchAboutTab(\'ro\')" class="about-tab ap-about-tab is-on" data-tab="ro">Română</button>' +
                        '<button type="button" role="tab" aria-selected="false" onclick="ArtistPage.switchAboutTab(\'en\')" class="about-tab ap-about-tab" data-tab="en">English</button>' +
                    '</div>';
            }
            container.innerHTML =
                '<div id="aboutContent-ro" class="ap-about-text" lang="ro">' + bioRo + '</div>' +
                '<div id="aboutContent-en" class="ap-about-text hidden" lang="en">' + bioEn + '</div>' +
                moreBtn;
        } else {
            // Single language
            var text = hasRo ? bioRo : (hasEn ? bioEn : about.join(''));
            container.innerHTML = '<div id="aboutContent-ro" class="ap-about-text">' + text + '</div>' + moreBtn;
        }

        this._aboutExpanded = false;
        this._applyAboutClamp();
    },

    /**
     * Textele lungi se arată scurtate, cu „Citește tot”.
     */
    _applyAboutClamp() {
        var btn = document.getElementById('aboutMoreBtn');
        var visible = Array.prototype.filter.call(document.querySelectorAll('#aboutCard .ap-about-text'), function(el) {
            return !el.classList.contains('hidden');
        })[0];
        if (!visible || !btn) return;

        if (this._aboutExpanded) {
            visible.classList.remove('is-clamped');
            btn.textContent = 'Arată mai puțin';
            btn.classList.remove('hidden');
            return;
        }
        visible.classList.add('is-clamped');
        var overflow = visible.scrollHeight > visible.clientHeight + 8;
        if (!overflow) visible.classList.remove('is-clamped');
        btn.textContent = visible.getAttribute('lang') === 'en' ? 'Read more' : 'Citește tot';
        btn.classList.toggle('hidden', !overflow);
    },

    toggleAboutMore() {
        this._aboutExpanded = !this._aboutExpanded;
        if (!this._aboutExpanded) {
            var section = document.getElementById('aboutSection');
            if (section && section.getBoundingClientRect().top < 0) section.scrollIntoView({ block: 'start' });
        }
        this._applyAboutClamp();
    },

    /**
     * Switch between RO/EN about tabs
     */
    switchAboutTab(lang) {
        // Update tab buttons
        document.querySelectorAll('#aboutTabs .about-tab').forEach(function(btn) {
            var on = btn.dataset.tab === lang;
            btn.classList.toggle('is-on', on);
            btn.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        // Show/hide content
        var roContent = document.getElementById('aboutContent-ro');
        var enContent = document.getElementById('aboutContent-en');
        if (roContent) roContent.classList.toggle('hidden', lang !== 'ro');
        if (enContent) enContent.classList.toggle('hidden', lang !== 'en');
        this._applyAboutClamp();
    },

    /**
     * Render quick facts (cardul „Pe scurt”; genurile rămân deasupra)
     */
    renderFacts(facts) {
        var list = document.getElementById('factsList');
        var container = list || document.getElementById(this.elements.factsCard);
        if (!container) return;

        var self = this;
        container.innerHTML = (facts || []).map(function(fact) {
            var value = fact.url && /^https?:\/\//i.test(fact.url)
                ? '<a href="' + self.escapeHtml(fact.url) + '" target="_blank" rel="noopener" class="ap-link">' + self.escapeHtml(fact.value) + '</a>'
                : self.escapeHtml(fact.value);
            return '<div class="ap-fact"><dt>' + self.escapeHtml(fact.label) + '</dt><dd>' + value + '</dd></div>';
        }).join('');
    },

    /**
     * Render booking agency section
     */
    renderBookingAgency(agency) {
        var card = document.getElementById(this.elements.bookingAgencyCard);
        var content = document.getElementById(this.elements.bookingAgencyContent);

        if (!card || !content || !agency) return;

        if (!agency.name && !agency.email && !agency.phone && !agency.website) return;

        card.classList.remove('hidden');

        var esc = this.escapeHtml.bind(this);
        var row = function(href, icon, text, external) {
            return '<a href="' + esc(href) + '" class="ap-agency__row"' + (external ? ' target="_blank" rel="noopener noreferrer"' : '') + '>' +
                '<span class="ap-agency__ico">' + icon + '</span><span>' + esc(text) + '</span></a>';
        };
        var html = '';

        if (agency.name) {
            html += '<h2 class="ap-agency__name">' + esc(agency.name) + '</h2>';
        }
        if (agency.email) {
            html += row('mailto:' + agency.email, '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="M22 6l-10 7L2 6"/></svg>', agency.email, false);
        }
        if (agency.phone) {
            html += row('tel:' + String(agency.phone).replace(/\s+/g, ''), '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/></svg>', agency.phone, false);
        }
        if (agency.website) {
            var websiteDisplay = agency.website.replace(/^https?:\/\//, '').replace(/\/$/, '');
            var websiteHref = /^https?:\/\//i.test(agency.website) ? agency.website : 'https://' + agency.website;
            html += row(websiteHref, '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20"/></svg>', websiteDisplay, true);
        }

        content.innerHTML = html;
    },

    /**
     * Render YouTube videos section
     * 1-2 videos: thumbnail cards in columns
     * 3-5 videos: player + playlist sidebar
     */
    renderYoutubeVideos(videos, channelUrl) {
        var section = document.getElementById(this.elements.youtubeVideosSection);
        var grid = document.getElementById(this.elements.youtubeVideosGrid);

        if (!section || !grid || !videos || videos.length === 0) return;

        var self = this;
        var validVideos = videos.map(function(video) {
            var videoId = self.extractYoutubeId(video.url);
            if (!videoId) return null;
            return { id: videoId, title: video.title || '', url: video.url };
        }).filter(Boolean);

        if (validVideos.length === 0) return;
        section.classList.remove('hidden');

        var countEl = document.getElementById('youtubeVideosCount');
        if (countEl && validVideos.length > 1) countEl.textContent = '(' + validVideos.length + ')';
        var channel = document.getElementById('youtubeChannelLink');
        if (channel && /^https?:\/\//i.test(channelUrl || '')) {
            channel.href = channelUrl;
            channel.classList.remove('hidden');
        }

        // Store for playlist switching
        this._videoList = validVideos;
        this._activeVideoIndex = 0;

        var count = validVideos.length;

        if (count === 1) {
            grid.className = 'ap-vone';
            grid.innerHTML = self._videoCard(validVideos[0], 'large');
        } else if (count === 2) {
            grid.className = 'ap-vtwo';
            grid.innerHTML = validVideos.map(function(v) {
                return self._videoCard(v, 'medium');
            }).join('');
        } else {
            // 3-5 videos: player + playlist layout
            self._renderPlayerPlaylist(grid, validVideos);
        }

        // Fetch real titles from YouTube oEmbed for videos without titles
        self._fetchVideoTitles(validVideos);
    },

    /**
     * Render player + playlist layout for 3-5 videos
     */
    _renderPlayerPlaylist(grid, videos) {
        var self = this;

        grid.className = 'ap-vplayer';

        var firstTitle = self.escapeHtml(videos[0].title) || 'Se încarcă...';
        var playerHtml = '<div class="ap-vplayer__main">' +
            '<div class="ap-vplayer__frame">' +
                '<iframe id="videoPlayer" ' +
                    'src="https://www.youtube.com/embed/' + videos[0].id + '?rel=0" ' +
                    'title="' + firstTitle + '" frameborder="0" ' +
                    'allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" ' +
                    'allowfullscreen></iframe>' +
            '</div>' +
            '<h3 id="videoPlayerTitle" class="ap-vplayer__title">' + firstTitle + '</h3>' +
        '</div>';

        var playlistHtml = '<div class="ap-vplayer__list" id="videoPlaylist">';
        videos.forEach(function(v, i) {
            var thumbUrl = 'https://img.youtube.com/vi/' + v.id + '/mqdefault.jpg';
            var displayTitle = self.escapeHtml(v.title) || 'Video ' + (i + 1);

            playlistHtml += '<button type="button" class="playlist-item ap-vitem' + (i === 0 ? ' is-on' : '') + '" ' +
                'data-index="' + i + '" onclick="ArtistPage.playVideo(' + i + ')">' +
                '<img src="' + thumbUrl + '" alt="" loading="lazy">' +
                '<span class="video-title-' + i + '">' + displayTitle + '</span>' +
            '</button>';
        });
        playlistHtml += '</div>';

        grid.innerHTML = playerHtml + playlistHtml;
    },

    /**
     * Fetch real video titles from YouTube oEmbed API
     */
    _fetchVideoTitles(videos) {
        var self = this;
        videos.forEach(function(v, i) {
            if (v.title) return; // Already has a title

            var oembedUrl = 'https://noembed.com/embed?url=https://www.youtube.com/watch?v=' + v.id;
            fetch(oembedUrl)
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (!data.title) return;

                    // Update stored title
                    v.title = data.title;
                    if (self._videoList && self._videoList[i]) {
                        self._videoList[i].title = data.title;
                    }

                    // Update playlist item title
                    var titleEl = document.querySelector('.video-title-' + i);
                    if (titleEl) titleEl.textContent = data.title;

                    // Update player title if this is the active video
                    if (self._activeVideoIndex === i) {
                        var playerTitle = document.getElementById('videoPlayerTitle');
                        if (playerTitle) playerTitle.textContent = data.title;
                    }

                    // Update thumbnail card title if in 1-2 video layout
                    var cardTitle = document.querySelector('[data-video-title-' + i + ']');
                    if (cardTitle) cardTitle.textContent = data.title;
                })
                .catch(function() {}); // Silently fail
        });
    },

    /**
     * Switch active video in the player (for playlist layout)
     */
    playVideo(index) {
        if (!this._videoList || !this._videoList[index]) return;

        var video = this._videoList[index];
        var iframe = document.getElementById('videoPlayer');
        var titleEl = document.getElementById('videoPlayerTitle');

        if (iframe) {
            iframe.src = 'https://www.youtube.com/embed/' + video.id + '?autoplay=1&rel=0';
        }
        if (titleEl) {
            titleEl.textContent = video.title || 'Video ' + (index + 1);
        }

        // Update active state in playlist
        this._activeVideoIndex = index;
        document.querySelectorAll('#videoPlaylist .playlist-item').forEach(function(item, i) {
            item.classList.toggle('is-on', i === index);
        });
    },

    /**
     * Build a single video thumbnail card (used for 1-2 videos)
     */
    _videoCard(video, size) {
        var thumbUrl = 'https://img.youtube.com/vi/' + video.id + '/maxresdefault.jpg';
        var thumbFallback = 'https://img.youtube.com/vi/' + video.id + '/hqdefault.jpg';
        var title = this.escapeHtml(video.title);
        var isLarge = size === 'large';

        return '<div class="relative overflow-hidden cursor-pointer group rounded-2xl bg-gray-900" onclick="ArtistPage.openVideoModal(\'' + video.id + '\', \'' + title.replace(/'/g, "\\'") + '\')">' +
            '<div class="aspect-video">' +
                '<img src="' + thumbUrl + '" alt="' + title + '" ' +
                    'class="object-cover w-full h-full transition-transform duration-500 group-hover:scale-105" loading="lazy" ' +
                    'onerror="this.src=\'' + thumbFallback + '\'">' +
            '</div>' +
            '<div class="absolute inset-0 transition-colors bg-gradient-to-t from-black/80 via-black/20 to-transparent group-hover:from-black/90"></div>' +
            '<div class="absolute inset-0 flex items-center justify-center">' +
                '<div class="flex items-center justify-center transition-all duration-300 rounded-full shadow-lg ' +
                    (isLarge ? 'w-20 h-20' : 'w-16 h-16') + ' bg-white/95 group-hover:scale-110 group-hover:bg-white group-hover:shadow-xl">' +
                    '<svg class="' + (isLarge ? 'w-8 h-8' : 'w-6 h-6') + ' ml-1 text-[#FF0000]" viewBox="0 0 24 24" fill="currentColor"><polygon points="5 3 19 12 5 21 5 3"/></svg>' +
                '</div>' +
            '</div>' +
            (title ? '<div class="absolute bottom-0 left-0 right-0 p-4 ' + (isLarge ? 'pb-5' : 'pb-4') + '">' +
                '<h3 class="font-semibold text-white ' + (isLarge ? 'text-lg' : 'text-[15px]') + ' line-clamp-2 drop-shadow-lg">' + title + '</h3>' +
            '</div>' : '') +
        '</div>';
    },

    /**
     * Open video in modal lightbox (used for 1-2 video layouts)
     */
    openVideoModal(videoId, title) {
        var modal = document.getElementById('videoModal');
        var iframe = document.getElementById('videoModalIframe');
        var titleEl = document.getElementById('videoModalTitle');

        if (!modal || !iframe) return;

        iframe.src = 'https://www.youtube.com/embed/' + videoId + '?autoplay=1&rel=0';
        if (titleEl) titleEl.textContent = title || '';

        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.style.overflow = 'hidden';
    },

    /**
     * Close video modal
     */
    closeVideoModal(event) {
        if (event && event.target !== event.currentTarget) return;

        var modal = document.getElementById('videoModal');
        var iframe = document.getElementById('videoModalIframe');

        if (modal) {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
        if (iframe) iframe.src = '';
        document.body.style.overflow = '';
    },

    /**
     * Render gallery section
     */
    renderGallery(gallery) {
        var container = document.getElementById(this.elements.galleryGrid);
        if (!container) return;

        var self = this;
        container.innerHTML = gallery.map(function(item, index) {
            var spanClass = index === 0 ? 'col-span-2 row-span-2' : '';
            var videoIcon = item.isVideo ?
                '<div class="w-[60px] h-[60px] bg-primary/90 rounded-full flex items-center justify-center opacity-0 scale-75 group-hover:opacity-100 group-hover:scale-100 transition-all">' +
                    '<svg class="w-6 h-6 ml-1 text-white" viewBox="0 0 24 24" fill="currentColor"><polygon points="5 3 19 12 5 21 5 3"/></svg>' +
                '</div>' : '';

            return '<div class="relative overflow-hidden cursor-pointer rounded-xl group ' + spanClass + ' aspect-square">' +
                '<img src="' + self.escapeHtml(item.url) + '" alt="Gallery" class="object-cover w-full h-full transition-transform duration-500 group-hover:scale-105" loading="lazy">' +
                '<div class="absolute inset-0 flex items-center justify-center transition-colors bg-black/0 group-hover:bg-black/30">' + videoIcon + '</div>' +
            '</div>';
        }).join('');
    },

    /**
     * Load a page of media-partner articles into the "În presă" section.
     */
    async loadArticles(page) {
        if (!this.artistSlug || this.articlesLoading) return;
        this.articlesLoading = true;

        try {
            var response = await AmbiletAPI.get('/artists/' + this.artistSlug + '/articles?page=' + page + '&per_page=6');
            var articles = (response && response.success && Array.isArray(response.data)) ? response.data : [];
            var section = document.getElementById('articlesSection');
            var grid = document.getElementById('articlesGrid');
            var moreBtn = document.getElementById('articlesMoreBtn');
            if (!section || !grid) return;
            if (articles.length === 0) {
                if (moreBtn) moreBtn.classList.add('hidden');
                return;
            }

            var self = this;
            grid.insertAdjacentHTML('beforeend', articles.map(function(article) {
                return self.renderArticleCard(article);
            }).join(''));
            section.classList.remove('hidden');
            this.articlesPage = page;

            var meta = response.meta || {};
            if (moreBtn) moreBtn.classList.toggle('hidden', !(meta.current_page < meta.last_page));
            var total = document.getElementById('articlesTotal');
            if (total && meta.total > 6) total.textContent = meta.total + ' de articole';
        } catch (e) {
            console.log('[ArtistPage] Articles not loaded');
        } finally {
            this.articlesLoading = false;
        }
    },

    /**
     * One article card; the whole card links to the article on the partner's site.
     */
    renderArticleCard(article) {
        var attr = function(value) {
            return String(value || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        };
        var url = /^https?:\/\//i.test(article.url || '') ? article.url : '#';
        var source = article.source || 'Presă';
        var date = '';
        if (article.published_at) {
            var published = new Date(article.published_at);
            if (!isNaN(published)) {
                date = published.toLocaleDateString('ro-RO', { day: 'numeric', month: 'long', year: 'numeric' });
            }
        }

        var image = /^https?:\/\//i.test(article.image_url || '')
            ? '<div class="ap-article__img">' +
                '<img src="' + attr(article.image_url) + '" alt="' + attr(article.title) + '" loading="lazy" onerror="this.parentElement.style.display=\'none\'">' +
              '</div>'
            : '';

        return '<a href="' + attr(url) + '" target="_blank" rel="noopener" class="ap-article">' +
            image +
            '<div class="ap-article__body">' +
                '<div class="ap-article__meta"><span class="ap-article__src">' + this.escapeHtml(source) + '</span>' +
                    (date ? '<span class="ap-article__date">' + this.escapeHtml(date) + '</span>' : '') + '</div>' +
                '<h3 class="ap-article__title">' + this.escapeHtml(article.title) + '</h3>' +
                '<span class="ap-article__go">Citește pe ' + this.escapeHtml(source) + '</span>' +
            '</div>' +
        '</a>';
    },

    /**
     * Render similar artists section
     */
    renderSimilarArtists(artists) {
        var container = document.getElementById(this.elements.similarArtists);
        if (!container) return;

        if (!artists || artists.length === 0) {
            var band = document.getElementById('apSimilar');
            if (band) band.style.display = 'none';
            else container.parentElement.style.display = 'none';
            return;
        }

        var self = this;
        container.innerHTML = artists.map(function(artist) {
            return '<a href="/artist/' + self.escapeHtml(artist.slug) + '" class="ap-sim">' +
                '<span class="ap-sim__img"><img src="' + self.escapeHtml(artist.image) + '" alt="' + self.escapeHtml(artist.name) + '" loading="lazy"></span>' +
                '<span class="ap-sim__name">' + self.escapeHtml(artist.name) + '</span>' +
                '<span class="ap-sim__genre">' + self.escapeHtml(artist.genre) + '</span>' +
            '</a>';
        }).join('');
    },

    /**
     * Load follow status for artist
     */
    async loadFollowStatus() {
        if (!this.artistSlug) return;

        try {
            var response = await AmbiletAPI.checkArtistFavorite(this.artistSlug);
            if (response.success && response.data) {
                this.isFollowing = response.data.is_favorite;
                this.updateFollowButton();
            }
        } catch (e) {
            // Silently ignore - user not logged in or error
            console.log('[ArtistPage] Follow status check skipped');
        }
    },

    /**
     * Toggle follow status for artist
     */
    async toggleFollow() {
        if (!this.artistSlug) return;

        // Check if user is logged in
        if (!AmbiletAuth.isLoggedIn()) {
            window.location.href = '/cont/autentificare?redirect=' + encodeURIComponent(window.location.pathname);
            return;
        }

        try {
            var response = await AmbiletAPI.toggleArtistFavorite(this.artistSlug);
            console.log('[ArtistPage] Toggle follow response:', response);
            if (response.success && response.data) {
                this.isFollowing = response.data.is_favorite;
                this.updateFollowButton();
            }
        } catch (e) {
            console.error('[ArtistPage] Toggle follow failed:', e);
            if (e.status === 401) {
                window.location.href = '/cont/autentificare?redirect=' + encodeURIComponent(window.location.pathname);
            }
        }
    },

    /**
     * Update follow button visual state
     */
    updateFollowButton() {
        var btn = document.getElementById(this.elements.followBtn);
        var text = document.getElementById(this.elements.followText);
        if (!btn || !text) return;

        btn.classList.toggle('is-on', !!this.isFollowing);
        btn.setAttribute('aria-pressed', this.isFollowing ? 'true' : 'false');
        text.textContent = this.isFollowing ? 'Urmărești' : 'Urmărește';
    }
};

// Make available globally
window.ArtistPage = ArtistPage;
