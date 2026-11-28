{{-- CSS pentru formularul artistului; totul sub .ep-artist-form / .ep-rec --}}
<div class="ep-art-style" aria-hidden="true">
<style>
.fi-grid-col:has(> .ep-art-style){display:none}

/* antet: avatar rotund langa titlu */
.ep-rec .fi-header-heading{display:flex;flex-wrap:wrap;align-items:center;gap:8px 0}
.ep-rec .ep-art-av{display:inline-flex;align-items:center;justify-content:center;flex:none;width:44px;height:44px;margin-inline-end:12px;border-radius:999px;overflow:hidden;background:#e5e7eb;color:#4b5563;font-size:15px;font-weight:600;letter-spacing:0;vertical-align:middle}
.dark .ep-rec .ep-art-av{background:#1d232c;color:#aab3c0}
.ep-rec .ep-art-av img{width:100%;height:100%;object-fit:cover;display:block}

.ep-artist-form{--ep-text:#111827;--ep-soft:#4b5563;--ep-muted:#6b7280;--ep-line:#e5e7eb;--ep-hover:#f3f4f6;--ep-on:#eef0f3;--ep-ok:#10b981;--ep-ring:#9ca3af;--ep-chip-bd:#3b82f6}
.dark .ep-artist-form{--ep-text:#e6e9ee;--ep-soft:#aab3c0;--ep-muted:#8b95a3;--ep-line:#232a35;--ep-hover:#151a21;--ep-on:#171c23;--ep-ok:#10b981;--ep-ring:#6b7480;--ep-chip-bd:#3b82f6}

.ep-artist-form .fi-sc-section,.ep-artist-form .fi-section{scroll-margin-top:5rem}
.ep-artist-form .fi-section{border-radius:12px}
.ep-artist-form .fi-section-header-heading{font-size:15px;font-weight:600}
.ep-artist-form .ep-art-sum{font-size:13px;font-weight:400;color:var(--ep-muted)}

/* navigatie sectiuni (aceeasi ca la locatie) */
.ep-artist-form .ep-vf-nav{display:flex;flex-wrap:wrap;gap:2px 4px}
.ep-artist-form .ep-vf-nav a{display:flex;align-items:center;gap:10px;min-height:32px;padding:0 10px;border-radius:8px;color:var(--ep-soft);font-size:13px;font-weight:500;text-decoration:none}
.ep-artist-form .ep-vf-nav a:hover{background:var(--ep-hover);color:var(--ep-text)}
.ep-artist-form .ep-vf-nav a.on{background:var(--ep-on);color:var(--ep-text)}
.ep-artist-form .ep-vf-nav a:focus-visible{outline:2px solid var(--ep-chip-bd);outline-offset:1px}
.ep-artist-form .ep-ok,.ep-artist-form .ep-todo{width:7px;height:7px;border-radius:999px;flex:none;box-sizing:border-box}
.ep-artist-form .ep-ok{background:var(--ep-ok)}
.ep-artist-form .ep-todo{border:1.5px solid var(--ep-ring)}
@media (min-width:1536px){
  .ep-artist-form .ep-vf-nav{position:sticky;top:5rem;flex-direction:column;flex-wrap:nowrap}
}

/* randuri din sidebar */
.ep-artist-form .ep-art-row{display:flex;justify-content:space-between;gap:10px;padding:7px 0;font-size:13px;border-top:1px solid var(--ep-line)}
.ep-artist-form .ep-art-row:first-child{border-top:0}
.ep-artist-form .ep-art-row>span:first-child{color:var(--ep-muted)}
.ep-artist-form .ep-art-row>span:last-child{text-align:end;font-weight:500;color:var(--ep-text)}
.ep-artist-form .ep-art-mono{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px}
</style>
</div>
