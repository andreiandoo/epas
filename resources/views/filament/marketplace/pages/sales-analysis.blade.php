<x-filament-panels::page>
@include('filament.marketplace.reports.styles')
<div class="ep-rpt">
@if(!$marketplace)
    <div class="p-6 text-center border border-yellow-200 rounded-lg bg-yellow-50 dark:bg-yellow-900/20 dark:border-yellow-800">
        <p class="text-yellow-800 dark:text-yellow-200">{{ __('No marketplace account found.') }}</p>
    </div>
@elseif(!empty($error))
    <div class="p-6 border border-red-200 rounded-lg bg-red-50 dark:bg-red-900/20 dark:border-red-800">
        <p class="font-bold text-red-800 dark:text-red-200">{{ __('Eroare la încărcarea analizei:') }}</p>
        <pre class="mt-2 text-sm text-red-700 dark:text-red-300 whitespace-pre-wrap">{{ $error }}</pre>
    </div>
@else
<div class="space-y-5" x-data="{ activeTab: @entangle('activeTab') }">
    {{-- Header --}}
    <div class="p-5 bg-white border border-gray-200 dark:bg-gray-800 rounded-xl dark:border-gray-700">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Sales Analysis') }}</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('In-depth marketplace performance intelligence') }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                {{-- Date Range --}}
                <select wire:model.live="dateRange" class="text-sm border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg focus:ring-indigo-500 focus:border-indigo-500">
                    <option value="30d">{{ __('30 zile') }}</option>
                    <option value="90d">{{ __('90 zile') }}</option>
                    <option value="6m">{{ __('6 luni') }}</option>
                    <option value="1y">{{ __('1 an') }}</option>
                    <option value="all">{{ __('Tot') }}</option>
                </select>
                {{-- Category --}}
                <select wire:model.live="categoryFilter" class="text-sm border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg focus:ring-indigo-500 focus:border-indigo-500">
                    <option value="">{{ __('Toate categoriile') }}</option>
                    @foreach($categories as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
                {{-- Export CSV --}}
                <button wire:click="exportCsv" class="flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-600 transition-colors">
                    <x-heroicon-o-arrow-down-tray class="w-4 h-4" />
                    {{ __('Export') }}
                </button>
            </div>
        </div>
    </div>

    {{-- KPI Cards --}}
    @php $revPerTicket = $kpis['total_tickets'] > 0 ? $kpis['total_revenue'] / $kpis['total_tickets'] : 0; @endphp
    <div class="grid grid-cols-2 gap-3 md:grid-cols-4 lg:grid-cols-8">
        <div class="p-4 bg-white border border-gray-200 dark:bg-gray-800 rounded-xl dark:border-gray-700">
            <div class="text-xs font-medium tracking-wider text-gray-500 uppercase dark:text-gray-400">{{ __('Revenue') }}</div>
            <div class="mt-1 text-xl font-bold text-gray-900 dark:text-white">{{ $currencySymbol }}{{ number_format($kpis['total_revenue'], 0) }}</div>
            @if($kpis['revenue_change'] != 0)
                <div class="flex items-center gap-1 mt-1 text-xs {{ $kpis['revenue_change'] > 0 ? 'text-green-600' : 'text-red-600' }}">
                    <x-dynamic-component :component="$kpis['revenue_change'] > 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down'" class="w-3 h-3" />
                    {{ abs($kpis['revenue_change']) }}%
                </div>
            @endif
        </div>
        <div class="p-4 bg-white border border-gray-200 dark:bg-gray-800 rounded-xl dark:border-gray-700">
            <div class="text-xs font-medium tracking-wider text-gray-500 uppercase dark:text-gray-400">{{ __('Comenzi') }}</div>
            <div class="mt-1 text-xl font-bold text-gray-900 dark:text-white">{{ number_format($kpis['total_orders']) }}</div>
            @if($kpis['orders_change'] != 0)
                <div class="flex items-center gap-1 mt-1 text-xs {{ $kpis['orders_change'] > 0 ? 'text-green-600' : 'text-red-600' }}">
                    <x-dynamic-component :component="$kpis['orders_change'] > 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down'" class="w-3 h-3" />
                    {{ abs($kpis['orders_change']) }}%
                </div>
            @endif
        </div>
        <div class="p-4 bg-white border border-gray-200 dark:bg-gray-800 rounded-xl dark:border-gray-700">
            <div class="text-xs font-medium tracking-wider text-gray-500 uppercase dark:text-gray-400">{{ __('Bilete') }}</div>
            <div class="mt-1 text-xl font-bold text-gray-900 dark:text-white">{{ number_format($kpis['total_tickets']) }}</div>
            @if(($kpis['tickets_change'] ?? 0) != 0)
                <div class="flex items-center gap-1 mt-1 text-xs {{ $kpis['tickets_change'] > 0 ? 'text-green-600' : 'text-red-600' }}">
                    <x-dynamic-component :component="$kpis['tickets_change'] > 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down'" class="w-3 h-3" />
                    {{ abs($kpis['tickets_change']) }}%
                </div>
            @endif
        </div>
        <div class="p-4 bg-white border border-gray-200 dark:bg-gray-800 rounded-xl dark:border-gray-700">
            <div class="text-xs font-medium tracking-wider text-gray-500 uppercase dark:text-gray-400">{{ __('AOV') }}</div>
            <div class="mt-1 text-xl font-bold text-gray-900 dark:text-white">{{ $currencySymbol }}{{ number_format($kpis['avg_order_value'], 0) }}</div>
        </div>
        <div class="p-4 bg-white border border-gray-200 dark:bg-gray-800 rounded-xl dark:border-gray-700">
            <div class="text-xs font-medium tracking-wider text-gray-500 uppercase dark:text-gray-400">{{ __('Rev / Bilet') }}</div>
            <div class="mt-1 text-xl font-bold text-gray-900 dark:text-white">{{ $currencySymbol }}{{ number_format($revPerTicket, 0) }}</div>
        </div>
        <div class="p-4 bg-white border border-gray-200 dark:bg-gray-800 rounded-xl dark:border-gray-700">
            <div class="text-xs font-medium tracking-wider text-gray-500 uppercase dark:text-gray-400">{{ __('Repeat Rate') }}</div>
            <div class="mt-1 text-xl font-bold text-gray-900 dark:text-white">{{ $kpis['repeat_rate'] }}%</div>
        </div>
        <div class="p-4 bg-white border border-gray-200 dark:bg-gray-800 rounded-xl dark:border-gray-700">
            <div class="text-xs font-medium tracking-wider text-gray-500 uppercase dark:text-gray-400">{{ __('Cea mai buna zi') }}</div>
            <div class="mt-1 text-xl font-bold text-gray-900 dark:text-white">{{ $kpis['best_day'] }}</div>
        </div>
        {{-- Revenue Trend Sparkline --}}
        <div class="p-4 bg-white border border-gray-200 dark:bg-gray-800 rounded-xl dark:border-gray-700" wire:ignore>
            <div class="text-xs font-medium tracking-wider text-gray-500 uppercase dark:text-gray-400">{{ __('Trend') }}</div>
            <div class="h-10 mt-1" x-data="{
                init() {
                    const d = {{ Js::from($kpis['trend'] ?? []) }};
                    if (!d.length) return;
                    new Chart(this.$refs.spark.getContext('2d'), {
                        type: 'line',
                        data: { labels: d.map((_,i) => i), datasets: [{ data: d, borderColor: d[d.length-1] >= d[0] ? '#10b981' : '#ef4444', borderWidth: 2, pointRadius: 0, fill: false, tension: 0.4 }] },
                        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { enabled: false } }, scales: { x: { display: false }, y: { display: false } } }
                    });
                }
            }">
                <canvas x-ref="spark"></canvas>
            </div>
        </div>
    </div>

    {{-- Tab Navigation --}}
    <style>
        .ep-rpt .ep-sa-tabs{display:flex;gap:4px;overflow-x:auto;border-bottom:1px solid rgba(127,127,127,.2)}
        .ep-rpt .ep-sa-tab{display:inline-flex;align-items:center;gap:8px;margin-bottom:-1px;padding:10px 14px;border:0;border-bottom:2px solid transparent;border-radius:0;background:transparent;color:#6b7280;font-size:14px;font-weight:500;white-space:nowrap;cursor:pointer;transition:color .15s,border-color .15s}
        .ep-rpt .ep-sa-tab:hover{color:#374151}
        .dark .ep-rpt .ep-sa-tab{color:#9ca3af}
        .dark .ep-rpt .ep-sa-tab:hover{color:#e5e7eb}
        .ep-rpt .ep-sa-tab.is-on{border-bottom-color:#6366f1;color:#4f46e5}
        .dark .ep-rpt .ep-sa-tab.is-on{color:#a5b4fc}
    </style>
    <nav class="ep-sa-tabs" role="tablist">
        @foreach([
            'patterns' => ['Patterns', 'heroicon-o-chart-bar'],
            'predictions' => ['Predictii', 'heroicon-o-sparkles'],
            'optimization' => ['Optimizare', 'heroicon-o-currency-dollar'],
            'audience' => ['Audienta', 'heroicon-o-user-group'],
            'operational' => ['Operational', 'heroicon-o-cog-6-tooth'],
        ] as $key => [$label, $icon])
            <button type="button" role="tab" aria-selected="{{ $activeTab === $key ? 'true' : 'false' }}"
                wire:click="setTab('{{ $key }}')"
                @class(['ep-sa-tab', 'is-on' => $activeTab === $key])
            >
                <x-dynamic-component :component="$icon" class="w-4 h-4" />
                {{ $label }}
            </button>
        @endforeach
    </nav>

    {{-- AI Insights --}}
    @if(!empty($insights))
    <div class="p-4 border border-indigo-200 bg-indigo-50 dark:bg-indigo-900/20 dark:border-indigo-800 rounded-xl">
        <div class="flex items-start gap-3">
            <x-heroicon-o-light-bulb class="w-5 h-5 mt-0.5 text-indigo-600 dark:text-indigo-400 shrink-0" />
            <div class="text-sm text-indigo-800 dark:text-indigo-200">
                <span class="font-semibold">{{ __('Insights:') }}</span>
                <ul class="mt-1 space-y-1">
                    @foreach($insights as $insight)
                        <li>{{ $insight }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
    @endif

    {{-- Loading overlay --}}
    <div wire:loading wire:target="setTab,dateRange,categoryFilter,currencyFilter,exportCsv" class="fixed inset-0 z-50 flex items-center justify-center bg-black/20 backdrop-blur-sm">
        <div class="flex items-center gap-3 px-5 py-3 bg-white shadow-lg dark:bg-gray-800 rounded-xl">
            <svg class="w-5 h-5 text-indigo-600 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Se incarca...') }}</span>
        </div>
    </div>

    {{-- Tab Content --}}
    <div wire:key="tab-{{ $activeTab }}-{{ $dateRange }}-{{ $categoryFilter }}">
        @if($activeTab === 'patterns')
            @include('filament.marketplace.pages.sales-analysis.tab-patterns', ['data' => $tabData, 'currencySymbol' => $currencySymbol])
        @elseif($activeTab === 'predictions')
            @include('filament.marketplace.pages.sales-analysis.tab-predictions', ['data' => $tabData, 'currencySymbol' => $currencySymbol])
        @elseif($activeTab === 'optimization')
            @include('filament.marketplace.pages.sales-analysis.tab-optimization', ['data' => $tabData, 'currencySymbol' => $currencySymbol])
        @elseif($activeTab === 'audience')
            @include('filament.marketplace.pages.sales-analysis.tab-audience', ['data' => $tabData, 'currencySymbol' => $currencySymbol])
        @elseif($activeTab === 'operational')
            @include('filament.marketplace.pages.sales-analysis.tab-operational', ['data' => $tabData, 'currencySymbol' => $currencySymbol])
        @endif
    </div>
</div>
@endif

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.6/dist/chart.umd.min.js"></script>
</div>
</x-filament-panels::page>
