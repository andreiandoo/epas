{{-- Service order view page: cards, rows, pixel table, tiles. Scoped under .ep-so (and the header number). --}}
<style>
.ep-so, .fi-header { --so-text:#111827; --so-soft:#4b5563; --so-muted:#6b7280; --so-line:#e5e7eb; --so-row:#f3f4f6; --so-card:#fff; --so-sub:#f9fafb; --so-dot:#d1d5db; }
.dark .ep-so, .dark .fi-header { --so-text:#e6e9ee; --so-soft:#aab3c0; --so-muted:#8b95a3; --so-line:#232a35; --so-row:#1b212a; --so-card:#12161c; --so-sub:#0f1318; --so-dot:#3a4453; }
.ep-so-no { margin-left: 4px; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 13px; font-weight: 500; color: var(--so-muted); vertical-align: middle; }
.ep-so { color: var(--so-text); }
.ep-so-cols { display: flex; flex-wrap: wrap; gap: 20px; align-items: flex-start; }
.ep-so-main { flex: 999 1 640px; min-width: 0; display: flex; flex-direction: column; gap: 16px; }
.ep-so-side { flex: 1 1 300px; max-width: 360px; min-width: 0; display: flex; flex-direction: column; gap: 16px; }
.ep-so-card { background: var(--so-card); border: 1px solid var(--so-line); border-radius: 12px; overflow: hidden; }
.ep-so-card-h { display: flex; align-items: center; gap: 10px; padding: 14px 20px; }
.ep-so-card-h h2 { margin: 0; font-size: 15px; font-weight: 600; }
.ep-so-card > .ep-so-card-h + * { border-top: 1px solid var(--so-line); }
.ep-so-card-b { padding: 18px 20px; display: flex; flex-direction: column; gap: 10px; }
.ep-so-card-b.ep-so-tight { padding-top: 6px; padding-bottom: 6px; gap: 0; }
.ep-so-push { margin-left: auto; }
.ep-so-hint { font-size: 12px; color: var(--so-muted); line-height: 1.45; }
.ep-so-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 13px; }
.ep-so-row { display: flex; justify-content: space-between; gap: 10px; padding: 7px 0; font-size: 13px; border-top: 1px solid var(--so-row); }
.ep-so-row:first-child { border-top: 0; }
.ep-so-row > span:first-child { color: var(--so-muted); }
.ep-so-val { text-align: right; overflow-wrap: anywhere; }
.ep-so-total { font-weight: 700; }
.ep-so-total > span:first-child { color: var(--so-text); }
.ep-so-pill { display: inline-flex; align-items: center; height: 24px; padding: 0 9px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
.ep-so-pill--ok { background: rgba(16,185,129,.12); color: #059669; } .dark .ep-so-pill--ok { color: #34d399; }
.ep-so-pill--warn { background: rgba(245,158,11,.14); color: #b45309; } .dark .ep-so-pill--warn { color: #fcd34d; }
.ep-so-pill--bad { background: rgba(239,68,68,.12); color: #b91c1c; } .dark .ep-so-pill--bad { color: #fca5a5; }
.ep-so-pill--info { background: rgba(59,130,246,.12); color: #1d4ed8; } .dark .ep-so-pill--info { color: #93c5fd; }
.ep-so-pill--mute { background: rgba(107,114,128,.14); color: var(--so-soft); }
.ep-so-scroll { overflow-x: auto; }
.ep-so-tb { width: 100%; border-collapse: collapse; font-size: 13px; }
.ep-so-tb th { text-align: left; font-size: 12px; font-weight: 500; color: var(--so-muted); padding: 10px 14px; border-bottom: 1px solid var(--so-line); }
.ep-so-tb td { padding: 11px 14px; border-bottom: 1px solid var(--so-row); vertical-align: middle; }
.ep-so-tb tr:last-child td { border-bottom: 0; }
.ep-so-tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; }
.ep-so-tile { border: 1px solid var(--so-line); border-radius: 10px; padding: 12px 14px; }
.ep-so-k { font-size: 12px; color: var(--so-muted); }
.ep-so-v { font-size: 17px; font-weight: 700; margin-top: 4px; }
.ep-so-fold > summary { list-style: none; cursor: pointer; }
.ep-so-fold > summary::-webkit-details-marker { display: none; }
.ep-so-fold > summary > h2 { flex: 1; }
.ep-so-fold > summary::after { content: "\25B8"; color: var(--so-muted); }
.ep-so-fold[open] > summary::after { content: "\25BE"; }
.ep-so-fold[open] > summary { border-bottom: 1px solid var(--so-line); }
.ep-so-pre { margin: 0; padding: 12px 14px; border-radius: 8px; background: var(--so-sub); border: 1px solid var(--so-line); font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; line-height: 1.5; white-space: pre-wrap; overflow-wrap: anywhere; max-height: 420px; overflow: auto; }
.ep-so-notes { font-size: 13px; line-height: 1.5; white-space: pre-wrap; overflow-wrap: anywhere; }
.ep-so-hist { padding: 10px 20px 14px; font-size: 13px; }
.ep-so-ev { display: flex; gap: 10px; padding: 6px 0; }
.ep-so-dot { width: 8px; height: 8px; border-radius: 999px; background: var(--so-dot); margin-top: 5px; flex: none; }
.ep-so-dot--on { background: #10b981; }
</style>
