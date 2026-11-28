{{-- Support ticket view page: cards, bubbles, reply bar, sidebar. Scoped under .ep-st. --}}
<style>
.ep-st { --st-text:#111827; --st-soft:#4b5563; --st-muted:#6b7280; --st-line:#e5e7eb; --st-row:#f3f4f6; --st-card:#fff; --st-sub:#f9fafb; --st-in:#eff6ff; --st-in-bd:#bfdbfe; --st-in-tx:#1e3a8a; --st-out:#f1f5f9; --st-note:#fffbeb; --st-note-bd:#fde68a; --st-note-tx:#92400e; --st-dot:#d1d5db; }
.dark .ep-st { --st-text:#e6e9ee; --st-soft:#aab3c0; --st-muted:#8b95a3; --st-line:#232a35; --st-row:#1b212a; --st-card:#12161c; --st-sub:#0f1318; --st-in:rgba(59,130,246,.14); --st-in-bd:rgba(59,130,246,.3); --st-in-tx:#bfdbfe; --st-out:#1b212a; --st-note:rgba(245,158,11,.10); --st-note-bd:rgba(245,158,11,.3); --st-note-tx:#fcd34d; --st-dot:#3a4453; }
.ep-st { color: var(--st-text); }
.ep-st-cols { display: flex; flex-wrap: wrap; gap: 20px; align-items: flex-start; }
.ep-st-main { flex: 999 1 640px; min-width: 0; display: flex; flex-direction: column; gap: 16px; }
.ep-st-side { flex: 1 1 300px; max-width: 360px; min-width: 0; display: flex; flex-direction: column; gap: 16px; }
.ep-st-card { background: var(--st-card); border: 1px solid var(--st-line); border-radius: 12px; overflow: hidden; }
.ep-st-card-h { display: flex; align-items: center; gap: 10px; padding: 14px 20px; border-bottom: 1px solid var(--st-line); }
.ep-st-card-h h2 { margin: 0; font-size: 15px; font-weight: 600; flex: 1; }
.ep-st-card-b { padding: 18px 20px; }
.ep-st-card-b.ep-st-tight { padding-top: 6px; padding-bottom: 6px; }
.ep-st-hint { font-size: 12px; color: var(--st-muted); line-height: 1.45; }
.ep-st-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
.ep-st-link { color: var(--primary-600); overflow-wrap: anywhere; } .dark .ep-st-link { color: var(--primary-400); }
.ep-st-link:hover { text-decoration: underline; }
.ep-st-meta { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px 20px; }
.ep-st-meta .k { font-size: 12px; color: var(--st-muted); }
.ep-st-meta .v { font-size: 14px; font-weight: 500; margin-top: 2px; overflow-wrap: anywhere; }
.ep-st-row { display: flex; justify-content: space-between; gap: 12px; padding: 7px 0; font-size: 13px; border-top: 1px solid var(--st-row); }
.ep-st-row:first-child { border-top: 0; }
.ep-st-row > :first-child { color: var(--st-muted); flex: none; }
.ep-st-row > :last-child { text-align: right; min-width: 0; overflow-wrap: anywhere; }
.ep-st-row.is-ev > :first-child { color: inherit; flex: 1; min-width: 0; text-align: left; }
.ep-st-thread { display: flex; flex-direction: column; gap: 12px; }
.ep-st-msg { display: flex; flex-direction: column; max-width: 74%; min-width: 0; }
.ep-st-msg.is-staff { align-self: flex-start; align-items: flex-start; }
.ep-st-msg.is-opener { align-self: flex-end; align-items: flex-end; }
.ep-st-bubble { padding: 10px 14px; border-radius: 12px; font-size: 13.5px; min-width: 0; max-width: 100%; }
.is-opener .ep-st-bubble { background: var(--st-out); border-radius: 12px 12px 4px 12px; }
.is-staff .ep-st-bubble { background: var(--st-in); border: 1px solid var(--st-in-bd); color: var(--st-in-tx); border-radius: 12px 12px 12px 4px; }
.is-note .ep-st-bubble { background: var(--st-note); border: 1px solid var(--st-note-bd); color: inherit; }
.ep-st-who { font-size: 12px; color: var(--st-muted); line-height: 1.45; }
.is-staff .ep-st-who { color: inherit; opacity: .8; }
.is-note .ep-st-who { color: var(--st-note-tx); opacity: 1; }
.ep-st-body { margin-top: 4px; white-space: pre-wrap; overflow-wrap: anywhere; }
.ep-st-files { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
.ep-st-file { display: inline-flex; align-items: center; gap: 5px; height: 24px; padding: 0 9px; border-radius: 999px; background: rgba(107,114,128,.16); color: inherit; font-size: 12px; font-weight: 600; }
.ep-st-file svg { width: 12px; height: 12px; }
.ep-st-event { align-self: center; display: inline-flex; align-items: center; gap: 6px; max-width: 100%; padding: 4px 12px; border-radius: 999px; background: rgba(107,114,128,.14); color: var(--st-soft); font-size: 12px; font-weight: 600; }
.ep-st-event svg { width: 14px; height: 14px; flex: none; }
.ep-st-event span { opacity: .8; font-weight: 400; }
.ep-st-bar { display: flex; gap: 10px; align-items: center; padding: 12px 20px; border-top: 1px solid var(--st-line); }
.ep-st-input { flex: 1; min-width: 0; height: 36px; border-radius: 8px; border: 1px solid var(--st-line); background: var(--st-sub); color: var(--st-muted); padding: 0 10px; font-size: 13px; text-align: left; cursor: text; }
.ep-st-input:hover { border-color: var(--primary-500); }
.ep-st-empty { padding: 18px 0; text-align: center; font-size: 13px; color: var(--st-muted); }
.ep-st-assignee { display: flex; align-items: center; gap: 10px; }
.ep-st-avatar { width: 36px; height: 36px; border-radius: 999px; background: var(--st-in); color: var(--st-in-tx); display: flex; align-items: center; justify-content: center; font-size: 14px; font-weight: 700; flex: none; }
.ep-st-fold > summary { list-style: none; cursor: pointer; border-bottom: 0; }
.ep-st-fold > summary::-webkit-details-marker { display: none; }
.ep-st-fold > summary::after { content: "\25B8"; color: var(--st-muted); }
.ep-st-fold[open] > summary::after { content: "\25BE"; }
.ep-st-fold[open] > summary { border-bottom: 1px solid var(--st-line); }
.ep-st-ctx { display: flex; flex-direction: column; gap: 8px; font-size: 12px; }
.ep-st-ctx dt { color: var(--st-muted); }
.ep-st-ctx dd { margin: 0; overflow-wrap: anywhere; }
</style>
