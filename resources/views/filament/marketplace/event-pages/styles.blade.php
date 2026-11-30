{{-- Cards, KPI tiles, pills and bars for event statistics / analytics / capacity / history pages; everything under .ep-ev --}}
<style>
.ep-ev { --ev-card:#fff; --ev-text:#111827; --ev-soft:#4b5563; --ev-muted:#6b7280; --ev-line:#e5e7eb; --ev-fill:#f3f4f6; font-variant-numeric:tabular-nums; }
.dark .ep-ev { --ev-card:#161b22; --ev-text:#e6e9ee; --ev-soft:#aab3c0; --ev-muted:#8b95a3; --ev-line:#232a35; --ev-fill:#1d242e; }
.ep-ev-card { background:var(--ev-card); border:1px solid var(--ev-line); border-radius:12px; padding:18px 20px; }
.ep-ev-card--flush { padding:0; overflow:hidden; }
.ep-ev-card-h { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:14px; }
.ep-ev-card--flush .ep-ev-card-h { margin:0; padding:12px 18px; border-bottom:1px solid var(--ev-line); }
.ep-ev-card-t { font-size:15px; font-weight:600; color:var(--ev-text); margin:0; }
.ep-ev-head { display:flex; flex-wrap:wrap; align-items:flex-start; justify-content:space-between; gap:12px 20px; }
.ep-ev-title { font-size:22px; line-height:1.25; font-weight:700; letter-spacing:-.01em; color:var(--ev-text); margin:0; }
.ep-ev-sub { font-size:13px; color:var(--ev-soft); margin-top:4px; }
.ep-ev-meta { display:flex; flex-wrap:wrap; align-items:center; gap:6px 16px; margin-top:8px; font-size:13px; color:var(--ev-soft); }
.ep-ev-meta span { display:inline-flex; align-items:center; gap:5px; }
.ep-ev-meta svg { width:15px; height:15px; color:var(--ev-muted); }
.ep-ev-kpis { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px; }
@media (min-width:768px) { .ep-ev-kpis { grid-template-columns:repeat(4,minmax(0,1fr)); } }
.ep-ev-kpis--3 { grid-template-columns:repeat(2,minmax(0,1fr)); }
@media (min-width:768px) { .ep-ev-kpis--3 { grid-template-columns:repeat(3,minmax(0,1fr)); } }
.ep-ev-kpis--5 { grid-template-columns:repeat(2,minmax(0,1fr)); }
@media (min-width:768px) { .ep-ev-kpis--5 { grid-template-columns:repeat(5,minmax(0,1fr)); } }
.ep-ev-kpis--7 { grid-template-columns:repeat(3,minmax(0,1fr)); }
@media (min-width:768px) { .ep-ev-kpis--7 { grid-template-columns:repeat(7,minmax(0,1fr)); } }
.ep-ev-kpi { background:var(--ev-card); border:1px solid var(--ev-line); border-radius:12px; padding:14px 16px; }
.ep-ev-kpi--fill { background:var(--ev-fill); border-color:transparent; text-align:center; padding:12px 10px; }
.ep-ev-kpi-l { font-size:12px; color:var(--ev-muted); font-weight:500; }
.ep-ev-kpi-v { font-size:22px; line-height:1.2; font-weight:700; color:var(--ev-text); margin-top:4px; }
.ep-ev-kpi--fill .ep-ev-kpi-v { font-size:19px; margin-top:2px; }
.ep-ev-kpi-n { font-size:12px; color:var(--ev-muted); margin-top:4px; }
.ep-ev-ok { color:#059669; } .dark .ep-ev-ok { color:#34d399; }
.ep-ev-warn { color:#b45309; } .dark .ep-ev-warn { color:#fcd34d; }
.ep-ev-bad { color:#b91c1c; } .dark .ep-ev-bad { color:#fca5a5; }
.ep-ev-info { color:#1d4ed8; } .dark .ep-ev-info { color:#93c5fd; }
.ep-ev-mute { color:var(--ev-soft); }
.ep-ev-pill { display:inline-flex; align-items:center; gap:5px; height:24px; padding:0 9px; border-radius:999px; font-size:12px; font-weight:600; white-space:nowrap; }
.ep-ev-pill i { width:6px; height:6px; border-radius:999px; background:currentColor; }
.ep-ev-pill--ok { background:rgba(16,185,129,.12); color:#059669; } .dark .ep-ev-pill--ok { color:#34d399; }
.ep-ev-pill--warn { background:rgba(245,158,11,.14); color:#b45309; } .dark .ep-ev-pill--warn { color:#fcd34d; }
.ep-ev-pill--bad { background:rgba(239,68,68,.12); color:#b91c1c; } .dark .ep-ev-pill--bad { color:#fca5a5; }
.ep-ev-pill--info { background:rgba(59,130,246,.12); color:#1d4ed8; } .dark .ep-ev-pill--info { color:#93c5fd; }
.ep-ev-pill--mute { background:rgba(107,114,128,.14); color:var(--ev-soft); }
.ep-ev-bar { height:6px; border-radius:999px; background:var(--ev-fill); overflow:hidden; margin-top:8px; }
.ep-ev-bar > div { height:100%; border-radius:999px; }
.ep-ev-bar--ok > div { background:#10b981; } .ep-ev-bar--warn > div { background:#f59e0b; }
.ep-ev-bar--bad > div { background:#ef4444; } .ep-ev-bar--info > div { background:#3b82f6; }
.ep-ev-row { display:flex; align-items:center; justify-content:space-between; gap:12px; font-size:13px; color:var(--ev-soft); }
.ep-ev-foot { margin-top:14px; padding-top:12px; border-top:1px solid var(--ev-line); }
.ep-ev-label { font-size:12px; font-weight:600; letter-spacing:.04em; text-transform:uppercase; color:var(--ev-muted); margin:0 0 8px; }
.ep-ev-list > * + * { border-top:1px solid var(--ev-line); }
.ep-ev-list-i { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:10px 0; font-size:13px; }
.ep-ev-list-i:first-child { padding-top:0; } .ep-ev-list-i:last-child { padding-bottom:0; }
.ep-ev-empty { padding:28px 8px; text-align:center; font-size:13px; color:var(--ev-muted); }
.ep-ev-table { width:100%; font-size:13px; border-collapse:collapse; }
.ep-ev-table th { padding:9px 12px; text-align:left; font-size:12px; font-weight:600; color:var(--ev-muted); background:var(--ev-fill); white-space:nowrap; }
.ep-ev-table td { padding:9px 12px; border-top:1px solid var(--ev-line); color:var(--ev-text); }
.ep-ev-legend { display:flex; flex-wrap:wrap; align-items:center; gap:6px 16px; font-size:12px; color:var(--ev-soft); }
.ep-ev-legend span { display:inline-flex; align-items:center; gap:6px; }
.ep-ev-legend b { width:12px; height:12px; border-radius:4px; border:1px solid transparent; }
.ep-ev-chart { position:relative; }
</style>
