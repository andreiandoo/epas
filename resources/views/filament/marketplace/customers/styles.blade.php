{{-- Customer view + edit pages (HasCustomerChrome); everything under .ep-rec, tokens come from records/styles --}}
<style>
.ep-rec { --cu-card:#ffffff; --cu-sub:#f9fafb; --cu-hover:#f3f4f6; --cu-track:#e5e7eb; --cu-on:#eceff3; --cu-bad:#b91c1c; --cu-ok:#047857; --cu-warn:#b45309; --cu-info:#1d4ed8; }
.dark .ep-rec { --cu-card:#12161c; --cu-sub:#0f1318; --cu-hover:#151a21; --cu-track:#232a35; --cu-on:#1d232c; --cu-bad:#fca5a5; --cu-ok:#34d399; --cu-warn:#fcd34d; --cu-info:#93c5fd; }

/* avatar before the name in the header */
.ep-rec .ep-cu-av { display:inline-flex; align-items:center; justify-content:center; width:40px; height:40px; margin-inline-end:12px; border-radius:999px; background:var(--cu-on); color:var(--rec-soft); font-size:14px; font-weight:700; letter-spacing:0; vertical-align:middle; }

/* shared small pieces (sidebar of the edit page and the view page) */
.ep-cu-rows { display:flex; flex-direction:column; }
.ep-cu-row { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:7px 0; border-top:1px solid var(--rec-line); font-size:13px; color:var(--rec-text); }
.ep-cu-row:first-child { border-top:0; }
.ep-cu-row > span:first-child { color:var(--rec-muted); }
.ep-cu-row > span:last-child { text-align:right; overflow-wrap:anywhere; }
.ep-cu-row .ep-cu-strong, .ep-cu-strong { color:var(--rec-text); font-weight:500; }
.ep-cu-row.is-missing > span:first-child, .ep-cu-row.is-missing > span:last-child { color:var(--cu-bad); }
.ep-cu-hint { font-size:12px; line-height:1.45; color:var(--rec-muted); }
.ep-cu-code { padding:1px 5px; border-radius:4px; background:var(--cu-on); font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-size:11.5px; }
.ep-cu-mono { font-family:ui-monospace,SFMono-Regular,Menlo,monospace; }
.ep-cu-pm { display:flex; flex-direction:column; gap:1px; text-align:left !important; }
.ep-cu-pm strong { font-weight:600; color:var(--rec-text); }
.ep-cu-pm small { font-size:12px; color:var(--rec-muted); }
.ep-cu-city { font-size:15px; font-weight:600; color:var(--rec-text); }
.ep-cu-bar { display:flex; height:8px; margin:10px 0 6px; border-radius:999px; overflow:hidden; background:var(--cu-track); }
.ep-cu-seg--0 { background:#3b82f6; } .ep-cu-seg--1 { background:#6b7280; } .ep-cu-seg--2 { background:#14b8a6; } .ep-cu-seg--3 { background:#a78bfa; }
.ep-cu-chips { display:flex; flex-wrap:wrap; align-items:center; gap:6px; }
.ep-cu-chip { display:inline-flex; align-items:center; height:26px; padding:0 10px; border-radius:999px; background:var(--cu-on); color:var(--rec-soft); font-size:12.5px; }
.ep-cu-pill { display:inline-flex; align-items:center; gap:5px; height:22px; padding:0 8px; border-radius:999px; font-size:12px; font-weight:500; line-height:1; white-space:nowrap; }
.ep-cu-pill--ok { background:rgba(16,185,129,.12); color:var(--cu-ok); }
.ep-cu-pill--warn { background:rgba(245,158,11,.14); color:var(--cu-warn); }
.ep-cu-pill--bad { background:rgba(239,68,68,.12); color:var(--cu-bad); }
.ep-cu-pill--info { background:rgba(59,130,246,.12); color:var(--cu-info); }
.ep-cu-pill--mute { background:rgba(107,114,128,.14); color:var(--rec-soft); }

/* view page */
.ep-cu { display:flex; flex-direction:column; gap:18px; color:var(--rec-text); }
.ep-cu-narr { padding:10px 14px; border-inline-start:3px solid #3b82f6; border-radius:0 8px 8px 0; background:var(--cu-sub); font-size:13px; line-height:1.5; color:var(--rec-soft); }
.ep-cu-card { background:var(--cu-card); border:1px solid var(--rec-line); border-radius:12px; }
.ep-cu-card-h { display:flex; align-items:center; gap:10px; padding:14px 20px; border-bottom:1px solid var(--rec-line); }
.ep-cu-card-h h2 { margin:0; font-size:15px; font-weight:600; }
.ep-cu-card-h .ep-cu-hint { margin-inline-start:auto; }
.ep-cu-card-b { padding:18px 20px; }
.ep-cu-card-b--rows { padding-block:6px; }
.ep-cu-kpi { display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:1px; overflow:hidden; background:var(--rec-line); border:1px solid var(--rec-line); border-radius:12px; }
.ep-cu-kpi > div { padding:14px 18px; background:var(--cu-card); }
.ep-cu-k { font-size:12px; color:var(--rec-muted); }
.ep-cu-v { margin-top:4px; font-size:20px; font-weight:700; font-variant-numeric:tabular-nums; }
.ep-cu-kpi .ep-cu-hint { margin-top:2px; }
.ep-cu-tabs { display:flex; flex-wrap:wrap; gap:4px; }
.ep-cu-tab { display:inline-flex; align-items:center; gap:7px; height:34px; padding:0 12px; border:0; border-radius:8px; background:transparent; color:var(--rec-muted); font-size:13px; font-weight:500; cursor:pointer; white-space:nowrap; }
.ep-cu-tab:hover { color:var(--rec-text); }
.ep-cu-tab.on { background:var(--cu-on); color:var(--rec-text); }
.ep-cu-tab:focus-visible { outline:2px solid #3b82f6; outline-offset:1px; }
.ep-cu-tab b { padding:1px 6px; border-radius:999px; background:var(--cu-track); color:var(--rec-soft); font-size:11px; font-weight:600; font-variant-numeric:tabular-nums; }
.ep-cu-cols { display:flex; flex-wrap:wrap; gap:20px; align-items:flex-start; }
.ep-cu-main { flex:999 1 620px; min-width:0; display:flex; flex-direction:column; gap:16px; }
.ep-cu-side { flex:1 1 300px; max-width:400px; min-width:0; display:flex; flex-direction:column; gap:16px; }
.ep-cu-stack { display:flex; flex-direction:column; gap:16px; }
.ep-cu-tiles { display:grid; grid-template-columns:repeat(auto-fit, minmax(190px, 1fr)); gap:12px; }
.ep-cu-tile { min-width:0; padding:12px 14px; border:1px solid var(--rec-line); border-radius:10px; }
.ep-cu-tile .ep-cu-v { font-size:16px; overflow-wrap:anywhere; }
.ep-cu-tile .ep-cu-hint { margin-top:2px; }
.ep-cu-mini { display:flex; flex-direction:column; gap:2px; margin-top:6px; font-size:13px; }
.ep-cu-mini > div { display:flex; justify-content:space-between; gap:10px; color:var(--rec-soft); font-variant-numeric:tabular-nums; }
.ep-cu-mini > div.is-bad { color:var(--cu-bad); }
.ep-cu-chart { position:relative; height:260px; }
.ep-cu-grid3 { display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:16px; }
.ep-cu-grid2 { display:grid; grid-template-columns:repeat(auto-fit, minmax(300px, 1fr)); gap:16px; }
.ep-cu-list { list-style:none; margin:0; padding:0; }
.ep-cu-list li { display:flex; align-items:center; justify-content:space-between; gap:10px; padding:7px 0; border-top:1px solid var(--rec-line); font-size:13px; }
.ep-cu-list li:first-child { border-top:0; }
.ep-cu-list .n { font-size:12px; color:var(--rec-muted); font-variant-numeric:tabular-nums; }
.ep-cu-list .n strong { margin-inline-start:4px; color:var(--rec-text); font-weight:600; }
.ep-cu-note { padding:12px 14px; border:1px dashed var(--rec-sep); border-radius:10px; font-size:12.5px; line-height:1.5; color:var(--rec-soft); }
.ep-cu-note strong { color:var(--rec-text); }
.ep-cu-link { color:var(--primary-600); } .dark .ep-cu-link { color:var(--primary-400); }
.ep-cu-link:hover { text-decoration:underline; }

/* list-style tables */
.ep-cu-tw { overflow-x:auto; }
.ep-cu-tb { width:100%; border-collapse:collapse; font-size:13px; }
.ep-cu-tb th { padding:10px 14px; border-bottom:1px solid var(--rec-line); text-align:left; font-size:12px; font-weight:500; color:var(--rec-muted); white-space:nowrap; }
.ep-cu-tb td { padding:11px 14px; border-bottom:1px solid var(--rec-line); vertical-align:middle; }
.ep-cu-tb tbody tr:last-child td { border-bottom:0; }
.ep-cu-tb tbody tr.is-link { cursor:pointer; }
.ep-cu-tb tbody tr:hover > td { background:var(--cu-hover); }
.ep-cu-tb .r { text-align:right; font-variant-numeric:tabular-nums; }
.ep-cu-tb .sub { margin-top:2px; font-size:12px; color:var(--rec-muted); }
.ep-cu-tb .ttl { max-width:340px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-weight:500; }
.ep-cu-tb .nw { white-space:nowrap; }
.ep-cu-tb .soft { color:var(--rec-soft); }
.ep-cu-tb .pos { color:var(--cu-ok); font-weight:600; } .ep-cu-tb .neg { color:var(--cu-bad); font-weight:600; }
.ep-cu-empty { padding:18px 20px; font-size:13px; color:var(--rec-muted); }
.ep-cu-progress { height:10px; border-radius:999px; background:var(--cu-track); overflow:hidden; }
.ep-cu-progress > span { display:block; height:100%; border-radius:999px; background:#06b6d4; }
.ep-cu-badges { display:grid; grid-template-columns:repeat(auto-fill, minmax(200px, 1fr)); gap:10px; }
.ep-cu-badge { display:flex; align-items:center; gap:10px; padding:10px 12px; border:1px solid var(--rec-line); border-radius:10px; }
.ep-cu-badge-ic { display:inline-flex; align-items:center; justify-content:center; flex:none; width:36px; height:36px; border-radius:8px; background:var(--cu-on); color:var(--rec-soft); overflow:hidden; }
.ep-cu-badge-ic img { width:100%; height:100%; object-fit:cover; }
.ep-cu-badge-ic svg { width:18px; height:18px; }
.ep-cu-wtable { width:100%; border-collapse:collapse; font-size:12.5px; }
.ep-cu-wtable th { padding:0 6px 6px; font-size:12px; font-weight:500; color:var(--rec-muted); text-align:center; }
.ep-cu-wtable th:first-child, .ep-cu-wtable td:first-child { text-align:left; padding-inline-start:0; }
.ep-cu-wtable th:last-child, .ep-cu-wtable td:last-child { text-align:right; padding-inline-end:0; }
.ep-cu-wtable td { padding:6px; border-top:1px solid var(--rec-line); text-align:center; font-variant-numeric:tabular-nums; }
.ep-cu-wtable td:last-child { font-weight:600; }
</style>
