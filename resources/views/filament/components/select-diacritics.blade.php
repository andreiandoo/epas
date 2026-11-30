{{-- Dropdowns with fixed options filter in the browser; make "stefan" also match "Ștefan". --}}
<script>
(function () {
    if (window.__epSelectFold) return;
    window.__epSelectFold = true;

    const fold = (s) => String(s ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

    function patch(select) {
        const proto = select && Object.getPrototypeOf(select);
        if (!proto || typeof proto.filterOptions !== 'function' || proto.__epFold) return;
        proto.__epFold = true;

        proto.filterOptions = function (query) {
            const inLabel = this.searchableOptionFields.includes('label');
            const inValue = this.searchableOptionFields.includes('value');
            const q = fold(query);
            const hit = (o) => (inLabel && fold(o.label).includes(q)) || (inValue && fold(o.value).includes(q));
            const filtered = [];

            for (const option of this.originalOptions) {
                if (option.options && Array.isArray(option.options)) {
                    const group = option.options.filter(hit);
                    if (group.length) filtered.push({ label: option.label, options: group });
                } else if (hit(option)) {
                    filtered.push(option);
                }
            }

            this.options = filtered;
            this.renderOptions();
            if (this.options.length === 0) this.showNoResultsMessage();
            if (this.isOpen) this.positionDropdown();
        };
    }

    // The Select class isn't global: reach it through the first instance the user touches.
    function onTouch(e) {
        if (!window.Alpine || !e.target.closest) return;
        let el = e.target.closest('[x-data]');
        while (el) {
            try {
                const data = window.Alpine.$data(el);
                if (data && data.select) { patch(data.select); return; }
            } catch (err) { return; }
            el = el.parentElement ? el.parentElement.closest('[x-data]') : null;
        }
    }

    ['focusin', 'mousedown', 'keydown'].forEach((type) => document.addEventListener(type, onTouch, true));
})();
</script>
