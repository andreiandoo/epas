{{-- Stil comun pentru paginile: parteneri, resetare parole, log activitate, documentatie, manual. Doar sub .ep-c6. --}}
<style>
.ep-c6{--c-text:#111827;--c-soft:#4b5563;--c-muted:#6b7280;--c-line:#e5e7eb;--c-card:#fff;--c-hover:#f3f4f6;--c-chip:#f3f4f6;
--c-ok:#059669;--c-ok-bg:rgba(16,185,129,.12);--c-warn:#b45309;--c-warn-bg:rgba(245,158,11,.14);--c-bad:#b91c1c;--c-bad-bg:rgba(239,68,68,.12);--c-info:#1d4ed8;--c-info-bg:rgba(59,130,246,.12);--c-mute:#4b5563;--c-mute-bg:rgba(107,114,128,.14)}
.dark .ep-c6{--c-text:#e6e9ee;--c-soft:#aab3c0;--c-muted:#8b95a3;--c-line:#232a35;--c-card:#12161c;--c-hover:#1a2029;--c-chip:#1a2029;
--c-ok:#34d399;--c-warn:#fcd34d;--c-bad:#fca5a5;--c-info:#93c5fd;--c-mute:#aab3c0}
.ep-c6 .c6-card{background:var(--c-card);border:1px solid var(--c-line);border-radius:12px}
.ep-c6 .c6-num{font-variant-numeric:tabular-nums}
.ep-c6 .c6-pill{display:inline-flex;align-items:center;gap:5px;height:22px;padding:0 8px;border-radius:999px;font-size:12px;font-weight:500;line-height:1;white-space:nowrap}
.ep-c6 .c6-pill i{width:6px;height:6px;border-radius:999px;background:currentColor}
.ep-c6 .c6-pill--ok{background:var(--c-ok-bg);color:var(--c-ok)}
.ep-c6 .c6-pill--warn{background:var(--c-warn-bg);color:var(--c-warn)}
.ep-c6 .c6-pill--bad{background:var(--c-bad-bg);color:var(--c-bad)}
.ep-c6 .c6-pill--info{background:var(--c-info-bg);color:var(--c-info)}
.ep-c6 .c6-pill--mute{background:var(--c-mute-bg);color:var(--c-mute)}
.ep-c6 .c6-sub{margin-top:2px;font-size:12px;color:var(--c-muted)}
.ep-c6 .c6-hint{display:flex;flex-wrap:wrap;align-items:center;gap:6px 10px;margin-bottom:16px;font-size:13px;color:var(--c-soft)}
.ep-c6 .c6-hint svg{width:16px;height:16px;flex:none;color:var(--c-muted)}
.ep-c6 .c6-hint-sep{color:var(--c-muted)}
/* lista de randuri in card */
.ep-c6 .c6-list{list-style:none;margin:0;padding:0}
.ep-c6 .c6-row{display:flex;align-items:center;gap:14px;padding:12px 18px;border-top:1px solid var(--c-line)}
.ep-c6 .c6-row:first-child{border-top:0}
.ep-c6 .c6-row:hover{background:var(--c-hover)}
.ep-c6 .c6-av{display:flex;align-items:center;justify-content:center;width:34px;height:34px;flex:none;border-radius:999px;background:var(--c-chip);color:var(--c-muted)}
.ep-c6 .c6-av svg{width:16px;height:16px}
.ep-c6 .c6-main{min-width:0;flex:1}
.ep-c6 .c6-title{font-size:14px;font-weight:500;color:var(--c-text)}
.ep-c6 .c6-end{flex:none;font-size:12px;color:var(--c-muted);text-align:right}
.ep-c6 .c6-clip{overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
.ep-c6 .c6-h2{display:flex;align-items:baseline;gap:8px;margin:0 0 10px;font-size:15px;font-weight:600;color:var(--c-text)}
.ep-c6 .c6-h2 span{font-size:13px;font-weight:400;color:var(--c-muted)}
.ep-c6 .c6-empty{padding:48px 16px;text-align:center}
.ep-c6 .c6-empty svg{width:40px;height:40px;margin:0 auto;color:var(--c-muted);opacity:.7}
.ep-c6 .c6-empty h3{margin:10px 0 0;font-size:14px;font-weight:600;color:var(--c-text)}
.ep-c6 .c6-empty p{margin:4px 0 0;font-size:13px;color:var(--c-muted)}
/* grila de carduri */
.ep-c6 .c6-grid{display:grid;gap:14px;grid-template-columns:repeat(auto-fill,minmax(280px,1fr))}
.ep-c6 .c6-tile{padding:16px}
.ep-c6 .c6-tile .c6-title{margin-bottom:4px}
/* campanii: cifre, bara de progres */
.ep-c6 .c6-seg{display:grid;gap:14px;grid-template-columns:repeat(auto-fit,minmax(320px,1fr))}
.ep-c6 .c6-seg-card{padding:18px}
.ep-c6 .c6-seg-head{display:flex;align-items:flex-start;gap:12px}
.ep-c6 .c6-seg-head .c6-av{width:38px;height:38px;border-radius:10px}
.ep-c6 .c6-seg-head .c6-av svg{width:18px;height:18px}
.ep-c6 .c6-seg-count{margin-inline-start:auto;font-size:22px;font-weight:700;line-height:1.1;color:var(--c-text);text-align:right}
.ep-c6 .c6-seg-count small{display:block;font-size:12px;font-weight:400;color:var(--c-muted)}
.ep-c6 .c6-kv{display:flex;justify-content:space-between;gap:12px;padding:6px 0;font-size:13px;color:var(--c-soft)}
.ep-c6 .c6-kv strong{font-weight:600;color:var(--c-text)}
.ep-c6 .c6-kv--bad,.ep-c6 .c6-kv--bad strong{color:var(--c-bad)}
.ep-c6 .c6-bar{height:6px;margin-top:8px;overflow:hidden;border-radius:999px;background:var(--c-mute-bg)}
.ep-c6 .c6-bar>div{height:100%;border-radius:999px;background:var(--c-info);transition:width .5s}
.ep-c6 .c6-bar--ok>div{background:var(--c-ok)}
.ep-c6 .c6-bar--warn>div{background:var(--c-warn)}
.ep-c6 .c6-bar--bad>div{background:var(--c-bad)}
.ep-c6 .c6-foot{margin-top:6px;font-size:12px;color:var(--c-muted)}
.ep-c6 .c6-code{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:.92em}
.ep-c6 a.c6-link{color:var(--c-info);text-decoration:none}
.ep-c6 a.c6-link:hover{text-decoration:underline}
/* manual */
.ep-c6 .c6-mod{display:block;padding:16px;text-decoration:none;transition:border-color .15s,background .15s}
.ep-c6 .c6-mod:hover{background:var(--c-hover);border-color:var(--c-muted)}
.ep-c6 .c6-mod .c6-av{width:38px;height:38px;border-radius:10px;background:var(--c-info-bg);color:var(--c-info)}
.ep-c6 .c6-mod .c6-av svg{width:18px;height:18px}
.ep-c6 .c6-mod-go{display:inline-flex;align-items:center;gap:4px;margin-top:10px;font-size:12px;font-weight:500;color:var(--c-info)}
.ep-c6 .c6-mod-go svg{width:12px;height:12px}
.ep-c6 .c6-seg-sw{display:inline-flex;gap:2px;padding:3px;border-radius:9px;background:var(--c-chip)}
.ep-c6 .c6-seg-sw button{height:28px;padding:0 12px;border-radius:7px;font-size:12px;font-weight:500;color:var(--c-muted)}
.ep-c6 .c6-seg-sw button:hover{color:var(--c-text)}
.ep-c6 .c6-seg-sw button.is-on{background:var(--c-card);color:var(--c-text);box-shadow:0 1px 2px rgba(0,0,0,.12)}
.ep-c6 .c6-top{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px 16px;margin-bottom:16px}
.ep-c6 .c6-top p{margin:0;font-size:13px;color:var(--c-soft)}
</style>
