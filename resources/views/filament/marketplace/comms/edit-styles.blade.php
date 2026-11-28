{{-- Editarea unei liste de contacte; sub .ep-rec --}}
<style>
.ep-rec .ep-cl-stats{border:1px solid var(--rec-line);border-radius:12px;background:#fff}
.dark .ep-rec .ep-cl-stats{background:#12161c}
.ep-rec .ep-cl-tiles{display:grid}
.ep-rec .ep-cl-tiles>div{padding:14px 18px;border-left:1px solid var(--rec-line)}
.ep-rec .ep-cl-tiles>div:first-child{border-left:0}
.ep-rec .ep-cl-k{font-size:12px;color:var(--rec-muted)}
.ep-rec .ep-cl-v{margin-top:4px;font-size:20px;font-weight:700;color:var(--rec-text);font-variant-numeric:tabular-nums}
.ep-rec .ep-cl-v--ok{color:#059669}
.dark .ep-rec .ep-cl-v--ok{color:#34d399}
.ep-rec .ep-cl-hint{font-size:12px;line-height:1.5;color:var(--rec-muted)}
.ep-rec .ep-cl-note{padding:0 18px 14px}
/* conditiile ca randuri: campurile si butonul de stergere pe aceeasi linie */
.ep-rec .fi-fo-repeater-item{display:flex;align-items:flex-start;gap:4px}
.ep-rec .fi-fo-repeater-item-content{order:1;flex:1;min-width:0;padding:10px 12px;border:0}
.ep-rec .fi-fo-repeater-item-header{order:2;flex:none;padding:38px 10px 0 0;border:0}
@media (max-width:640px){.ep-rec .ep-cl-tiles{grid-template-columns:1fr!important}.ep-rec .ep-cl-tiles>div{border-left:0}}
</style>
