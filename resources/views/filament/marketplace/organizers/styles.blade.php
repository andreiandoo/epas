{{-- Organizer view + edit pages (HasOrganizerChrome): KPI strip, pill tabs, cards, lists; everything under .ep-org-page --}}
<style>
.ep-org-page { --org-card:#fff; --org-sub:#f9fafb; --org-act:#eef0f3; --org-hover:#f3f4f6; --org-ok:#059669; --org-warn:#b45309; --org-bad:#b91c1c; --org-info:#1d4ed8; --org-link:#2563eb; }
.dark .ep-org-page { --org-card:#12161c; --org-sub:#0f1318; --org-act:#1b212a; --org-hover:#171c23; --org-ok:#34d399; --org-warn:#fcd34d; --org-bad:#fca5a5; --org-info:#93c5fd; --org-link:#7cb4ff; }

/* header: avatar + name + pills; login-as as a quiet button */
.ep-org-page .ep-org-av { display:inline-flex; align-items:center; justify-content:center; width:40px; height:40px; margin-right:12px; border-radius:10px; background:var(--org-act); color:var(--rec-soft); font-size:15px; font-weight:700; letter-spacing:0; vertical-align:middle; }
.ep-org-page .fi-header-actions-ctn .fi-btn.ep-org-ghost { background:transparent !important; box-shadow:none !important; --tw-ring-shadow:0 0 #0000; }
.ep-org-page .fi-header-actions-ctn .fi-btn.ep-org-ghost:hover { background:var(--org-hover) !important; }
/* the warning button's own text color is meant for an amber fill, unreadable on a transparent one */
.ep-org-page .fi-header-actions-ctn .fi-btn.ep-org-ghost { --text:#b45309 !important; --dark-text:#fbbf24 !important; border:1px solid rgba(217,119,6,.45) !important; }
.dark .ep-org-page .fi-header-actions-ctn .fi-btn.ep-org-ghost { border-color:rgba(251,191,36,.4) !important; }
.ep-org-page .fi-header-actions-ctn { gap:8px; flex-wrap:wrap; }

/* KPI strip above the tabs */
.ep-org-page .ep-org-kpi-ph, .ep-org-page .ep-org-kpi-ph .fi-fo-field, .ep-org-page .ep-org-kpi-ph .fi-fo-field-content-col, .ep-org-page .ep-org-kpi-ph .fi-fo-field-content { display:block; padding:0; margin:0; }
.ep-org-kpi { display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:1px; overflow:hidden; border:1px solid var(--rec-line); border-radius:12px; background:var(--rec-line); }
.ep-org-kpi-c { padding:14px 18px; background:var(--org-card); min-width:0; }
.ep-org-kpi-k { font-size:12px; color:var(--rec-muted); }
.ep-org-kpi-v { margin-top:4px; font-size:20px; font-weight:700; color:var(--rec-text); line-height:1.25; font-variant-numeric:tabular-nums; overflow-wrap:anywhere; }
.ep-org-kpi-h { margin-top:2px; font-size:12px; color:var(--rec-muted); }

/* tone helpers (tiles, tables, KPI) */
.ep-org-page .ep-org-tone--ok { color:var(--org-ok); }
.ep-org-page .ep-org-tone--warn { color:var(--org-warn); }
.ep-org-page .ep-org-tone--bad { color:var(--org-bad); }
.ep-org-page .ep-org-tone--info { color:var(--org-info); }

/* tabs as pills (beats the global sticky dark nav and the dark-mode tab rules) */
.ep-org-page .fi-sc-tabs { background:transparent !important; box-shadow:none !important; border:0 !important; --tw-ring-shadow:0 0 #0000; border-radius:0; overflow:visible; }
.ep-org-page .fi-sc-tabs > nav.fi-tabs { position:static !important; display:flex; flex-wrap:wrap; gap:4px !important; margin:0 0 16px !important; padding:0 !important; background:transparent !important; border:0 !important; box-shadow:none !important; border-radius:0 !important; overflow:visible; }
.ep-org-page .fi-sc-tabs > nav.fi-tabs button.fi-tabs-item { display:inline-flex; align-items:center; gap:7px; height:34px; padding:0 12px !important; border-radius:8px !important; background:transparent; color:var(--rec-soft); font-size:13px; font-weight:500; }
.ep-org-page .fi-sc-tabs > nav.fi-tabs button.fi-tabs-item:hover { background:var(--org-hover); color:var(--rec-text); }
.ep-org-page .fi-sc-tabs > nav.fi-tabs button.fi-tabs-item.fi-active { background:var(--org-act); color:var(--rec-text); }
.ep-org-page .fi-sc-tabs > nav.fi-tabs button.fi-tabs-item .fi-icon { display:none; }
.ep-org-page .fi-sc-tabs > nav.fi-tabs button.fi-tabs-item .fi-badge { min-width:0; padding:1px 6px; font-size:11px; font-weight:600; border-radius:999px; }
.ep-org-page .fi-sc-tabs-tab { padding:0 !important; }
.ep-org-page .fi-sc-tabs-tab > .fi-sc.fi-sc-has-gap { gap:16px !important; }

/* cards: rounded, normal header (the global rules square them and paint the header dark) */
.ep-org-page .fi-sc-tabs .fi-section, .ep-org-page .fi-section { border-radius:12px !important; }
.ep-org-page .fi-sc-tabs .fi-section-header, .ep-org-page .fi-sc-tabs .fi-section-header-ctn, .dark .ep-org-page .fi-sc-tabs .fi-section-header { background:transparent !important; border-radius:0 !important; }
.ep-org-page .fi-sc-tabs .fi-section-header-ctn h3, .ep-org-page .fi-sc-tabs .fi-section-header-ctn p { color:inherit !important; }
.ep-org-page .fi-section-header-heading { font-size:15px; font-weight:600; }
.ep-org-page .fi-section-header-description { font-size:12.5px; }
.ep-org-page .ep-events-list-section .fi-section-content, .ep-org-page .ep-events-list-section .fi-section-content-ctn { padding:0; }
.ep-org-page .ep-events-list-section .fi-fo-placeholder, .ep-org-page .ep-events-list-placeholder { padding:0; margin:0; }

/* sidebar "Informatii" rows */
.ep-org-rows { display:flex; flex-direction:column; }
.ep-org-row { display:flex; justify-content:space-between; gap:10px; padding:7px 0; font-size:13px; color:var(--rec-text); border-top:1px solid var(--rec-line); }
.ep-org-row:first-child { border-top:0; }
.ep-org-row > span:first-child { color:var(--rec-muted); }

/* bank accounts: one list, collapsed rows */
.ep-org-page .bank-accounts-repeater .fi-fo-repeater-item { border-radius:10px; }
.ep-org-page .bank-accounts-repeater .fi-fo-repeater-item-content > .fi-sc.fi-sc-has-gap { gap:12px !important; column-gap:12px !important; }
.ep-org-acc { display:inline-flex; align-items:center; gap:12px; flex-wrap:wrap; }
.ep-org-acc b { font-weight:600; }
.ep-org-acc-iban { font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-size:12px; font-weight:400; color:var(--rec-muted); }
.ep-org-acc .ep-rec-pill { margin-left:0; }

/* contract card */
.ep-org-btn { display:inline-flex; align-items:center; gap:6px; height:34px; padding:0 12px; border-radius:8px; border:1px solid var(--rec-line); background:var(--org-card); color:var(--rec-text); font-size:13px; font-weight:500; text-decoration:none; white-space:nowrap; }
.ep-org-btn:hover { background:var(--org-hover); }
.ep-org-btn--sm { height:30px; }
.ep-org-note { margin-left:10px; font-size:12px; font-weight:600; }
.ep-org-note--ok { color:var(--org-ok); }
.ep-org-note--warn { color:var(--org-warn); }

/* lists inside placeholders: tables, tiles, messages, team */
.ep-org-muted { color:var(--rec-muted); font-size:12px; }
.ep-org-link { color:var(--org-link); font-weight:600; text-decoration:none; }
.ep-org-link:hover { text-decoration:underline; }
.ep-org-sub { margin-top:2px; font-size:12px; color:var(--rec-muted); }
.ep-org-r { text-align:right !important; white-space:nowrap; font-variant-numeric:tabular-nums; }
.ep-org-card { border:1px solid var(--rec-line); border-radius:12px; background:var(--org-card); overflow:hidden; }
.ep-org-tbwrap { overflow-x:auto; width:100%; }
.ep-org-tb { width:100%; border-collapse:collapse; font-size:13px; color:var(--rec-text); }
.ep-org-tb th { padding:10px 14px; text-align:left; font-size:12px; font-weight:500; color:var(--rec-muted); border-bottom:1px solid var(--rec-line); }
.ep-org-tb td { display:table-cell; padding:11px 14px; border-bottom:1px solid var(--rec-line); vertical-align:middle; }
.ep-org-tb tr:last-child td { border-bottom:0; }
.ep-org-tb .ep-rec-pill { margin-left:0; }
.ep-org-tb-total td { font-weight:700; background:var(--org-sub); }
.ep-org-tiles { display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:12px; }
.ep-org-tile { border:1px solid var(--rec-line); border-radius:10px; padding:12px 14px; }
.ep-org-tile-k { font-size:12px; color:var(--rec-muted); }
.ep-org-tile-v { margin-top:4px; font-size:17px; font-weight:700; color:var(--rec-text); font-variant-numeric:tabular-nums; }
.ep-org-empty { padding:32px 16px; text-align:center; font-size:13px; color:var(--rec-muted); }
.ep-org-empty-t { margin:0 0 4px; font-size:15px; color:var(--rec-soft); }
.ep-org-msg { padding:14px 20px; border-bottom:1px solid var(--rec-line); }
.ep-org-msg:last-child { border-bottom:0; }
.ep-org-msg.is-unread { background:rgba(59,130,246,.07); }
.ep-org-msg-h { display:flex; flex-wrap:wrap; align-items:center; gap:4px 10px; }
.ep-org-msg-h b { font-size:14px; color:var(--rec-text); }
.ep-org-msg-r { margin-left:auto; display:inline-flex; align-items:center; gap:10px; }
.ep-org-msg-r .ep-rec-pill { margin-left:0; }
.ep-org-msg-b { margin:6px 0 10px; font-size:13px; color:var(--rec-soft); white-space:pre-wrap; }
</style>
