{{-- Stiluri comune pentru paginile de rapoarte (fiscale, statistici, rapoarte configurabile); totul sub .ep-rp --}}
<style>
.ep-rp { --rp-text:#111827; --rp-soft:#4b5563; --rp-muted:#6b7280; --rp-line:#e5e7eb; --rp-card:#ffffff; --rp-sunk:#f8fafc; --rp-accent:#4f46e5; }
.dark .ep-rp { --rp-text:#e6e9ee; --rp-soft:#aab3c0; --rp-muted:#8b95a3; --rp-line:#232a35; --rp-card:#12161d; --rp-sunk:#0d1117; --rp-accent:#818cf8; }
.ep-rp { display:flex; flex-direction:column; gap:20px; color:var(--rp-text); }
.ep-rp-card { background:var(--rp-card); border:1px solid var(--rp-line); border-radius:12px; overflow:hidden; }
.ep-rp-card__head { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:14px 18px; border-bottom:1px solid var(--rp-line); }
.ep-rp-card__title { font-size:14px; font-weight:700; color:var(--rp-text); margin:0; }
.ep-rp-card__body { padding:16px 18px; }
.ep-rp-lead { font-size:12.5px; line-height:1.5; color:var(--rp-muted); margin:0; }
.ep-rp-h { display:flex; align-items:center; gap:8px; margin:0 0 10px; font-size:12px; font-weight:700; letter-spacing:.05em; text-transform:uppercase; color:var(--rp-muted); }
.ep-rp-h svg { width:16px; height:16px; }
.ep-rp-back { display:inline-flex; align-items:center; gap:6px; font-size:13px; font-weight:500; color:var(--rp-soft); text-decoration:none; }
.ep-rp-back:hover { color:var(--rp-accent); }
.ep-rp-back svg { width:16px; height:16px; }
.ep-rp-num { font-variant-numeric:tabular-nums; }
.ep-rp-muted { color:var(--rp-muted); }
.ep-rp-link { color:var(--rp-accent); font-weight:600; text-decoration:none; }
.ep-rp-link:hover { text-decoration:underline; }

/* filtre */
.ep-rp-filters { display:grid; gap:12px; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); }
.ep-rp-field label { display:block; margin-bottom:4px; font-size:12px; font-weight:600; color:var(--rp-muted); }
.ep-rp-field select, .ep-rp-search { width:100%; height:36px; border-radius:8px; font-size:13px; }
.ep-rp-search { margin-bottom:12px; }

/* cifre de sus */
.ep-rp-kpis { display:grid; gap:12px; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); }
.ep-rp-kpis--4 { grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); }
.ep-rp-kpi { background:var(--rp-card); border:1px solid var(--rp-line); border-radius:12px; padding:14px 16px; min-width:0; }
.ep-rp-kpi__label { font-size:12px; font-weight:600; color:var(--rp-muted); margin:0; }
.ep-rp-kpi__value { margin:4px 0 0; font-size:22px; line-height:1.2; font-weight:700; color:var(--rp-text); font-variant-numeric:tabular-nums; }
.ep-rp-kpi__value small { font-size:12px; font-weight:500; color:var(--rp-muted); }
.ep-rp-kpi__sub { margin:4px 0 0; font-size:12px; color:var(--rp-muted); font-variant-numeric:tabular-nums; }
.ep-rp-kpi--icon { display:flex; align-items:flex-start; gap:12px; }
.ep-rp-kpi__ico { flex:none; display:flex; align-items:center; justify-content:center; width:36px; height:36px; border-radius:10px; background:rgba(99,102,241,.1); color:#4f46e5; }
.dark .ep-rp-kpi__ico { background:rgba(129,140,248,.14); color:#a5b4fc; }
.ep-rp-kpi__ico svg { width:18px; height:18px; }
.ep-rp-kpi__ico--ok { background:rgba(16,185,129,.12); color:#059669; } .dark .ep-rp-kpi__ico--ok { background:rgba(52,211,153,.14); color:#34d399; }
.ep-rp-kpi__ico--warn { background:rgba(245,158,11,.14); color:#b45309; } .dark .ep-rp-kpi__ico--warn { background:rgba(251,191,36,.14); color:#fbbf24; }
.ep-rp-kpi__ico--info { background:rgba(14,165,233,.12); color:#0369a1; } .dark .ep-rp-kpi__ico--info { background:rgba(56,189,248,.14); color:#38bdf8; }
.ep-rp-tone-ok { color:#059669; } .dark .ep-rp-tone-ok { color:#34d399; }
.ep-rp-tone-warn { color:#b45309; } .dark .ep-rp-tone-warn { color:#fbbf24; }
.ep-rp-tone-bad { color:#dc2626; } .dark .ep-rp-tone-bad { color:#f87171; }
.ep-rp-tone-info { color:#0369a1; } .dark .ep-rp-tone-info { color:#38bdf8; }

/* pastile */
.ep-rp-pill { display:inline-flex; align-items:center; gap:5px; height:24px; padding:0 9px; border-radius:999px; font-size:12px; font-weight:600; white-space:nowrap; }
.ep-rp-pill i { width:6px; height:6px; border-radius:999px; background:currentColor; }
.ep-rp-pill--ok { background:rgba(16,185,129,.12); color:#059669; } .dark .ep-rp-pill--ok { color:#34d399; }
.ep-rp-pill--warn { background:rgba(245,158,11,.14); color:#b45309; } .dark .ep-rp-pill--warn { color:#fbbf24; }
.ep-rp-pill--bad { background:rgba(239,68,68,.12); color:#dc2626; } .dark .ep-rp-pill--bad { color:#f87171; }
.ep-rp-pill--info { background:rgba(14,165,233,.12); color:#0369a1; } .dark .ep-rp-pill--info { color:#38bdf8; }
.ep-rp-pill--mute { background:rgba(107,114,128,.14); color:#4b5563; } .dark .ep-rp-pill--mute { color:#9ca3af; }

/* liste cu rânduri */
.ep-rp-rows > * + * { border-top:1px solid var(--rp-line); }
.ep-rp-row { padding:14px 18px; }
.ep-rp-row__top { display:flex; align-items:flex-start; justify-content:space-between; gap:12px; }
.ep-rp-row__name { font-size:14px; font-weight:600; }
.ep-rp-row__meta { margin:2px 0 0; font-size:12.5px; color:var(--rp-muted); }
.ep-rp-row__nums { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:12px; margin-top:10px; }
.ep-rp-row__nums p { margin:0; }
.ep-rp-row__nums .k { font-size:11.5px; color:var(--rp-muted); }
.ep-rp-row__nums .v { font-size:14px; font-weight:600; font-variant-numeric:tabular-nums; }

/* tabel simplu */
.ep-rp-tablewrap { overflow-x:auto; }
.ep-rp-table { width:100%; border-collapse:collapse; font-size:13px; }
.ep-rp-table th { padding:10px 16px; text-align:left; font-size:11.5px; font-weight:600; letter-spacing:.04em; text-transform:uppercase; color:var(--rp-muted); border-bottom:1px solid var(--rp-line); white-space:nowrap; }
.ep-rp-table td { padding:12px 16px; border-bottom:1px solid var(--rp-line); color:var(--rp-soft); font-variant-numeric:tabular-nums; }
.ep-rp-table tr:last-child td { border-bottom:0; }
.ep-rp-table .r { text-align:right; }
.ep-rp-table td.k { color:var(--rp-text); font-weight:600; }
.ep-rp-table td.t { color:var(--rp-text); font-weight:700; }
.ep-rp-dot { display:inline-block; width:8px; height:8px; border-radius:999px; margin-right:6px; vertical-align:middle; }

/* blocuri de detaliu (impozite) */
.ep-rp-tax__stack { display:flex; flex-direction:column; gap:16px; padding:16px 18px; }
.ep-rp-sub { margin:0 0 8px; display:flex; align-items:center; gap:6px; font-size:12.5px; font-weight:700; color:var(--rp-soft); }
.ep-rp-sub svg { width:15px; height:15px; color:var(--rp-muted); }
.ep-rp-box { background:var(--rp-sunk); border:1px solid var(--rp-line); border-radius:10px; padding:12px 14px; font-size:13px; color:var(--rp-soft); }
.ep-rp-box > * + * { margin-top:8px; }
.ep-rp-box p { margin:0; }
.ep-rp-kv { display:flex; justify-content:space-between; gap:16px; }
.ep-rp-kv span:first-child { color:var(--rp-muted); }
.ep-rp-kv span:last-child { color:var(--rp-text); font-weight:500; text-align:right; }
.ep-rp-note { border-radius:10px; padding:12px 14px; border:1px solid; font-size:13px; }
.ep-rp-note h6 { margin:0 0 6px; font-size:12.5px; font-weight:700; }
.ep-rp-note--info { background:rgba(14,165,233,.08); border-color:rgba(14,165,233,.28); color:#0369a1; } .dark .ep-rp-note--info { color:#7dd3fc; }
.ep-rp-note--ok { background:rgba(16,185,129,.08); border-color:rgba(16,185,129,.28); color:#047857; } .dark .ep-rp-note--ok { color:#6ee7b7; }
.ep-rp-empty { text-align:center; padding:40px 16px; color:var(--rp-muted); font-size:13px; }
.ep-rp-empty svg { width:36px; height:36px; margin:0 auto 8px; display:block; }
.ep-rp-empty h3 { margin:0 0 4px; font-size:14px; font-weight:700; color:var(--rp-text); }
.ep-rp-empty p { margin:0; }

/* pastile de rapoarte salvate */
.ep-rp-tabs { display:flex; flex-wrap:wrap; align-items:center; gap:8px; }
.ep-rp-tab { display:inline-flex; align-items:center; height:32px; padding:0 14px; border-radius:999px; font-size:13px; font-weight:600; color:var(--rp-soft); background:var(--rp-card); border:1px solid var(--rp-line); text-decoration:none; transition:background .12s,color .12s; }
.ep-rp-tab:hover { background:var(--rp-sunk); color:var(--rp-text); }
.ep-rp-tab--on, .ep-rp-tab--on:hover { background:var(--rp-accent); border-color:var(--rp-accent); color:#fff; }
.ep-rp-meta { display:flex; flex-wrap:wrap; gap:4px 8px; font-size:12.5px; color:var(--rp-muted); }
.ep-rp-meta span + span::before { content:"·"; margin-right:8px; color:var(--rp-line); }

@media (max-width:640px) { .ep-rp-row__nums { grid-template-columns:1fr; } .ep-rp-kv { flex-direction:column; gap:2px; } .ep-rp-kv span:last-child { text-align:left; } }
</style>
