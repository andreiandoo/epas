<x-filament-panels::page>
    <style>
        .ep-gbk { --gb-line:#e5e7eb; --gb-soft:#4b5563; --gb-text:#111827; --gb-hover:#f3f4f6; }
        .dark .ep-gbk { --gb-line:#232a35; --gb-soft:#aab3c0; --gb-text:#e6e9ee; --gb-hover:rgba(255,255,255,.05); }
        .ep-gbk-head h2 { font-size:26px; line-height:1.25; font-weight:700; letter-spacing:-.01em; color:var(--gb-text); }
        .ep-gbk-head p { margin-top:4px; font-size:13px; color:var(--gb-soft); }
        .ep-gbk-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:16px; margin-top:20px; }
        @media (max-width:768px) { .ep-gbk-grid { grid-template-columns:1fr; } }
        .ep-gbk-card { border:1px solid var(--gb-line); border-radius:12px; padding:18px 20px; background:#fff; }
        .dark .ep-gbk-card { background:rgba(255,255,255,.02); }
        .ep-gbk-card h3 { font-size:15px; font-weight:600; color:var(--gb-text); margin-bottom:10px; }
        .ep-gbk-link { display:flex; align-items:center; gap:12px; padding:10px 8px; border-radius:8px; font-size:14px; color:var(--gb-text); text-decoration:none; transition:background .15s; }
        .ep-gbk-link:hover { background:var(--gb-hover); }
        .ep-gbk-link svg { width:20px; height:20px; flex:none; color:var(--gb-soft); }
        .ep-gbk-link:first-of-type svg { color:#2563eb; }
        .ep-gbk-list { list-style:none; margin:0; padding:0; }
        .ep-gbk-list li { display:flex; align-items:center; gap:10px; padding:7px 0; font-size:14px; color:var(--gb-soft); }
        .ep-gbk-list svg { width:16px; height:16px; flex:none; color:#059669; }
    </style>

    <div class="ep-gbk">
        <div class="ep-gbk-head">
            <h2>{{ __('Group Booking') }}</h2>
            <p>{{ __('Manage group reservations and bulk ticket purchases') }}</p>
        </div>

        <div class="ep-gbk-grid">
            <div class="ep-gbk-card">
                <h3>{{ __('Quick Actions') }}</h3>
                <a href="/marketplace/group-bookings/create" class="ep-gbk-link">
                    <x-heroicon-o-plus-circle />
                    <span>{{ __('Create Group Booking') }}</span>
                </a>
                <a href="/marketplace/group-bookings" class="ep-gbk-link">
                    <x-heroicon-o-clipboard-document-list />
                    <span>{{ __('View All Bookings') }}</span>
                </a>
                <a href="/marketplace/microservices/group-booking/settings" class="ep-gbk-link">
                    <x-heroicon-o-cog-6-tooth />
                    <span>{{ __('Configure Settings') }}</span>
                </a>
            </div>

            <div class="ep-gbk-card">
                <h3>{{ __('Features') }}</h3>
                <ul class="ep-gbk-list">
                    <li><x-heroicon-s-check-circle />{{ __('Group discounts and volume pricing') }}</li>
                    <li><x-heroicon-s-check-circle />{{ __('Bulk ticket allocation') }}</li>
                    <li><x-heroicon-s-check-circle />{{ __('Group leader management') }}</li>
                    <li><x-heroicon-s-check-circle />{{ __('Invoice generation for groups') }}</li>
                </ul>
            </div>
        </div>
    </div>
</x-filament-panels::page>
