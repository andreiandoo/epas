/**
 * Ambilet.ro - shared bits for category and genre pages:
 * - CxShowcase.loadBand(): the promoted "Nu rata aceste evenimente" band
 *   (1 = billboard, 2 = pair, 3 = big card + two side cards with the big slot rotating per view, 4+ = grid;
 *   below 769px, 2+ events become a horizontal carousel)
 * - CxShowcase.initPills(): one-row pill strip with arrows and edge fades
 *
 * Markup and styles: category.php / genre.php + assets/css/category-showcase.css
 */
const CxShowcase = {
    /**
     * @param {Object} opts
     * @param {Object} opts.params       query for /events/featured
     * @param {string} opts.rotateKey    localStorage key suffix for the rotation
     * @param {string} [opts.expectGenre] only show the band if the API confirms it filtered by this genre
     */
    async loadBand(opts) {
        const section = document.getElementById('categoryFeaturedSection');
        const container = document.getElementById('categoryFeaturedEvents');
        if (!section || !container) return;

        try {
            const response = await AmbiletAPI.get('/events/featured?' + new URLSearchParams(opts.params).toString());
            // An older backend ignores ?genre and would return every promoted event; don't show those.
            if (opts.expectGenre && response.data?.genre !== opts.expectGenre) {
                section.classList.add('hidden');
                return;
            }
            let events = response.data?.events || (Array.isArray(response.data) ? response.data : []);
            events = events.filter(e => e && !e.is_cancelled);
            if (events.length === 0) {
                section.classList.add('hidden');
                return;
            }

            // Paid slots: rotate the order so each promoted event gets the big slot in turn.
            if (events.length > 1) {
                events = this.rotate(events, opts.rotateKey || 'default');
            }

            if (events.length === 1) {
                container.innerHTML = this.renderBillboard(events[0]);
            } else {
                const layout = events.length === 2 ? 'cx-n2' : (events.length === 3 ? 'cx-n3' : 'cx-nmany');
                container.innerHTML = '<div class="cx-grid ' + layout + '">' +
                    events.map(e => this.renderCard(e)).join('') + '</div>';
            }

            this.setBackdrop(events[0]);
            section.classList.remove('hidden');
            this.bindCarousel(events);
        } catch (e) {
            console.warn('Failed to load promoted events:', e);
            section.classList.add('hidden');
        }
    },

    rotate(events, key) {
        let offset = 0;
        try {
            const storageKey = 'amb_feat_' + key;
            const seen = parseInt(localStorage.getItem(storageKey) || '0', 10) || 0;
            offset = seen % events.length;
            localStorage.setItem(storageKey, String(seen + 1));
        } catch (e) {
            offset = Math.floor(Math.random() * events.length);
        }
        return events.slice(offset).concat(events.slice(0, offset));
    },

    image(event) {
        return event.featured_image || event.hero_image_url || event.image || '/assets/images/default-event.png';
    },

    setBackdrop(event) {
        const bg = document.getElementById('categoryFeaturedBg');
        if (!bg || !event) return;
        const src = this.image(event);
        if (bg.getAttribute('src') !== src) bg.setAttribute('src', src);
    },

    /**
     * Mobile carousel: dots + backdrop follow the card in view.
     */
    bindCarousel(events) {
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
                this.setBackdrop(events[idx]);
            });
        }, { passive: true });
    },

    dateParts(event) {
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

    price(event) {
        const p = parseFloat(event.price_from);
        if (!p || isNaN(p)) return '';
        const txt = Number.isInteger(p) ? String(p) : p.toFixed(2).replace('.', ',');
        return txt + ' lei';
    },

    place(event) {
        const venue = event.venue_name || (event.venue ? event.venue.name : '') || '';
        const city = event.venue_city || (event.venue ? event.venue.city : '') || '';
        if (venue && city && venue.indexOf(city) === -1) return venue + ', ' + city;
        return venue || city;
    },

    esc(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;').replace(/"/g, '&quot;')
            .replace(/</g, '&lt;').replace(/>/g, '&gt;');
    },

    icons: {
        calendar: '<svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>',
        clock: '<svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
        pin: '<svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>',
        arrow: '<svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M17 8l4 4m0 0l-4 4m4-4H3"/></svg>',
        star: '<svg width="13" height="13" fill="#E67E22" viewBox="0 0 20 20" aria-hidden="true"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>'
    },

    chips(d) {
        if (!d) return '';
        return '<div class="cx-chips">' +
            '<div class="cx-date"><div class="cx-date__wd">' + d.wd + '</div><div class="cx-date__day">' + d.day + '</div><div class="cx-date__mo">' + d.mo + '</div></div>' +
            (d.soon ? '<span class="cx-soon">' + d.soon + '</span>' : '') +
        '</div>';
    },

    cta(event) {
        if (event.is_sold_out) {
            return '<span class="cx-cta cx-cta--off">Sold out</span>';
        }
        return '<span class="cx-cta"><span>Cumpără<span class="cx-cta__more"> bilete</span></span>' + this.icons.arrow + '</span>';
    },

    /**
     * One promoted event: big image + full details. No "Recomandat" pill (the band already says it).
     */
    renderBillboard(event) {
        const url = '/bilete/' + encodeURIComponent(event.slug || '');
        const title = event.name || event.title || 'Eveniment';
        const d = this.dateParts(event);
        const place = this.place(event);
        const price = this.price(event);
        const desc = (event.short_description || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
        const when = d ? d.longDate + (d.time ? ' · ' + d.time : '') : '';

        return '<div class="cx-bill">' +
            '<a href="' + url + '" class="cx-bill__media" tabindex="-1" aria-hidden="true">' +
                '<img src="' + this.esc(this.image(event)) + '" alt="" loading="lazy" decoding="async">' +
                this.chips(d) +
            '</a>' +
            '<div class="cx-bill__body">' +
                '<h3 class="cx-bill__title"><a href="' + url + '">' + this.esc(title) + '</a></h3>' +
                '<div class="cx-meta">' +
                    (when ? '<span>' + this.icons.calendar + this.esc(when) + '</span>' : '') +
                    (place ? '<span>' + this.icons.pin + this.esc(place) + '</span>' : '') +
                '</div>' +
                (desc ? '<p class="cx-bill__desc">' + this.esc(desc) + '</p>' : '') +
                '<div class="cx-bill__buy">' +
                    '<a href="' + url + '" class="' + (event.is_sold_out ? 'cx-cta cx-cta--off' : 'cx-cta') + '">' +
                        (event.is_sold_out ? 'Sold out' : 'Cumpără bilete' + this.icons.arrow) +
                    '</a>' +
                    (price ? '<div class="cx-price"><div class="cx-price__label">Bilete de la</div><div class="cx-price__value">' + price + '</div></div>' : '') +
                '</div>' +
            '</div>' +
        '</div>';
    },

    /**
     * Card for 2+ promoted events. Layout (overlay / side / carousel) is decided by CSS.
     */
    renderCard(event) {
        const url = '/bilete/' + encodeURIComponent(event.slug || '');
        const title = event.name || event.title || 'Eveniment';
        const d = this.dateParts(event);
        const place = this.place(event);
        const price = this.price(event);
        const when = d ? d.shortDate + (d.time ? ' · ' + d.time : '') : '';

        return '<a href="' + url + '" class="cx-card">' +
            '<div class="cx-card__media">' +
                '<img src="' + this.esc(this.image(event)) + '" alt="" loading="lazy" decoding="async">' +
                this.chips(d) +
            '</div>' +
            '<div class="cx-card__body">' +
                '<span class="cx-pill">' + this.icons.star + 'Recomandat</span>' +
                '<h3 class="cx-card__title">' + this.esc(title) + '</h3>' +
                '<div class="cx-meta">' +
                    (when ? '<span>' + this.icons.clock + this.esc(when) + '</span>' : '') +
                    (place ? '<span>' + this.icons.pin + this.esc(place) + '</span>' : '') +
                '</div>' +
                '<div class="cx-card__foot">' +
                    (price ? '<div class="cx-price"><div class="cx-price__label">Bilete de la</div><div class="cx-price__value">' + price + '</div></div>' : '<div></div>') +
                    this.cta(event) +
                '</div>' +
            '</div>' +
        '</a>';
    },

    /**
     * One-row pill strip: arrows + edge fades only when the pills overflow.
     * Works with pills that load later (MutationObserver).
     */
    initPills(wrapper) {
        if (!wrapper || wrapper.dataset.cxReady) return;
        wrapper.dataset.cxReady = '1';
        const track = wrapper.querySelector('.cx-genres');
        if (!track) return;
        const prev = wrapper.querySelector('.cx-pills__btn--prev');
        const next = wrapper.querySelector('.cx-pills__btn--next');

        const update = () => {
            const max = track.scrollWidth - track.clientWidth;
            wrapper.classList.toggle('has-prev', max > 1 && track.scrollLeft > 1);
            wrapper.classList.toggle('has-next', max > 1 && track.scrollLeft < max - 1);
        };
        const step = dir => track.scrollBy({ left: dir * Math.max(160, track.clientWidth * 0.7), behavior: 'smooth' });

        if (prev) prev.addEventListener('click', () => step(-1));
        if (next) next.addEventListener('click', () => step(1));
        track.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update);
        if ('MutationObserver' in window) {
            new MutationObserver(update).observe(track, { childList: true });
        }
        if (document.fonts && document.fonts.ready) document.fonts.ready.then(update);
        update();
    }
};

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-cx-pills]').forEach(el => CxShowcase.initPills(el));
});

window.CxShowcase = CxShowcase;
