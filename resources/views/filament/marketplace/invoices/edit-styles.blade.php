{{-- Organizer invoice edit page: cards, rows, items table. Scoped under .ep-inv. --}}
<style>
.ep-inv { --iv-text:#111827; --iv-soft:#4b5563; --iv-muted:#6b7280; --iv-line:#e5e7eb; --iv-row:#f3f4f6; --iv-card:#fff; --iv-sub:#f9fafb; display: flex; flex-direction: column; gap: 16px; color: var(--iv-text); font-size: 14px; }
.dark .ep-inv { --iv-text:#e6e9ee; --iv-soft:#aab3c0; --iv-muted:#8b95a3; --iv-line:#232a35; --iv-row:#1b212a; --iv-card:#12161c; --iv-sub:#0f1318; }
.ep-inv-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 16px; align-items: start; }
.ep-inv-card { background: var(--iv-card); border: 1px solid var(--iv-line); border-radius: 12px; overflow: hidden; min-width: 0; }
.ep-inv-card-h { display: flex; align-items: center; gap: 10px; padding: 14px 20px; border-bottom: 1px solid var(--iv-line); }
.ep-inv-card-h h2 { margin: 0; font-size: 15px; font-weight: 600; }
.ep-inv-card-b { padding: 8px 20px 12px; }
.ep-inv-push { margin-left: auto; }
.ep-inv-hint { font-size: 12px; color: var(--iv-muted); }
.ep-inv-row { display: flex; justify-content: space-between; gap: 12px; padding: 7px 0; font-size: 13px; border-top: 1px solid var(--iv-row); }
.ep-inv-row:first-child { border-top: 0; }
.ep-inv-row > span:first-child { color: var(--iv-muted); white-space: nowrap; }
.ep-inv-val { text-align: right; overflow-wrap: anywhere; }
.ep-inv-total { font-weight: 700; }
.ep-inv-total > span:first-child { color: var(--iv-text); }
.ep-inv-card a { color: #6366f1; font-weight: 600; text-decoration: none; }
.ep-inv-card a:hover { text-decoration: underline; }
.ep-inv-warn { color: #dc2626; font-weight: 600; font-size: 13px; }
.dark .ep-inv-warn { color: #fca5a5; }
.ep-inv-ok { color: #059669; }
.dark .ep-inv-ok { color: #34d399; }
.ep-inv-note { padding: 6px 0; font-size: 13px; line-height: 1.5; white-space: pre-wrap; overflow-wrap: anywhere; }
.ep-inv-scroll { overflow-x: auto; margin: 0 -20px; }
.ep-inv-tb { width: 100%; border-collapse: collapse; font-size: 13px; }
.ep-inv-tb th { text-align: left; font-size: 12px; font-weight: 500; color: var(--iv-muted); padding: 8px 14px; border-bottom: 1px solid var(--iv-line); white-space: nowrap; }
.ep-inv-tb td { padding: 10px 14px; border-bottom: 1px solid var(--iv-row); vertical-align: top; }
.ep-inv-tb th:first-child, .ep-inv-tb td:first-child { padding-left: 20px; }
.ep-inv-tb th:last-child, .ep-inv-tb td:last-child { padding-right: 20px; }
.ep-inv-tb .ep-inv-c { text-align: center; }
.ep-inv-tb .ep-inv-r { text-align: right; white-space: nowrap; }
.ep-inv-strong { font-weight: 600; }
.ep-inv-tb tr.ep-inv-sum td { font-weight: 700; border-top: 1px solid var(--iv-line); border-bottom: 0; background: var(--iv-sub); }
.ep-inv-tb tr:last-child td { border-bottom: 0; }
</style>
