{{-- Shared look for invitations / SMS / notifications / chat stats pages; everything under .ep-c4 --}}
<style>
.ep-c4 { --c4-text:#111827; --c4-soft:#4b5563; --c4-muted:#6b7280; --c4-line:#e5e7eb; --c4-card:#fff; --c4-head:#f9fafb; }
.dark .ep-c4 { --c4-text:#e6e9ee; --c4-soft:#aab3c0; --c4-muted:#8b95a3; --c4-line:#232a35; --c4-card:#161b22; --c4-head:#1b212b; }
/* page header: plain title + subtitle + meta actions */
.ep-c4-head { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px 16px; padding:2px 0 4px; }
.ep-c4-head h1, .ep-c4-head h2 { margin:0; font-size:20px; line-height:1.3; font-weight:700; letter-spacing:-.01em; color:var(--c4-text); }
.ep-c4-head p { margin:3px 0 0; font-size:13px; color:var(--c4-soft); }
.ep-c4-head__ico { display:flex; align-items:center; justify-content:center; width:40px; height:40px; border-radius:10px; background:rgba(107,114,128,.12); color:var(--c4-soft); flex:none; }
.ep-c4-head__ico svg { width:20px; height:20px; }
.ep-c4-links { display:flex; flex-wrap:wrap; align-items:center; gap:6px 14px; font-size:13px; }
.ep-c4-links a { display:inline-flex; align-items:center; gap:5px; color:var(--c4-soft); text-decoration:none; }
.ep-c4-links a:hover { color:var(--c4-text); text-decoration:underline; }
.ep-c4-links svg { width:14px; height:14px; }
/* cards */
.ep-c4-card { background:var(--c4-card); border:1px solid var(--c4-line); border-radius:12px; overflow:hidden; }
.ep-c4-card__title { margin:0; padding:12px 16px; font-size:14px; font-weight:600; color:var(--c4-text); border-bottom:1px solid var(--c4-line); }
.ep-c4-note { padding:10px 14px; font-size:12.5px; line-height:1.5; color:var(--c4-soft); background:var(--c4-head); border:1px solid var(--c4-line); border-radius:10px; }
/* tables */
.ep-c4 table { font-variant-numeric:tabular-nums; }
.ep-c4 thead th { font-size:11.5px !important; font-weight:600 !important; letter-spacing:.02em; text-transform:none !important; color:var(--c4-muted) !important; background:var(--c4-head) !important; }
.ep-c4 tbody tr { transition:background .12s; }
.ep-c4 .ep-c4-num { font-variant-numeric:tabular-nums; }
/* state pills (same palette as ep-rec-pill) */
.ep-c4-pill { display:inline-flex; align-items:center; gap:5px; height:22px; padding:0 9px; border-radius:999px; font-size:12px; font-weight:600; white-space:nowrap; }
.ep-c4-pill--ok { background:rgba(16,185,129,.12); color:#059669; } .dark .ep-c4-pill--ok { color:#34d399; }
.ep-c4-pill--warn { background:rgba(245,158,11,.14); color:#b45309; } .dark .ep-c4-pill--warn { color:#fcd34d; }
.ep-c4-pill--bad { background:rgba(239,68,68,.12); color:#b91c1c; } .dark .ep-c4-pill--bad { color:#fca5a5; }
.ep-c4-pill--info { background:rgba(59,130,246,.12); color:#1d4ed8; } .dark .ep-c4-pill--info { color:#93c5fd; }
.ep-c4-pill--mute { background:rgba(107,114,128,.14); color:var(--c4-soft); }
/* SMS campaign pages were written for dark only; keep them readable in light mode */
html:not(.dark) .ep-c4 h2.text-white, html:not(.dark) .ep-c4 h3.text-gray-300 { color:var(--c4-text); }
html:not(.dark) .ep-c4 h3.text-gray-300 { color:var(--c4-soft); }
html:not(.dark) .ep-c4 span.text-white:not([class*="bg-"]), html:not(.dark) .ep-c4 p.text-white { color:var(--c4-text); }
html:not(.dark) .ep-c4 button.text-gray-400.hover\:text-white:hover { color:var(--c4-text); }
</style>
