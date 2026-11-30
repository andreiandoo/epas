{{-- Stil pentru pagina unui document de organizator; doar sub .ep-doc --}}
<style>
.ep-doc .ep-doc-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px 20px}
.ep-doc .ep-doc-k{margin-bottom:2px;font-size:12px;color:var(--rec-muted)}
.ep-doc .ep-doc-v{font-size:14px;color:var(--rec-text);overflow-wrap:anywhere}
.ep-doc .ep-doc-v strong{font-weight:600}
.ep-doc .ep-doc-two{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
.ep-doc .ep-doc-card{padding:14px 16px;border:1px solid var(--rec-line);border-radius:10px}
.ep-doc .ep-doc-card h3{margin:0 0 8px;font-size:13px;font-weight:600;color:var(--rec-text)}
.ep-doc .ep-doc-card dl{display:grid;grid-template-columns:96px minmax(0,1fr);gap:6px 12px;margin:0;font-size:13px}
.ep-doc .ep-doc-card dt{color:var(--rec-muted)}
.ep-doc .ep-doc-card dd{margin:0;color:var(--rec-text);overflow-wrap:anywhere}
.ep-doc .ep-doc-empty{font-size:13px;color:var(--rec-muted)}
@media (max-width:760px){.ep-doc .ep-doc-grid,.ep-doc .ep-doc-two{grid-template-columns:minmax(0,1fr)}}
</style>
