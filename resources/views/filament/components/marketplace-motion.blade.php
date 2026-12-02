@php
    $v = fn (string $p) => @filemtime(public_path($p)) ?: 1;
@endphp
<script>
    (function () {
        // Pages with their own editors keep only the button press.
        var lite = /\/(page-builder|theme-editor|ticket-customizer|chat-console)(\/|$)|\/designer(\/|$)/.test(location.pathname);
        document.documentElement.classList.add(lite ? 'ep-motion-lite' : 'ep-motion');
        window.EP_MOTION_LABELS = @json(['saved' => __('Salvat'), 'recent' => __('Căutări recente'), 'clear' => __('Șterge')]);
    })();
</script>
<link rel="stylesheet" href="{{ asset('css/marketplace-motion.css') }}?v={{ $v('css/marketplace-motion.css') }}">
<script src="{{ asset('js/marketplace-motion.js') }}?v={{ $v('js/marketplace-motion.js') }}" defer></script>
