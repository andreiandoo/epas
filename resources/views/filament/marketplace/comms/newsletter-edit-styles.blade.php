{{-- Editarea unui newsletter; sub .ep-rec --}}
<style>
.ep-rec .ep-nl-kpis{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));margin-top:12px;border:1px solid var(--rec-line);border-radius:12px;background:#fff;overflow:hidden}
.dark .ep-rec .ep-nl-kpis{background:#12161c}
.ep-rec .ep-nl-kpis>div{padding:12px 16px;border-left:1px solid var(--rec-line);min-width:0}
.ep-rec .ep-nl-kpis>div:first-child{border-left:0}
.ep-rec .ep-nl-k{font-size:12px;color:var(--rec-muted)}
.ep-rec .ep-nl-v{margin-top:2px;font-size:20px;font-weight:700;color:var(--rec-text);font-variant-numeric:tabular-nums}
.ep-rec .ep-nl-s{margin-top:2px;font-size:11.5px;line-height:1.4;color:var(--rec-muted)}
/* grupurile de destinatari */
.ep-rec .ep-nl-group-title{margin:4px 0 -4px;font-size:12px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;color:var(--rec-muted)}
@media (max-width:1100px){.ep-rec .ep-nl-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}.ep-rec .ep-nl-kpis>div:nth-child(4){border-left:0}.ep-rec .ep-nl-kpis>div:nth-child(n+4){border-top:1px solid var(--rec-line)}}
@media (max-width:640px){.ep-rec .ep-nl-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.ep-rec .ep-nl-kpis>div{border-left:0;border-top:1px solid var(--rec-line)}.ep-rec .ep-nl-kpis>div:nth-child(-n+2){border-top:0}.ep-rec .ep-nl-kpis>div:nth-child(even){border-left:1px solid var(--rec-line)}}
</style>
