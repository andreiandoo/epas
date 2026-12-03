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
.ep-doc .ep-dec-ref{font-size:16px;font-weight:700;color:var(--rec-text)}
.ep-doc .ep-dec-kpis{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:10px;margin:16px 0}
.ep-doc .ep-dec-kpi{padding:10px 12px;border:1px solid var(--rec-line);border-radius:10px;text-align:center}
.ep-doc .ep-dec-kpi span,.ep-doc .ep-dec-kpi small{display:block;font-size:11px;color:var(--rec-muted)}
.ep-doc .ep-dec-kpi b{display:block;font-size:15px;font-weight:700;color:var(--rec-text);font-variant-numeric:tabular-nums}
.ep-doc .ep-dec-kpi.is-minus b{color:#b91c1c}.dark .ep-doc .ep-dec-kpi.is-minus b{color:#fca5a5}
.ep-doc .ep-dec-kpi.is-net{border-color:rgba(16,185,129,.45);background:rgba(16,185,129,.08)}
.ep-doc .ep-dec-kpi.is-net b{font-size:17px;font-weight:800;color:#059669}.dark .ep-doc .ep-dec-kpi.is-net b{color:#34d399}
.ep-doc .ep-dec-ok{font-weight:600;color:#059669}.dark .ep-doc .ep-dec-ok{color:#34d399}
.ep-doc .ep-dec-bad{font-weight:600;color:#b91c1c}.dark .ep-doc .ep-dec-bad{color:#fca5a5}
.ep-doc .ep-dec-block{margin-top:16px}
.ep-doc .ep-dec-table{margin-top:6px;border:1px solid var(--rec-line);border-radius:10px;overflow-x:auto}
.ep-doc .ep-dec-table table{width:100%;border-collapse:collapse;font-size:12px;color:var(--rec-text)}
.ep-doc .ep-dec-table th{padding:7px 10px;text-align:left;font-size:11px;font-weight:600;color:var(--rec-muted);border-bottom:1px solid var(--rec-line)}
.ep-doc .ep-dec-table td{padding:7px 10px;border-bottom:1px solid var(--rec-line)}
.ep-doc .ep-dec-table tr:last-child td{border-bottom:0}
.ep-doc .ep-dec-table .c{text-align:center}.ep-doc .ep-dec-table .r{text-align:right}
.ep-doc .num{font-variant-numeric:tabular-nums}
@media (max-width:760px){.ep-doc .ep-doc-grid,.ep-doc .ep-doc-two{grid-template-columns:minmax(0,1fr)}.ep-doc .ep-dec-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style>
