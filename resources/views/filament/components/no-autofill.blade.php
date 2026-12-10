{{-- Fields inside [data-ep-no-autofill] stay read-only until clicked: Chrome ignores
     autocomplete="off" for saved addresses and logins, but it never fills a read-only
     field, so a picked suggestion only lands in the field the operator is typing in. --}}
<script>
(function () {
    if (window.__epNoAutofill) return;
    window.__epNoAutofill = true;

    const FIELDS = 'input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]):not([type=range]):not([type=color]), textarea';

    function own(el) {
        return el && el.matches && el.matches(FIELDS) && el.closest('[data-ep-no-autofill]');
    }

    function lock(el) {
        if (el === document.activeElement || el.readOnly || el.disabled) return;
        el.readOnly = true;
        el.setAttribute('data-ep-ro', '1');
    }

    function unlock(el) {
        if (!el.hasAttribute('data-ep-ro')) return; // read-only from the server: leave it
        el.readOnly = false;
        el.removeAttribute('data-ep-ro');
    }

    function lockAll() {
        document.querySelectorAll('[data-ep-no-autofill]').forEach((box) => {
            box.querySelectorAll(FIELDS).forEach(lock);
        });
    }

    ['pointerdown', 'focusin'].forEach((type) => document.addEventListener(type, (e) => {
        if (own(e.target)) unlock(e.target);
    }, true));

    document.addEventListener('focusout', (e) => {
        if (own(e.target)) setTimeout(() => lock(e.target), 0);
    }, true);

    // A Livewire update re-renders the inputs without our flag: lock them again.
    function hook() {
        window.Livewire.hook('commit', ({ succeed }) => succeed(() => requestAnimationFrame(lockAll)));
    }
    if (window.Livewire) hook(); else document.addEventListener('livewire:init', hook);

    document.addEventListener('livewire:navigated', lockAll);
    lockAll(); // the form is already above this script
    document.addEventListener('DOMContentLoaded', lockAll);
})();
</script>
