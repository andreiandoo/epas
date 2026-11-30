{{-- Shared look for the financial report pages (incomes, sales report/breakdown/analysis, billing breakdown); everything under .ep-rpt --}}
<style>
.ep-rpt { --rpt-text:#111827; --rpt-soft:#4b5563; --rpt-muted:#6b7280; --rpt-line:#e5e7eb; --rpt-hover:rgba(17,24,39,.035); }
.dark .ep-rpt { --rpt-text:#e6e9ee; --rpt-soft:#aab3c0; --rpt-muted:#8b95a3; --rpt-line:#232a35; --rpt-hover:rgba(255,255,255,.04); }
/* cards: flat, 12px radius, no heavy shadow */
.ep-rpt [class~="rounded-xl"], .ep-rpt [class~="rounded-2xl"] { border-radius:12px; box-shadow:none; }
.ep-rpt [class~="shadow-sm"], .ep-rpt [class~="shadow-xl"] { box-shadow:none; }
/* section titles */
.ep-rpt h2, .ep-rpt h3 { font-size:15px; font-weight:600; line-height:1.35; letter-spacing:0; text-transform:none; }
.ep-rpt h3 + p, .ep-rpt h3 ~ p.text-xs { line-height:1.5; }
/* figures line up in columns and cards */
.ep-rpt table, .ep-rpt [class~="font-bold"], .ep-rpt [class~="font-semibold"], .ep-rpt .font-mono { font-variant-numeric:tabular-nums; }
.ep-rpt .font-mono { font-family:inherit; }
.ep-rpt [class~="text-xl"][class~="font-bold"], .ep-rpt [class~="text-2xl"][class~="font-bold"],
.ep-rpt [class~="text-xl"][class~="font-semibold"] { letter-spacing:-.01em; }
/* small caps labels on KPI cards */
.ep-rpt p[class~="uppercase"], .ep-rpt div[class~="uppercase"] { font-size:11px; font-weight:600; letter-spacing:.04em; color:var(--rpt-muted); }
/* tables: quiet header, soft row lines, hover */
.ep-rpt table { border-collapse:collapse; }
.ep-rpt thead th { font-size:11px; font-weight:600; letter-spacing:.04em; text-transform:uppercase; color:var(--rpt-muted); white-space:nowrap; }
.ep-rpt tbody tr:hover > td { background:var(--rpt-hover); }
.ep-rpt tfoot td { font-weight:600; }
.ep-rpt td, .ep-rpt th { vertical-align:middle; }
/* inputs and filter buttons */
.ep-rpt select, .ep-rpt input[type="date"] { height:36px; border-radius:8px; font-size:13px; }
.ep-rpt button, .ep-rpt a[class~="rounded-lg"] { border-radius:8px; }
/* sticky table headers need a solid background in both themes */
.ep-rpt thead[class~="sticky"] th { background:#f9fafb; }
.dark .ep-rpt thead[class~="sticky"] th { background:#1f2937; }
</style>
