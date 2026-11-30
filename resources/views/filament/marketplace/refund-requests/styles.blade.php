{{-- Refund request view page: cards and rows. Scoped under .ep-rf. --}}
<style>
.ep-rf { --rf-text:#111827; --rf-soft:#4b5563; --rf-muted:#6b7280; --rf-line:#e5e7eb; --rf-row:#f3f4f6; --rf-card:#fff; color: var(--rf-text); }
.dark .ep-rf { --rf-text:#e6e9ee; --rf-soft:#aab3c0; --rf-muted:#8b95a3; --rf-line:#232a35; --rf-row:#1b212a; --rf-card:#12161c; }
.ep-rf-cols { display: flex; flex-wrap: wrap; gap: 20px; align-items: flex-start; }
.ep-rf-main { flex: 999 1 560px; min-width: 0; display: flex; flex-direction: column; gap: 16px; }
.ep-rf-side { flex: 1 1 300px; max-width: 380px; min-width: 0; display: flex; flex-direction: column; gap: 16px; }
.ep-rf-card { background: var(--rf-card); border: 1px solid var(--rf-line); border-radius: 12px; overflow: hidden; }
.ep-rf-card-h { display: flex; align-items: center; gap: 10px; padding: 14px 20px; }
.ep-rf-card-h h2 { margin: 0; font-size: 15px; font-weight: 600; }
.ep-rf-card > .ep-rf-card-h + * { border-top: 1px solid var(--rf-line); }
.ep-rf-card-b { padding: 18px 20px; display: flex; flex-direction: column; gap: 10px; }
.ep-rf-card-b.ep-rf-tight { padding-top: 6px; padding-bottom: 6px; gap: 0; }
.ep-rf-push { margin-left: auto; }
.ep-rf-hint { font-size: 12px; color: var(--rf-muted); line-height: 1.45; }
.ep-rf-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 13px; }
.ep-rf-row { display: flex; justify-content: space-between; gap: 10px; padding: 7px 0; font-size: 13px; border-top: 1px solid var(--rf-row); }
.ep-rf-row:first-child { border-top: 0; }
.ep-rf-row > span:first-child { color: var(--rf-muted); }
.ep-rf-val { text-align: right; overflow-wrap: anywhere; }
.ep-rf-val a { color: #6366f1; font-weight: 600; text-decoration: none; }
.ep-rf-val a:hover { text-decoration: underline; }
.ep-rf-total { font-weight: 700; }
.ep-rf-total > span:first-child { color: var(--rf-text); }
.ep-rf-notes { font-size: 13px; line-height: 1.5; white-space: pre-wrap; overflow-wrap: anywhere; }
.ep-rf-pill { display: inline-flex; align-items: center; height: 24px; padding: 0 9px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
.ep-rf-pill--ok { background: rgba(16,185,129,.12); color: #059669; } .dark .ep-rf-pill--ok { color: #34d399; }
.ep-rf-pill--warn { background: rgba(245,158,11,.14); color: #b45309; } .dark .ep-rf-pill--warn { color: #fcd34d; }
.ep-rf-pill--bad { background: rgba(239,68,68,.12); color: #b91c1c; } .dark .ep-rf-pill--bad { color: #fca5a5; }
.ep-rf-pill--mute { background: rgba(107,114,128,.14); color: var(--rf-soft); }
.ep-rf-fold > summary { list-style: none; cursor: pointer; }
.ep-rf-fold > summary::-webkit-details-marker { display: none; }
.ep-rf-fold > summary > h2 { flex: 1; }
.ep-rf-fold > summary::after { content: "\25B8"; color: var(--rf-muted); }
.ep-rf-fold[open] > summary::after { content: "\25BE"; }
.ep-rf-fold[open] > summary { border-bottom: 1px solid var(--rf-line); }
</style>
