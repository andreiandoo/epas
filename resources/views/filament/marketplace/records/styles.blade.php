{{-- Header + cards for redesigned edit / view pages (HasRecordChrome); everything under .ep-rec --}}
<style>
.ep-rec { --rec-text:#111827; --rec-soft:#4b5563; --rec-muted:#6b7280; --rec-sep:#d1d5db; --rec-line:#e5e7eb; }
.dark .ep-rec { --rec-text:#e6e9ee; --rec-soft:#aab3c0; --rec-muted:#8b95a3; --rec-sep:#4b5563; --rec-line:#232a35; }
/* title left, actions right (beats the global column header of edit/view pages) */
.ep-rec .fi-header { flex-direction:row !important; flex-wrap:wrap; align-items:center !important; justify-content:space-between; gap:12px 16px; }
.ep-rec .fi-header-heading { font-size:26px; line-height:1.25; font-weight:700; letter-spacing:-.01em; }
.ep-rec .fi-header-subheading { margin-top:6px; max-width:none; }
.ep-rec .fi-header-actions-ctn { margin-inline-start:auto; justify-content:flex-end; }
.ep-rec .fi-header-actions-ctn .fi-ac { justify-content:flex-end; }
.ep-rec .fi-header-actions-ctn .fi-btn { height:34px; border-radius:8px; font-size:13px; }
.ep-rec-pill { display:inline-flex; align-items:center; gap:5px; height:24px; padding:0 9px; margin-left:8px; border-radius:999px; font-size:12px; font-weight:600; letter-spacing:0; vertical-align:middle; }
.ep-rec-pill i { width:6px; height:6px; border-radius:999px; background:currentColor; }
.ep-rec-pill--ok { background:rgba(16,185,129,.12); color:#059669; } .dark .ep-rec-pill--ok { color:#34d399; }
.ep-rec-pill--warn { background:rgba(245,158,11,.14); color:#b45309; } .dark .ep-rec-pill--warn { color:#fcd34d; }
.ep-rec-pill--bad { background:rgba(239,68,68,.12); color:#b91c1c; } .dark .ep-rec-pill--bad { color:#fca5a5; }
.ep-rec-pill--info { background:rgba(59,130,246,.12); color:#1d4ed8; } .dark .ep-rec-pill--info { color:#93c5fd; }
.ep-rec-pill--mute { background:rgba(107,114,128,.14); color:var(--rec-soft); }
.ep-rec-meta { font-size:13px; font-weight:400; color:var(--rec-soft); }
.ep-rec-meta a { color:inherit; text-decoration:underline; text-decoration-color:var(--rec-sep); }
.ep-rec-sep { color:var(--rec-sep); margin:0 2px; }
.ep-rec-code { font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-size:.92em; }
/* form cards */
.ep-rec .fi-section { border-radius:12px; }
.ep-rec .fi-section-header-heading { font-size:15px; font-weight:600; }
.ep-rec .fi-section-header-description { font-size:13px; }
</style>
