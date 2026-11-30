{{-- Aspect comun pentru paginile de configurare; totul sub .ep-cfg (clasa paginii), nimic global --}}
<style>
.ep-cfg{--c-text:#111827;--c-soft:#4b5563;--c-muted:#6b7280;--c-line:#e5e7eb;--c-card:#ffffff;--c-sub:#f9fafb;--c-ok-bg:rgba(16,185,129,.12);--c-ok:#047857;--c-warn-bg:rgba(245,158,11,.14);--c-warn:#b45309;--c-bad-bg:rgba(239,68,68,.10);--c-bad:#b91c1c;--c-mute-bg:#f3f4f6;--c-mute:#4b5563;--c-info-bg:rgba(59,130,246,.12);--c-info:#1d4ed8}
.dark .ep-cfg{--c-text:#e6e9ee;--c-soft:#aab3c0;--c-muted:#8b95a3;--c-line:#232a35;--c-card:#12171d;--c-sub:#171c23;--c-ok-bg:rgba(16,185,129,.12);--c-ok:#34d399;--c-warn-bg:rgba(245,158,11,.14);--c-warn:#fcd34d;--c-bad-bg:rgba(248,113,113,.12);--c-bad:#fca5a5;--c-mute-bg:#1d232c;--c-mute:#aab3c0;--c-info-bg:rgba(59,130,246,.14);--c-info:#93c5fd}
.ep-cfg .ep-card{background:var(--c-card);border:1px solid var(--c-line);border-radius:14px;padding:20px}
.ep-cfg .ep-card--tight{padding:14px 18px}
.ep-cfg .ep-card-title{margin:0;font-size:15px;font-weight:600;color:var(--c-text)}
.ep-cfg .ep-card-sub{margin:2px 0 0;font-size:13px;color:var(--c-muted)}
.ep-cfg .ep-row{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}
.ep-cfg .ep-row-l{display:flex;align-items:center;gap:14px;min-width:0}
.ep-cfg .ep-ico{width:44px;height:44px;border-radius:10px;background:var(--c-mute-bg);color:var(--c-muted);display:flex;align-items:center;justify-content:center;flex:none;overflow:hidden}
.ep-cfg .ep-ico img{width:100%;height:100%;object-fit:contain}
.ep-cfg .ep-ico svg{width:22px;height:22px}
.ep-cfg .ep-pills{display:flex;flex-wrap:wrap;align-items:center;gap:6px}
.ep-cfg .ep-pill{display:inline-flex;align-items:center;gap:5px;height:22px;padding:0 8px;border-radius:999px;font-size:12px;font-weight:500;line-height:1;white-space:nowrap}
.ep-cfg .ep-pill--ok{background:var(--c-ok-bg);color:var(--c-ok)}
.ep-cfg .ep-pill--warn{background:var(--c-warn-bg);color:var(--c-warn)}
.ep-cfg .ep-pill--bad{background:var(--c-bad-bg);color:var(--c-bad)}
.ep-cfg .ep-pill--mute{background:var(--c-mute-bg);color:var(--c-mute)}
.ep-cfg .ep-pill--info{background:var(--c-info-bg);color:var(--c-info)}
.ep-cfg .ep-dot{width:6px;height:6px;border-radius:999px;background:currentColor}
.ep-cfg .ep-btn{display:inline-flex;align-items:center;gap:6px;height:34px;padding:0 12px;border-radius:8px;border:1px solid var(--c-line);background:transparent;color:var(--c-text);font-size:13px;font-weight:500;cursor:pointer}
.ep-cfg .ep-btn:hover{background:var(--c-mute-bg)}
.ep-cfg .ep-btn svg{width:16px;height:16px}
.ep-cfg .ep-btn--link{border:0;height:auto;padding:0;color:var(--c-bad)}
.ep-cfg .ep-btn--link:hover{background:transparent;text-decoration:underline}
.ep-cfg .ep-sect{margin-top:18px;padding-top:16px;border-top:1px solid var(--c-line)}
.ep-cfg .ep-sect-h{margin:0 0 10px;font-size:13px;font-weight:600;color:var(--c-text)}
.ep-cfg .ep-fields{display:grid;grid-template-columns:1fr;gap:14px;padding:14px;border-radius:10px;background:var(--c-sub)}
@media(min-width:768px){.ep-cfg .ep-fields{grid-template-columns:1fr 1fr}}
.ep-cfg .ep-info{margin-top:8px;padding:10px 12px;border-radius:8px;background:var(--c-info-bg);color:var(--c-text);font-size:13px}
.ep-cfg .ep-help{margin-top:4px;font-size:12px;line-height:1.5;color:var(--c-muted)}
.ep-cfg .ep-grid{display:grid;grid-template-columns:1fr;gap:14px}
@media(min-width:768px){.ep-cfg .ep-grid--2{grid-template-columns:1fr 1fr}.ep-cfg .ep-grid--3{grid-template-columns:repeat(2,1fr)}}
@media(min-width:1024px){.ep-cfg .ep-grid--3{grid-template-columns:repeat(3,1fr)}}
.ep-cfg .ep-link{display:flex;align-items:center;gap:12px;padding:12px 14px;border:1px solid var(--c-line);border-radius:10px;color:var(--c-text);font-size:14px;font-weight:500;text-decoration:none}
.ep-cfg .ep-link:hover{background:var(--c-mute-bg)}
.ep-cfg .ep-link .ep-ico{width:36px;height:36px}
.ep-cfg .ep-link .ep-ico svg{width:18px;height:18px}
.ep-cfg .ep-empty{text-align:center;padding:40px 16px;color:var(--c-muted)}
.ep-cfg .ep-empty svg{width:40px;height:40px;margin:0 auto 8px;opacity:.6}
.ep-cfg .ep-err{margin:8px 0 0;font-size:13px;color:var(--c-bad)}
.ep-cfg .ep-foot{display:flex;align-items:center;justify-content:flex-end;gap:10px;margin-top:18px}
</style>
