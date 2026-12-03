<x-filament-panels::page>
    {{-- Include external libraries --}}
    @push('styles')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        [x-cloak] { display: none !important; }
        .stat-card { background: rgb(19 17 28); backdrop-filter: blur(10px); }
        .forecast-card { background: linear-gradient(135deg, #1e1b4b 0%, #312e81 100%); }
        .pulse-ring { animation: pulse-ring 2s cubic-bezier(0.455, 0.03, 0.515, 0.955) infinite; }
        @keyframes pulse-ring { 0% { transform: scale(0.8); opacity: 1; } 100% { transform: scale(2); opacity: 0; } }
        .milestone-card { transition: all 0.2s ease; }
        .milestone-card:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(0,0,0,0.1); }
        #globeMap { background: #f8fafc !important; }
        .leaflet-container { background: #f8fafc !important; font-size: 14px; }
        .globe-modal-overlay { z-index: 99999 !important; position: fixed !important; }
        .leaflet-pane { z-index: 1 !important; }
        .leaflet-tile-pane { z-index: 1 !important; }
        .leaflet-overlay-pane { z-index: 2 !important; }
        .leaflet-marker-pane { z-index: 3 !important; }
        .leaflet-popup-pane { z-index: 4 !important; }

        /* Redesign: flat cards, one strip of indicators, forecast in a plain card. Layout only. */
        .ep-an .rounded-2xl.shadow-sm { border-radius: 12px; box-shadow: none; }
        .ep-an-kpis { border-radius: 12px; border: 1px solid rgb(229 231 235); background: #fff; overflow: hidden; }
        .dark .ep-an-kpis { border-color: rgb(255 255 255 / .1); background: rgb(17 24 39); }
        .ep-an-kpis > .ep-an-kpi { border-left: 1px solid rgb(229 231 235); }
        .dark .ep-an-kpis > .ep-an-kpi { border-left-color: rgb(255 255 255 / .08); }
        .ep-an-kpis > .ep-an-kpi:first-child { border-left: 0; }
        @media (max-width: 1023px) { .ep-an-kpis > .ep-an-kpi { border-left: 0; border-top: 1px solid rgb(229 231 235); } .dark .ep-an-kpis > .ep-an-kpi { border-top-color: rgb(255 255 255 / .08); } .ep-an-kpis > .ep-an-kpi:first-child { border-top: 0; } }
        .ep-an-kpi .ep-an-v { color: rgb(17 24 39); font-variant-numeric: tabular-nums; }
        .dark .ep-an-kpi .ep-an-v { color: #fff; }
        .ep-an-kpi .ep-an-track { background: rgb(229 231 235); }
        .dark .ep-an-kpi .ep-an-track { background: rgb(55 65 81); }
        .ep-an-forecast { background: #fff; border: 1px solid rgb(229 231 235); color: rgb(17 24 39); }
        .dark .ep-an-forecast { background: rgb(31 41 55); border-color: rgb(55 65 81); color: #fff; }
        .ep-an-forecast .ep-an-box { background: rgb(249 250 251); border: 1px solid rgb(243 244 246); }
        .dark .ep-an-forecast .ep-an-box { background: rgb(255 255 255 / .05); border-color: rgb(255 255 255 / .06); }
        .ep-an-forecast .ep-an-muted { color: rgb(107 114 128); }
        .dark .ep-an-forecast .ep-an-muted { color: rgb(255 255 255 / .55); }
        .ep-an-forecast .ep-an-icon { background: rgb(238 242 255); color: rgb(79 70 229); }
        .dark .ep-an-forecast .ep-an-icon { background: rgb(255 255 255 / .1); color: #fff; }
        .ep-an-forecast .ep-an-good { color: rgb(5 150 105); }
        .dark .ep-an-forecast .ep-an-good { color: rgb(110 231 183); }
        .ep-an-live { background: rgb(236 253 245); border-color: rgb(167 243 208); color: rgb(4 120 87); }
        .dark .ep-an-live { background: rgb(16 185 129 / .12); border-color: rgb(16 185 129 / .3); color: rgb(110 231 183); }
    </style>
    @endpush

    @push('scripts')
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
    @endpush

    @php
        // Use Redis for real-time data (instant), fallback to PostgreSQL
        $liveData = $this->eventMode === 'live' ? $this->fetchLiveVisitorData() : ['count' => 0, 'activity' => [], 'globeData' => []];
        $globeData = $liveData['globeData'] ?? [];
    @endphp
    <div x-data="eventAnalyticsDashboard(@js([
        'eventId' => $this->eventId,
        'eventMode' => $this->eventMode,
        'period' => $this->period,
        'overview' => $this->getOverviewStats(),
        'chartData' => $this->getChartData(),
        'ticketPerformance' => $this->getTicketPerformance(),
        'trafficSources' => $this->getTrafficSources(),
        'topLocations' => $this->getTopLocations(),
        'milestones' => $this->milestones,
        'recentSales' => $this->recentSales,
        'adCampaigns' => $this->getAdCampaigns(),
        'funnel' => $this->getFunnelMetrics(),
        'liveVisitors' => $liveData['count'] ?? 0,
        'liveActivity' => $liveData['activity'] ?? [],
        'globeData' => $globeData,
    ]))" class="ep-an" x-init="init()" @milestones-updated.window="milestones = $event.detail.milestones; $nextTick(() => initCharts())">

        {{-- Top Navigation Bar --}}
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 mb-6">
            <div class="px-2 py-2">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-4">
                        {{-- Event Mode Tabs --}}
                        <div class="flex items-center bg-gray-100 dark:bg-gray-700 rounded-xl p-1">
                            <button @click="eventMode = 'live'" class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition-all" :class="eventMode === 'live' ? 'bg-white dark:bg-gray-600 shadow-sm text-gray-900 dark:text-white' : 'text-gray-500 hover:text-gray-700'">
                                <span x-show="eventMode === 'live'" class="relative flex h-2 w-2">
                                    <span class="pulse-ring absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                                    <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
                                </span>
                                <span>{{ __('Live') }}</span>
                            </button>
                            <button @click="eventMode = 'past'" class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition-all" :class="eventMode === 'past' ? 'bg-white dark:bg-gray-600 shadow-sm text-gray-900 dark:text-white' : 'text-gray-500 hover:text-gray-700'">
                                <x-heroicon-o-document-chart-bar class="w-4 h-4" />
                                <span>{{ __('Report') }}</span>
                            </button>
                        </div>

                        {{-- Period Selector --}}
                        <div class="flex items-center bg-gray-100 dark:bg-gray-700 rounded-xl p-1">
                            <button @click="changePeriod('7d')" class="px-3 py-1.5 text-xs font-medium rounded-lg transition-all" :class="period === '7d' ? 'bg-white dark:bg-gray-600 shadow-sm text-gray-900 dark:text-white' : 'text-gray-500'">7D</button>
                            <button @click="changePeriod('30d')" class="px-3 py-1.5 text-xs font-medium rounded-lg transition-all" :class="period === '30d' ? 'bg-white dark:bg-gray-600 shadow-sm text-gray-900 dark:text-white' : 'text-gray-500'">30D</button>
                            <button @click="changePeriod('all')" class="px-3 py-1.5 text-xs font-medium rounded-lg transition-all" :class="period === 'all' ? 'bg-white dark:bg-gray-600 shadow-sm text-gray-900 dark:text-white' : 'text-gray-500'">{{ __('All') }}</button>
                        </div>
                    </div>

                    <div class="flex items-center gap-3">
                        {{-- Live indicator --}}
                        <button x-show="eventMode === 'live'" @click="openGlobeModal()" class="ep-an-live flex items-center gap-2 px-3 py-2 rounded-xl border transition-colors cursor-pointer">
                            <span class="relative flex h-2.5 w-2.5">
                                <span class="pulse-ring absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                                <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500"></span>
                            </span>
                            <span class="text-sm font-medium" x-text="liveVisitors + ' online'"></span>
                            <x-heroicon-o-globe-alt class="w-4 h-4" />
                        </button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Stats Cards --}}
        <div class="ep-an-kpis grid grid-cols-1 lg:grid-cols-5 mb-6">
            {{-- Revenue --}}
            <div class="ep-an-kpi p-5">
                <div class="flex items-center justify-between mb-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-emerald-400 to-emerald-600 flex items-center justify-center">
                        <x-heroicon-o-currency-dollar class="w-5 h-5 text-white" />
                    </div>
                    <span x-show="overview.revenue?.change" class="flex items-center gap-1 text-xs font-medium px-2 py-1 rounded-full" :class="overview.revenue?.change >= 0 ? 'bg-emerald-500/20 text-emerald-400' : 'bg-red-500/20 text-red-400'">
                        <span x-text="(overview.revenue?.change >= 0 ? '+' : '') + overview.revenue?.change + '%'"></span>
                    </span>
                </div>
                <div class="ep-an-v text-2xl font-bold" x-text="formatCurrency(overview.revenue?.total || 0)"></div>
                <div class="text-xs text-gray-400 mt-1">{{ __('Total Revenue') }}</div>
                <div class="mt-3 flex items-center gap-2">
                    <div class="ep-an-track flex-1 h-1.5 rounded-full overflow-hidden">
                        <div class="h-full bg-gradient-to-r from-emerald-400 to-emerald-500 rounded-full" :style="'width:' + Math.min(overview.revenue?.progress || 0, 100) + '%'"></div>
                    </div>
                    <span class="text-[10px] text-gray-400" x-text="(overview.revenue?.progress || 0) + '%'"></span>
                </div>
            </div>

            {{-- Tickets Sold --}}
            <div class="ep-an-kpi p-5">
                <div class="flex items-center justify-between mb-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-400 to-blue-600 flex items-center justify-center">
                        <x-heroicon-o-ticket class="w-5 h-5 text-white" />
                    </div>
                    <span x-show="eventMode === 'live' && overview.tickets?.today" class="text-xs font-medium px-2 py-1 rounded-full bg-blue-500/20 text-blue-400" x-text="'+' + overview.tickets?.today + ' ' + @js(__('azi'))"></span>
                </div>
                <div class="ep-an-v text-2xl font-bold" x-text="(overview.tickets?.sold || 0).toLocaleString('ro-RO')"></div>
                <div class="text-xs text-gray-400 mt-1">{{ __('Tickets Sold') }}</div>
                <div class="mt-3 flex items-center gap-2">
                    <div class="ep-an-track flex-1 h-1.5 rounded-full overflow-hidden">
                        <div class="h-full bg-gradient-to-r from-blue-400 to-blue-500 rounded-full" :style="'width:' + (overview.tickets?.progress || 0) + '%'"></div>
                    </div>
                    <span class="text-[10px] text-gray-400" x-text="(overview.tickets?.progress || 0) + '%'"></span>
                </div>
            </div>

            {{-- Total Visits --}}
            <div class="ep-an-kpi p-5">
                <div class="flex items-center justify-between mb-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-cyan-400 to-cyan-600 flex items-center justify-center">
                        <x-heroicon-o-eye class="w-5 h-5 text-white" />
                    </div>
                </div>
                <div class="ep-an-v text-2xl font-bold" x-text="(overview.visits?.total || 0).toLocaleString('ro-RO')"></div>
                <div class="text-xs text-gray-400 mt-1">{{ __('Total Visits') }}</div>
                <div class="mt-3 text-[11px] text-gray-500" x-text="(overview.visits?.unique || 0).toLocaleString('ro-RO') + ' ' + @js(__('unici'))"></div>
            </div>

            {{-- Conversion Rate --}}
            <div class="ep-an-kpi p-5">
                <div class="flex items-center justify-between mb-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-amber-400 to-orange-500 flex items-center justify-center">
                        <x-heroicon-o-chart-bar class="w-5 h-5 text-white" />
                    </div>
                </div>
                <div class="ep-an-v text-2xl font-bold" x-text="(overview.conversion?.rate || 0) + '%'"></div>
                <div class="text-xs text-gray-400 mt-1">{{ __('Conversion Rate') }}</div>
                <div class="mt-3 text-[11px] text-gray-500">{{ __('Vizite → cumpărări') }}</div>
            </div>

            {{-- Days Until / Status --}}
            <div class="ep-an-kpi p-5">
                <div class="flex items-center justify-between mb-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-rose-400 to-pink-600 flex items-center justify-center">
                        <x-heroicon-o-calendar class="w-5 h-5 text-white" />
                    </div>
                    <span class="text-xs font-medium px-2 py-1 rounded-full" :class="eventMode === 'live' ? 'bg-emerald-500/20 text-emerald-400' : 'bg-gray-700 text-gray-400'" x-text="overview.event?.status || @js(__('În vânzare'))"></span>
                </div>
                <div class="ep-an-v text-2xl font-bold" x-text="eventMode === 'live' ? (overview.event?.days_until || 0) : '—'"></div>
                <div class="text-xs text-gray-400 mt-1" x-text="eventMode === 'live' ? ((overview.event?.days_until || 0) === 0 ? @js(__('Evenimentul e azi')) : @js(__('Zile până la eveniment'))) : @js(__('Eveniment încheiat'))"></div>
                <div class="mt-3 text-[11px] text-gray-500" x-text="overview.event?.date || ''"></div>
            </div>
        </div>

        {{-- Chart + Summary --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
            <div class="lg:col-span-2 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 p-6">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <h2 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Performance Overview') }}</h2>
                        <p class="text-xs text-gray-500">{{ __('Click to toggle metrics') }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <template x-for="m in chartMetrics" :key="m.key">
                            <button @click="toggleMetric(m.key)" class="flex items-center gap-2 px-3 py-1.5 rounded-lg border transition-all" :class="m.active ? 'border-transparent shadow-sm' : 'border-gray-200 opacity-50'" :style="m.active ? 'background:' + m.color + '15' : ''">
                                <div class="w-2.5 h-2.5 rounded-full" :style="'background:' + m.color"></div>
                                <span class="text-xs font-medium" :style="m.active ? 'color:' + m.color : 'color:#9ca3af'" x-text="m.label"></span>
                            </button>
                        </template>
                    </div>
                </div>
                <div id="mainChart" class="h-[300px]"></div>
            </div>

            {{-- AI Forecast (Live Mode) --}}
            <div x-show="eventMode === 'live'" class="ep-an-forecast rounded-2xl p-6">
                <div class="flex items-center gap-3 mb-5">
                    <div class="ep-an-icon w-10 h-10 rounded-xl flex items-center justify-center">
                        <x-heroicon-o-arrow-trending-up class="w-5 h-5" />
                    </div>
                    <div>
                        <h2 class="text-lg font-semibold">{{ __('AI Forecast') }}</h2>
                        <p class="ep-an-muted text-xs">{{ __('Predictions based on trends') }}</p>
                    </div>
                </div>

                {{-- Next 3 Days --}}
                <div class="ep-an-box rounded-xl p-4 mb-4">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-sm font-medium" x-text="forecastLabel(3)">{{ __('Next 3 Days') }}</span>
                        <span class="text-xs px-2 py-0.5 bg-emerald-100 text-emerald-700 dark:bg-emerald-500/30 dark:text-emerald-300 rounded-full" x-text="getForecastConfidence(3) + '%'"></span>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <div class="text-xl font-bold" x-text="formatCurrency(getForecastRevenue(3))"></div>
                            <div class="ep-an-muted text-xs">{{ __('Revenue') }}</div>
                        </div>
                        <div>
                            <div class="text-xl font-bold" x-text="'+' + getForecastTickets(3)"></div>
                            <div class="ep-an-muted text-xs">{{ __('Tickets') }}</div>
                        </div>
                    </div>
                </div>

                {{-- Next 7 Days (hidden when the event is within the first window) --}}
                <div class="ep-an-box rounded-xl p-4 mb-4" x-show="forecastDays(7) > forecastDays(3)">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-sm font-medium" x-text="forecastLabel(7)">{{ __('Next 7 Days') }}</span>
                        <span class="text-xs px-2 py-0.5 bg-amber-100 text-amber-700 dark:bg-amber-500/30 dark:text-amber-300 rounded-full" x-text="getForecastConfidence(7) + '%'"></span>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <div class="text-xl font-bold" x-text="formatCurrency(getForecastRevenue(7))"></div>
                            <div class="ep-an-muted text-xs">{{ __('Revenue') }}</div>
                        </div>
                        <div>
                            <div class="text-xl font-bold" x-text="'+' + getForecastTickets(7)"></div>
                            <div class="ep-an-muted text-xs">{{ __('Tickets') }}</div>
                        </div>
                    </div>
                </div>

                {{-- Summary --}}
                <div class="ep-an-box rounded-xl p-3 text-center">
                    <div class="ep-an-muted text-xs mb-1">{{ __('Projected by event date') }}</div>
                    <div class="ep-an-good text-lg font-bold" x-text="Math.min(100, Math.round((overview.tickets?.progress || 0) + getForecastTickets(30) / (overview.tickets?.capacity || 1) * 100)) + '% ' + @js(__('din capacitate'))"></div>
                </div>
            </div>

            {{-- Summary Panel (Past Mode) --}}
            <div x-show="eventMode === 'past'" class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 p-6">
                <div class="flex items-center gap-3 mb-5">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-slate-400 to-slate-600 flex items-center justify-center">
                        <x-heroicon-o-check-circle class="w-5 h-5 text-white" />
                    </div>
                    <div>
                        <h2 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Final Results') }}</h2>
                        <p class="text-xs text-gray-500">{{ __('Event completed') }}</p>
                    </div>
                </div>
                <div class="space-y-3">
                    <div class="flex justify-between py-2 border-b border-gray-100 dark:border-gray-700">
                        <span class="text-sm text-gray-500">{{ __('Total Revenue') }}</span>
                        <span class="text-sm font-bold text-gray-900 dark:text-white" x-text="formatCurrency(overview.revenue?.total || 0)"></span>
                    </div>
                    <div class="flex justify-between py-2 border-b border-gray-100 dark:border-gray-700">
                        <span class="text-sm text-gray-500">{{ __('Tickets Sold') }}</span>
                        <span class="text-sm font-bold text-gray-900 dark:text-white" x-text="(overview.tickets?.sold || 0).toLocaleString('ro-RO')"></span>
                    </div>
                    <div class="flex justify-between py-2 border-b border-gray-100 dark:border-gray-700">
                        <span class="text-sm text-gray-500">{{ __('Capacity') }}</span>
                        <span class="text-sm font-bold text-emerald-600" x-text="(overview.tickets?.progress || 0) + '%'"></span>
                    </div>
                    <div class="flex justify-between py-2 border-b border-gray-100 dark:border-gray-700">
                        <span class="text-sm text-gray-500">{{ __('Conversion') }}</span>
                        <span class="text-sm font-bold text-gray-900 dark:text-white" x-text="(overview.conversion?.rate || 0) + '%'"></span>
                    </div>
                    <div class="flex justify-between py-2">
                        <span class="text-sm text-gray-500">{{ __('Ad Spend') }}</span>
                        <span class="text-sm font-bold text-gray-900 dark:text-white" x-text="formatCurrency(getTotalAdSpend())"></span>
                    </div>
                </div>
            </div>
        </div>

        {{-- Tickets & Campaign ROI --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
            <div class="lg:col-span-2 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 p-6">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">{{ __('Ticket Performance') }}</h2>
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr class="border-b border-gray-100 dark:border-gray-700">
                                <th class="pb-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('Type') }}</th>
                                <th class="pb-3 text-right text-xs font-medium text-gray-500 uppercase">{{ __('Price') }}</th>
                                <th class="pb-3 text-right text-xs font-medium text-gray-500 uppercase">{{ __('Sold') }}</th>
                                <th class="pb-3 text-right text-xs font-medium text-gray-500 uppercase">{{ __('Revenue') }}</th>
                                <th class="pb-3 text-right text-xs font-medium text-gray-500 uppercase">{{ __('Conv.') }}</th>
                                <th class="pb-3 text-right text-xs font-medium text-gray-500 uppercase">{{ __('Trend') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="t in ticketPerformance" :key="t.id">
                                <tr class="border-b border-gray-50 dark:border-gray-700">
                                    <td class="py-3">
                                        <div class="flex items-center gap-2">
                                            <div class="w-2 h-6 rounded-full" :style="'background:' + t.color"></div>
                                            <span class="text-sm font-medium text-gray-800 dark:text-gray-200" x-text="t.name"></span>
                                        </div>
                                    </td>
                                    <td class="py-3 text-right text-sm text-gray-600 dark:text-gray-400" x-text="t.price + ' RON'"></td>
                                    <td class="py-3 text-right text-sm font-semibold text-gray-900 dark:text-white" x-text="t.sold.toLocaleString('ro-RO')"></td>
                                    <td class="py-3 text-right text-sm font-semibold text-gray-900 dark:text-white" x-text="formatCurrency(t.revenue)"></td>
                                    <td class="py-3 text-right text-sm font-semibold" :class="t.conversion_rate >= 4 ? 'text-emerald-600' : 'text-gray-600'" x-text="t.conversion_rate + '%'"></td>
                                    <td class="py-3 text-right">
                                        <span class="text-xs font-medium" :class="t.trend >= 0 ? 'text-emerald-600' : 'text-red-600'" x-text="(t.trend >= 0 ? '+' : '') + t.trend + '%'"></span>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 p-6">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">{{ __('Campaign ROI') }}</h2>
                <div class="space-y-3">
                    <template x-for="c in adCampaigns" :key="c.id">
                        <div @click="$wire.openMilestoneDetail(c.id)" class="p-3 rounded-xl border border-gray-100 dark:border-gray-700 hover:border-primary-200 transition-colors cursor-pointer">
                            <div class="flex items-center justify-between mb-2">
                                <div class="flex items-center gap-2">
                                    <span x-text="c.icon"></span>
                                    <span class="text-sm font-medium text-gray-800 dark:text-gray-200" x-text="c.title"></span>
                                </div>
                                <span class="text-[10px] px-1.5 py-0.5 rounded-full" :class="c.is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-600'" x-text="c.is_active ? 'Active' : 'Ended'"></span>
                            </div>
                            <div class="grid grid-cols-2 gap-2 text-xs">
                                <div><span class="text-gray-500">{{ __('Spend:') }}</span> <span class="font-medium" x-text="formatCurrency(c.budget)"></span></div>
                                <div><span class="text-gray-500">{{ __('Revenue:') }}</span> <span class="font-medium text-emerald-600" x-text="formatCurrency(c.attributed_revenue || 0)"></span></div>
                                <div><span class="text-gray-500">{{ __('CAC:') }}</span> <span class="font-medium" x-text="(c.cac || 0) + ' RON'"></span></div>
                                <div><span class="text-gray-500">{{ __('ROI:') }}</span> <span class="font-semibold" :class="(c.roi || 0) >= 0 ? 'text-emerald-600' : 'text-red-600'" x-text="((c.roi || 0) >= 0 ? '+' : '') + (c.roi || 0) + '%'"></span></div>
                            </div>
                        </div>
                    </template>
                    <div x-show="adCampaigns.length === 0" class="text-center py-6 text-gray-400 text-sm">{{ __('No ad campaigns') }}</div>
                </div>
            </div>
        </div>

        {{-- Traffic Sources & Locations --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 p-6">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">{{ __('Traffic Sources') }}</h2>
                <div class="space-y-3">
                    <template x-for="s in trafficSources" :key="s.name">
                        <div class="flex items-center gap-4 p-3 rounded-xl hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors">
                            <div class="w-10 h-10 rounded-xl flex items-center justify-center" :style="'background:' + s.color + '22'">
                                <span class="text-sm font-bold" :style="'color:' + s.color" x-text="(s.name || '?').charAt(0)"></span>
                            </div>
                            <div class="flex-1">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-sm font-medium text-gray-800 dark:text-gray-200" x-text="s.name"></span>
                                    <span class="text-sm font-semibold text-gray-900 dark:text-white" x-text="s.visitors.toLocaleString('ro-RO')"></span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <div class="flex-1 h-1.5 bg-gray-100 dark:bg-gray-600 rounded-full overflow-hidden">
                                        <div class="h-full rounded-full" :style="'width:' + s.percent + '%;background:' + s.color"></div>
                                    </div>
                                    <span class="text-xs text-gray-400 w-10" x-text="s.percent + '%'"></span>
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="text-sm font-medium text-gray-700 dark:text-gray-300" x-text="formatCurrency(s.revenue)"></div>
                                <div class="text-xs text-gray-400" x-text="s.conversions + ' ' + (s.conversions === 1 ? @js(__('vânzare')) : @js(__('vânzări')))"></div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 p-6">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">{{ __('Top Locations') }}</h2>
                <div class="space-y-3">
                    <template x-for="l in topLocations" :key="l.city">
                        <div class="flex items-center gap-4 p-3 rounded-xl hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors">
                            <div class="w-10 h-10 rounded-lg bg-gray-100 dark:bg-gray-700 flex items-center justify-center font-mono text-[11px] font-bold tracking-wide text-gray-600 dark:text-gray-300" x-text="countryCode(l)"></div>
                            <div class="flex-1">
                                <div class="text-sm font-medium text-gray-800 dark:text-gray-200" x-text="l.city"></div>
                                <div class="text-xs text-gray-400" x-text="l.country"></div>
                            </div>
                            <div class="text-right">
                                <div class="text-sm font-semibold text-gray-900 dark:text-white" x-text="l.tickets.toLocaleString('ro-RO') + ' ' + (l.tickets === 1 ? @js(__('comandă')) : @js(__('comenzi')))"></div>
                                <div class="text-xs text-gray-400" x-text="formatCurrency(l.revenue)"></div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        {{-- Conversion Funnel --}}
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 p-6 mb-6">
            <div class="flex items-center justify-between mb-6">
                <div>
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Conversion Funnel') }}</h2>
                    <p class="text-xs text-gray-500">{{ __('Visitor journey from page view to purchase') }}</p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="text-xs text-gray-500">{{ __('Overall conversion:') }}</span>
                    <span class="text-sm font-bold text-emerald-600" x-text="(funnel.overall_conversion_rate || 0) + '%'"></span>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
                {{-- Stage 1: Page Views --}}
                <div class="relative flex flex-col">
                    <div class="bg-gradient-to-br from-cyan-50 to-cyan-100 dark:from-cyan-900/20 dark:to-cyan-800/20 rounded-xl p-4 border border-cyan-200 dark:border-cyan-700 flex-1">
                        <div class="flex items-center gap-3 mb-3">
                            <div class="w-10 h-10 rounded-lg bg-cyan-500 flex items-center justify-center">
                                <x-heroicon-o-eye class="w-5 h-5 text-white" />
                            </div>
                            <div class="text-sm font-medium text-cyan-800 dark:text-cyan-200">{{ __('Page Views') }}</div>
                        </div>
                        <div class="text-2xl font-bold text-cyan-900 dark:text-cyan-100" x-text="(funnel.page_views || 0).toLocaleString('ro-RO')"></div>
                        <div class="text-xs text-cyan-600 dark:text-cyan-400 mt-1" x-text="(funnel.unique_visitors || 0).toLocaleString('ro-RO') + ' ' + @js(__('unici'))"></div>
                    </div>
                    {{-- Bar under card --}}
                    <div class="mt-2 flex flex-col items-center">
                        <div class="w-full h-16 bg-gray-100 dark:bg-gray-700 rounded-lg overflow-hidden flex items-end">
                            <div class="w-full bg-cyan-500 rounded-t-lg transition-all" style="height: 100%"></div>
                        </div>
                        <span class="text-[10px] text-gray-500 mt-1">100%</span>
                    </div>
                    <div class="hidden md:block absolute -right-3 top-1/3 -translate-y-1/2 text-gray-300 dark:text-gray-600 z-10">
                        <x-heroicon-s-chevron-right class="w-6 h-6" />
                    </div>
                </div>

                {{-- Stage 2: Add to Cart --}}
                <div class="relative flex flex-col">
                    <div class="bg-gradient-to-br from-blue-50 to-blue-100 dark:from-blue-900/20 dark:to-blue-800/20 rounded-xl p-4 border border-blue-200 dark:border-blue-700 flex-1">
                        <div class="flex items-center gap-3 mb-3">
                            <div class="w-10 h-10 rounded-lg bg-blue-500 flex items-center justify-center">
                                <x-heroicon-o-shopping-cart class="w-5 h-5 text-white" />
                            </div>
                            <div class="text-sm font-medium text-blue-800 dark:text-blue-200">{{ __('Add to Cart') }}</div>
                        </div>
                        <div class="text-2xl font-bold text-blue-900 dark:text-blue-100" x-text="(funnel.add_to_cart || 0).toLocaleString('ro-RO')"></div>
                        <div class="text-xs text-blue-600 dark:text-blue-400 mt-1" x-text="(funnel.view_to_cart_rate || 0) + '% of visitors'"></div>
                    </div>
                    {{-- Bar under card --}}
                    <div class="mt-2 flex flex-col items-center">
                        <div class="w-full h-16 bg-gray-100 dark:bg-gray-700 rounded-lg overflow-hidden flex items-end">
                            <div class="w-full bg-blue-500 rounded-t-lg transition-all" :style="'height:' + Math.max(5, funnel.view_to_cart_rate || 0) + '%'"></div>
                        </div>
                        <span class="text-[10px] text-gray-500 mt-1" x-text="(funnel.view_to_cart_rate || 0) + '%'"></span>
                    </div>
                    <div class="hidden md:block absolute -right-3 top-1/3 -translate-y-1/2 text-gray-300 dark:text-gray-600 z-10">
                        <x-heroicon-s-chevron-right class="w-6 h-6" />
                    </div>
                </div>

                {{-- Stage 3: Checkout Started --}}
                <div class="relative flex flex-col">
                    <div class="bg-gradient-to-br from-violet-50 to-violet-100 dark:from-violet-900/20 dark:to-violet-800/20 rounded-xl p-4 border border-violet-200 dark:border-violet-700 flex-1">
                        <div class="flex items-center gap-3 mb-3">
                            <div class="w-10 h-10 rounded-lg bg-violet-500 flex items-center justify-center">
                                <x-heroicon-o-credit-card class="w-5 h-5 text-white" />
                            </div>
                            <div class="text-sm font-medium text-violet-800 dark:text-violet-200">{{ __('Checkout') }}</div>
                        </div>
                        <div class="text-2xl font-bold text-violet-900 dark:text-violet-100" x-text="(funnel.checkout_started || 0).toLocaleString('ro-RO')"></div>
                        <div class="text-xs text-violet-600 dark:text-violet-400 mt-1" x-text="(funnel.cart_to_checkout_rate || 0) + '% of carts'"></div>
                    </div>
                    {{-- Bar under card --}}
                    <div class="mt-2 flex flex-col items-center">
                        <div class="w-full h-16 bg-gray-100 dark:bg-gray-700 rounded-lg overflow-hidden flex items-end">
                            <div class="w-full bg-violet-500 rounded-t-lg transition-all" :style="'height:' + Math.max(5, (funnel.view_to_cart_rate || 0) * (funnel.cart_to_checkout_rate || 0) / 100) + '%'"></div>
                        </div>
                        <span class="text-[10px] text-gray-500 mt-1" x-text="((funnel.view_to_cart_rate || 0) * (funnel.cart_to_checkout_rate || 0) / 100).toFixed(1) + '%'"></span>
                    </div>
                    <div class="hidden md:block absolute -right-3 top-1/3 -translate-y-1/2 text-gray-300 dark:text-gray-600 z-10">
                        <x-heroicon-s-chevron-right class="w-6 h-6" />
                    </div>
                </div>

                {{-- Stage 4: Purchase --}}
                <div class="relative flex flex-col">
                    <div class="bg-gradient-to-br from-emerald-50 to-emerald-100 dark:from-emerald-900/20 dark:to-emerald-800/20 rounded-xl p-4 border border-emerald-200 dark:border-emerald-700 flex-1">
                        <div class="flex items-center gap-3 mb-3">
                            <div class="w-10 h-10 rounded-lg bg-emerald-500 flex items-center justify-center">
                                <x-heroicon-o-check-badge class="w-5 h-5 text-white" />
                            </div>
                            <div class="text-sm font-medium text-emerald-800 dark:text-emerald-200">{{ __('Purchases') }}</div>
                        </div>
                        <div class="text-2xl font-bold text-emerald-900 dark:text-emerald-100" x-text="(funnel.purchases || 0).toLocaleString('ro-RO')"></div>
                        <div class="text-xs text-emerald-600 dark:text-emerald-400 mt-1" x-text="(funnel.checkout_to_purchase_rate || 0) + '% of checkouts'"></div>
                    </div>
                    {{-- Bar under card --}}
                    <div class="mt-2 flex flex-col items-center">
                        <div class="w-full h-16 bg-gray-100 dark:bg-gray-700 rounded-lg overflow-hidden flex items-end">
                            <div class="w-full bg-emerald-500 rounded-t-lg transition-all" :style="'height:' + Math.max(5, funnel.overall_conversion_rate || 0) + '%'"></div>
                        </div>
                        <span class="text-[10px] text-gray-500 mt-1" x-text="(funnel.overall_conversion_rate || 0) + '%'"></span>
                    </div>
                    <div class="hidden md:block absolute -right-3 top-1/3 -translate-y-1/2 text-gray-300 dark:text-gray-600 z-10">
                        <x-heroicon-s-chevron-right class="w-6 h-6" />
                    </div>
                </div>

                {{-- Summary Card --}}
                <div class="flex flex-col">
                    <div class="bg-gradient-to-br from-gray-800 to-gray-900 dark:from-gray-700 dark:to-gray-800 rounded-xl p-4 flex-1 flex flex-col justify-center">
                        <div class="text-center">
                            <div class="text-xs text-gray-400 mb-1">{{ __('Drop-off Rate') }}</div>
                            <div class="text-3xl font-bold text-white" x-text="(100 - (funnel.overall_conversion_rate || 0)).toFixed(1) + '%'"></div>
                            <div class="text-xs text-gray-400 mt-2">{{ __('visitors leave without buying') }}</div>
                            <div class="mt-3 pt-3 border-t border-gray-700">
                                <div class="text-xs text-emerald-400">{{ __('Biggest opportunity:') }}</div>
                                <div class="text-xs text-white font-medium mt-1" x-text="getBiggestDropoff()"></div>
                            </div>
                        </div>
                    </div>
                    {{-- Empty space for alignment --}}
                    <div class="mt-2 h-16"></div>
                    <div class="h-4"></div>
                </div>
            </div>
        </div>

        {{-- Milestones Timeline --}}
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 p-6 mb-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Campaign Milestones') }}</h2>
                <span class="text-xs text-gray-400" x-text="milestones.length + ' total'"></span>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <template x-for="m in milestones" :key="m.id">
                    <div @click="$wire.openMilestoneDetail(m.id)" class="milestone-card p-4 rounded-xl border border-gray-100 dark:border-gray-700 cursor-pointer hover:border-primary-200">
                        <div class="flex items-center gap-3 mb-3">
                            <div class="w-10 h-10 rounded-xl flex items-center justify-center" :class="getMilestoneIconClass(m.type)" :style="'color:' + getMilestoneColor(m.type)">
                                <span x-html="getMilestoneIcon(m.type, 20)"></span>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="text-sm font-semibold text-gray-900 dark:text-white truncate" x-text="m.title"></div>
                                <div class="text-xs text-gray-500" x-text="m.start_date"></div>
                            </div>
                        </div>
                        <div x-show="m.budget" class="grid grid-cols-2 gap-2 mb-3 text-xs">
                            <div class="p-2 bg-gray-50 dark:bg-gray-700 rounded-lg">
                                <div class="text-gray-500">{{ __('Budget') }}</div>
                                <div class="font-semibold text-gray-900 dark:text-white" x-text="formatCurrency(m.budget)"></div>
                            </div>
                            <div class="p-2 bg-emerald-50 dark:bg-emerald-900/20 rounded-lg">
                                <div class="text-gray-500">{{ __('Revenue') }}</div>
                                <div class="font-semibold text-emerald-600" x-text="formatCurrency(m.attributed_revenue || 0)"></div>
                            </div>
                        </div>
                        <div x-show="m.roi !== null && m.roi !== undefined" class="flex items-center justify-between p-2 rounded-lg" :class="(m.roi || 0) >= 0 ? 'bg-emerald-50 dark:bg-emerald-900/20' : 'bg-red-50 dark:bg-red-900/20'">
                            <span class="text-xs text-gray-600 dark:text-gray-400">{{ __('ROI') }}</span>
                            <span class="text-sm font-bold" :class="(m.roi || 0) >= 0 ? 'text-emerald-600' : 'text-red-600'" x-text="((m.roi || 0) >= 0 ? '+' : '') + (m.roi || 0) + '%'"></span>
                        </div>
                        <div x-show="m.impact && !m.budget" class="mt-2 flex items-center gap-1 text-xs text-emerald-600">
                            <x-heroicon-o-arrow-trending-up class="w-3 h-3" />
                            <span x-text="m.impact"></span>
                        </div>
                        <div x-show="!m.budget && !m.impact" class="text-xs text-gray-500 mt-2" x-text="m.description"></div>
                    </div>
                </template>
            </div>
        </div>

        {{-- Recent Sales --}}
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 p-6 mb-6">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Recent Sales') }}</h2>
                    <p class="text-xs text-gray-500">{{ __('Click buyer for journey details') }}</p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="border-b border-gray-100 dark:border-gray-700">
                            <th class="pb-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('Buyer') }}</th>
                            <th class="pb-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('Date') }}</th>
                            <th class="pb-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('Tickets') }}</th>
                            <th class="pb-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('Source') }}</th>
                            <th class="pb-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('Payment') }}</th>
                            <th class="pb-3 text-right text-xs font-medium text-gray-500 uppercase">{{ __('Amount') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="s in recentSales" :key="s.id">
                            <tr @click="$dispatch('open-buyer-journey', { orderId: s.id })" class="border-b border-gray-50 dark:border-gray-700 hover:bg-primary-50/50 dark:hover:bg-primary-900/10 cursor-pointer transition-colors">
                                <td class="py-3">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-full bg-gradient-to-br from-primary-200 to-primary-300 flex items-center justify-center text-xs font-semibold text-primary-700" x-text="s.initials"></div>
                                        <div>
                                            <div class="flex items-center gap-2">
                                                <span class="text-sm font-medium text-gray-800 dark:text-gray-200" x-text="s.name"></span>
                                                <span x-show="s.is_returning" class="px-1.5 py-0.5 text-[10px] font-medium bg-amber-100 text-amber-700 rounded-full">{{ __('Returning') }}</span>
                                            </div>
                                            <div class="text-xs text-gray-400" x-text="s.email"></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3 text-sm text-gray-600 dark:text-gray-400" x-text="s.date"></td>
                                <td class="py-3 text-sm text-gray-700 dark:text-gray-300" x-text="s.quantity + 'x ' + s.ticket_type"></td>
                                <td class="py-3">
                                    <span class="text-xs px-2 py-1 rounded-full" :class="getSourceClass(s.source)" x-text="s.source"></span>
                                </td>
                                <td class="py-3">
                                    <div class="flex items-center gap-1.5">
                                        <span x-text="s.payment_icon"></span>
                                        <span class="text-xs text-gray-600 dark:text-gray-400" x-text="s.payment_method"></span>
                                    </div>
                                </td>
                                <td class="py-3 text-right text-sm font-semibold text-gray-900 dark:text-white" x-text="formatCurrency(s.amount)"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Goals Section --}}
        @if(count($this->goals) > 0 || true)
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 p-6 mb-6">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Goals Progress') }}</h2>
                    <p class="text-xs text-gray-500">{{ __('Track your event targets') }}</p>
                </div>
                <button wire:click="openGoalModal" class="flex items-center gap-2 px-3 py-2 text-sm font-medium text-primary-600 hover:text-primary-700 hover:bg-primary-50 rounded-lg transition-colors">
                    <x-heroicon-o-plus class="w-4 h-4" />
                    {{ __('Add Goal') }}
                </button>
            </div>
            @if(count($this->goals) > 0)
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                @foreach($this->goals as $goal)
                <div class="p-4 rounded-xl border border-gray-100 dark:border-gray-700 hover:border-primary-200 transition-colors">
                    <div class="flex items-center justify-between mb-3">
                        <div class="flex items-center gap-2">
                            <div class="w-8 h-8 rounded-lg flex items-center justify-center
                                @if($goal['type'] === 'revenue') bg-emerald-100 text-emerald-600
                                @elseif($goal['type'] === 'tickets') bg-blue-100 text-blue-600
                                @elseif($goal['type'] === 'visitors') bg-cyan-100 text-cyan-600
                                @else bg-amber-100 text-amber-600 @endif">
                                @if($goal['type'] === 'revenue')
                                    <x-heroicon-o-currency-dollar class="w-4 h-4" />
                                @elseif($goal['type'] === 'tickets')
                                    <x-heroicon-o-ticket class="w-4 h-4" />
                                @elseif($goal['type'] === 'visitors')
                                    <x-heroicon-o-users class="w-4 h-4" />
                                @else
                                    <x-heroicon-o-chart-bar class="w-4 h-4" />
                                @endif
                            </div>
                            <div>
                                <div class="text-sm font-medium text-gray-900 dark:text-white">{{ $goal['type_label'] }}</div>
                                @if($goal['name'])
                                <div class="text-xs text-gray-500">{{ $goal['name'] }}</div>
                                @endif
                            </div>
                        </div>
                        <div class="flex items-center gap-1">
                            <button wire:click="openGoalModal({{ $goal['id'] }})" class="p-1 text-gray-400 hover:text-gray-600 transition-colors">
                                <x-heroicon-o-pencil class="w-3.5 h-3.5" />
                            </button>
                            <button wire:click="deleteGoal({{ $goal['id'] }})" wire:confirm="Are you sure you want to delete this goal?" class="p-1 text-gray-400 hover:text-red-500 transition-colors">
                                <x-heroicon-o-trash class="w-3.5 h-3.5" />
                            </button>
                        </div>
                    </div>
                    <div class="mb-2">
                        <div class="flex items-baseline gap-1">
                            <span class="text-xl font-bold text-gray-900 dark:text-white">{{ $goal['formatted_current'] }}</span>
                            <span class="text-xs text-gray-400">/ {{ $goal['formatted_target'] }}</span>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 mb-2">
                        <div class="flex-1 h-2 bg-gray-100 dark:bg-gray-700 rounded-full overflow-hidden">
                            <div class="h-full rounded-full transition-all duration-500
                                @if($goal['progress_percent'] >= 100) bg-emerald-500
                                @elseif($goal['progress_percent'] >= 75) bg-blue-500
                                @elseif($goal['progress_percent'] >= 50) bg-amber-500
                                @else bg-red-400 @endif"
                                style="width: {{ min($goal['progress_percent'], 100) }}%"></div>
                        </div>
                        <span class="text-xs font-medium text-gray-600 dark:text-gray-400">{{ number_format($goal['progress_percent'], 1) }}%</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] px-2 py-0.5 rounded-full font-medium
                            @if($goal['status'] === 'achieved') bg-emerald-100 text-emerald-700
                            @elseif($goal['status'] === 'on_track') bg-blue-100 text-blue-700
                            @elseif($goal['status'] === 'at_risk') bg-amber-100 text-amber-700
                            @elseif($goal['status'] === 'missed') bg-red-100 text-red-700
                            @else bg-gray-100 text-gray-600 @endif">
                            {{ ucfirst(str_replace('_', ' ', $goal['status'])) }}
                        </span>
                        @if($goal['days_remaining'] !== null && $goal['days_remaining'] > 0)
                        <span class="text-[10px] text-gray-400">{{ $goal['days_remaining'] }} days left</span>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>
            @else
            <div class="text-center py-8">
                <x-heroicon-o-flag class="w-12 h-12 mx-auto text-gray-300 mb-3" />
                <p class="text-gray-500 text-sm">{{ __('No goals set yet') }}</p>
                <p class="text-gray-400 text-xs">{{ __('Set targets to track your event\'s success') }}</p>
            </div>
            @endif
        </div>
        @endif

        {{-- Report Schedules Section --}}
        @if(count($this->reportSchedules) > 0)
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 p-6 mb-6">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Scheduled Reports') }}</h2>
                    <p class="text-xs text-gray-500">{{ __('Automated analytics reports') }}</p>
                </div>
                <button wire:click="openScheduleModal" class="flex items-center gap-2 px-3 py-2 text-sm font-medium text-primary-600 hover:text-primary-700 hover:bg-primary-50 rounded-lg transition-colors">
                    <x-heroicon-o-plus class="w-4 h-4" />
                    {{ __('Add Schedule') }}
                </button>
            </div>
            <div class="space-y-3">
                @foreach($this->reportSchedules as $schedule)
                <div class="flex items-center justify-between p-3 rounded-xl border border-gray-100 dark:border-gray-700">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-lg bg-primary-50 text-primary-600 flex items-center justify-center">
                            <x-heroicon-o-clock class="w-5 h-5" />
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="text-sm font-medium text-gray-900 dark:text-white">{{ $schedule['frequency_label'] }} Report</span>
                                <span class="text-[10px] px-2 py-0.5 rounded-full {{ $schedule['is_active'] ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-600' }}">
                                    {{ $schedule['is_active'] ? 'Active' : 'Paused' }}
                                </span>
                            </div>
                            <div class="text-xs text-gray-500">
                                {{ implode(', ', $schedule['recipients']) }}
                            </div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="text-xs text-gray-400">Next: {{ $schedule['next_send_at'] ?? 'Not scheduled' }}</span>
                        <button wire:click="sendTestReport({{ $schedule['id'] }})" class="p-1.5 text-gray-400 hover:text-primary-600 transition-colors" title="{{ __('Send Test') }}">
                            <x-heroicon-o-paper-airplane class="w-4 h-4" />
                        </button>
                        <button wire:click="toggleScheduleActive({{ $schedule['id'] }})" class="p-1.5 text-gray-400 hover:text-gray-600 transition-colors" title="{{ __('Toggle Active') }}">
                            @if($schedule['is_active'])
                            <x-heroicon-o-pause class="w-4 h-4" />
                            @else
                            <x-heroicon-o-play class="w-4 h-4" />
                            @endif
                        </button>
                        <button wire:click="openScheduleModal({{ $schedule['id'] }})" class="p-1.5 text-gray-400 hover:text-gray-600 transition-colors" title="{{ __('Edit') }}">
                            <x-heroicon-o-pencil class="w-4 h-4" />
                        </button>
                        <button wire:click="deleteSchedule({{ $schedule['id'] }})" wire:confirm="Delete this report schedule?" class="p-1.5 text-gray-400 hover:text-red-500 transition-colors" title="{{ __('Delete') }}">
                            <x-heroicon-o-trash class="w-4 h-4" />
                        </button>
                    </div>
                </div>
                @endforeach
            </div>
        </div>
        @endif

        {{-- Goal Modal --}}
        <div x-show="$wire.showGoalModal" x-transition class="fixed inset-0 z-50" x-cloak>
            <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" wire:click="$set('showGoalModal', false)"></div>
            <div class="fixed inset-0 flex items-center justify-center p-4">
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-lg max-h-[90vh] overflow-y-auto" @click.stop>
                    <div class="p-6 border-b border-gray-100 dark:border-gray-700">
                        <div class="flex items-center justify-between">
                            <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
                                {{ $this->editingGoalId ? 'Edit Goal' : 'Create Goal' }}
                            </h2>
                            <button wire:click="$set('showGoalModal', false)" class="p-2 text-gray-400 hover:text-gray-600 transition-colors">
                                <x-heroicon-o-x-mark class="w-5 h-5" />
                            </button>
                        </div>
                    </div>
                    <div class="p-6">
                        <form wire:submit="saveGoal" class="space-y-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('Goal Type') }}</label>
                                <select wire:model.live="goalData.type" class="p-2 w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm">
                                    <option value="revenue">{{ __('Revenue Target') }}</option>
                                    <option value="tickets">{{ __('Tickets Target') }}</option>
                                    <option value="visitors">{{ __('Visitors Target') }}</option>
                                    <option value="conversion_rate">{{ __('Conversion Rate Target') }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('Name (Optional)') }}</label>
                                <input type="text" wire:model="goalData.name" class="p-2 w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm" placeholder="{{ __('e.g., Q1 Revenue Goal') }}">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                                    Target Value
                                    @if($this->goalData['type'] === 'revenue')
                                    (RON)
                                    @elseif($this->goalData['type'] === 'conversion_rate')
                                    (%)
                                    @endif
                                </label>
                                <input type="number" wire:model="goalData.target_value" class="p-2 w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm" required min="0" step="any">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('Deadline (Optional)') }}</label>
                                <input type="date" wire:model="goalData.deadline" class="p-2 w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{{ __('Alert at milestones') }}</label>
                                <div class="flex flex-wrap gap-2">
                                    @foreach([25, 50, 75, 90, 100] as $threshold)
                                    <label class="inline-flex items-center gap-1.5">
                                        <input type="checkbox" wire:model="goalData.alert_thresholds" value="{{ $threshold }}" class="rounded border-gray-300 text-primary-600">
                                        <span class="text-sm text-gray-600 dark:text-gray-400">{{ $threshold }}%</span>
                                    </label>
                                    @endforeach
                                </div>
                            </div>
                            <div class="flex items-center gap-4">
                                <label class="inline-flex items-center gap-2">
                                    <input type="checkbox" wire:model="goalData.email_alerts" class="rounded border-gray-300 text-primary-600">
                                    <span class="text-sm text-gray-600 dark:text-gray-400">{{ __('Email Alerts') }}</span>
                                </label>
                                <label class="inline-flex items-center gap-2">
                                    <input type="checkbox" wire:model="goalData.in_app_alerts" class="rounded border-gray-300 text-primary-600">
                                    <span class="text-sm text-gray-600 dark:text-gray-400">{{ __('In-App Alerts') }}</span>
                                </label>
                            </div>
                            <div class="pt-4 flex justify-end gap-3">
                                <button type="button" wire:click="$set('showGoalModal', false)" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-lg transition-colors">
                                    {{ __('Cancel') }}
                                </button>
                                <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 rounded-lg transition-colors">
                                    {{ $this->editingGoalId ? 'Update Goal' : 'Create Goal' }}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        {{-- Export Modal --}}
        <div x-show="$wire.showExportModal" x-transition class="fixed inset-0 z-50" x-cloak>
            <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" wire:click="$set('showExportModal', false)"></div>
            <div class="fixed inset-0 flex items-center justify-center p-4">
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-md" @click.stop>
                    <div class="p-6 border-b border-gray-100 dark:border-gray-700">
                        <div class="flex items-center justify-between">
                            <h2 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Export Analytics') }}</h2>
                            <button wire:click="$set('showExportModal', false)" class="p-2 text-gray-400 hover:text-gray-600 transition-colors">
                                <x-heroicon-o-x-mark class="w-5 h-5" />
                            </button>
                        </div>
                    </div>
                    <div class="p-6 space-y-4">
                        <p class="text-sm text-gray-500">{{ __('Exportă datele de analiză pentru perioada aleasă (:period).', ['period' => $this->period]) }}</p>

                        <div class="grid grid-cols-3 gap-3">
                            <button wire:click="exportToCsv" class="flex flex-col items-center gap-2 p-4 rounded-xl border border-gray-200 dark:border-gray-700 hover:border-primary-300 hover:bg-primary-50/50 transition-colors">
                                <x-heroicon-o-table-cells class="w-8 h-8 text-emerald-600" />
                                <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('CSV') }}</span>
                            </button>
                            <button wire:click="exportToPdf" class="flex flex-col items-center gap-2 p-4 rounded-xl border border-gray-200 dark:border-gray-700 hover:border-primary-300 hover:bg-primary-50/50 transition-colors">
                                <x-heroicon-o-document class="w-8 h-8 text-red-600" />
                                <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('PDF') }}</span>
                            </button>
                            <button wire:click="exportSales" class="flex flex-col items-center gap-2 p-4 rounded-xl border border-gray-200 dark:border-gray-700 hover:border-primary-300 hover:bg-primary-50/50 transition-colors">
                                <x-heroicon-o-banknotes class="w-8 h-8 text-blue-600" />
                                <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Sales') }}</span>
                            </button>
                        </div>

                        <div class="pt-2">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{{ __('Include sections:') }}</label>
                            <div class="flex flex-wrap gap-2">
                                @foreach(['overview' => 'Overview', 'traffic' => 'Traffic', 'milestones' => 'Milestones', 'goals' => 'Goals', 'funnel' => 'Funnel'] as $key => $label)
                                <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-200 dark:border-gray-700 hover:bg-gray-50 transition-colors cursor-pointer">
                                    <input type="checkbox" wire:model="exportSections" value="{{ $key }}" class="rounded border-gray-300 text-primary-600">
                                    <span class="text-xs text-gray-600 dark:text-gray-400">{{ $label }}</span>
                                </label>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Schedule Modal --}}
        <div x-show="$wire.showScheduleModal" x-transition class="fixed inset-0 z-50" x-cloak>
            <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" wire:click="$set('showScheduleModal', false)"></div>
            <div class="fixed inset-0 flex items-center justify-center p-4">
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-lg max-h-[90vh] overflow-y-auto" @click.stop>
                    <div class="p-6 border-b border-gray-100 dark:border-gray-700">
                        <div class="flex items-center justify-between">
                            <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
                                {{ $this->editingScheduleId ? 'Edit Report Schedule' : 'Create Report Schedule' }}
                            </h2>
                            <button wire:click="$set('showScheduleModal', false)" class="p-2 text-gray-400 hover:text-gray-600 transition-colors">
                                <x-heroicon-o-x-mark class="w-5 h-5" />
                            </button>
                        </div>
                    </div>
                    <div class="p-6">
                        <form wire:submit="saveSchedule" class="space-y-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('Frequency') }}</label>
                                <select wire:model.live="scheduleData.frequency" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm">
                                    <option value="daily">{{ __('Daily') }}</option>
                                    <option value="weekly">{{ __('Weekly') }}</option>
                                    <option value="monthly">{{ __('Monthly') }}</option>
                                </select>
                            </div>
                            @if($this->scheduleData['frequency'] === 'weekly')
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('Day of Week') }}</label>
                                <select wire:model="scheduleData.day_of_week" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm">
                                    <option value="0">{{ __('Sunday') }}</option>
                                    <option value="1">{{ __('Monday') }}</option>
                                    <option value="2">{{ __('Tuesday') }}</option>
                                    <option value="3">{{ __('Wednesday') }}</option>
                                    <option value="4">{{ __('Thursday') }}</option>
                                    <option value="5">{{ __('Friday') }}</option>
                                    <option value="6">{{ __('Saturday') }}</option>
                                </select>
                            </div>
                            @endif
                            @if($this->scheduleData['frequency'] === 'monthly')
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('Day of Month') }}</label>
                                <select wire:model="scheduleData.day_of_month" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm">
                                    @for($i = 1; $i <= 28; $i++)
                                    <option value="{{ $i }}">{{ $i }}</option>
                                    @endfor
                                </select>
                            </div>
                            @endif
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('Send At') }}</label>
                                <input type="time" wire:model="scheduleData.send_at" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm" required>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('Recipients (one per line)') }}</label>
                                <textarea wire:model="scheduleData.recipients" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm" rows="2" placeholder="email@example.com"></textarea>
                                <p class="text-xs text-gray-400 mt-1">{{ __('Separate multiple emails with commas or new lines') }}</p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{{ __('Report Sections') }}</label>
                                <div class="flex flex-wrap gap-2">
                                    @foreach(['overview' => 'Overview', 'chart' => 'Chart', 'traffic' => 'Traffic', 'milestones' => 'Milestones', 'goals' => 'Goals', 'top_locations' => 'Locations', 'funnel' => 'Funnel'] as $key => $label)
                                    <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-200 dark:border-gray-700 hover:bg-gray-50 transition-colors cursor-pointer">
                                        <input type="checkbox" wire:model="scheduleData.sections" value="{{ $key }}" class="rounded border-gray-300 text-primary-600">
                                        <span class="text-xs text-gray-600 dark:text-gray-400">{{ $label }}</span>
                                    </label>
                                    @endforeach
                                </div>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('Attachment Format') }}</label>
                                <select wire:model="scheduleData.format" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm">
                                    <option value="email">{{ __('Email Only') }}</option>
                                    <option value="pdf">{{ __('Include PDF') }}</option>
                                    <option value="csv">{{ __('Include CSV') }}</option>
                                </select>
                            </div>
                            <div class="flex items-center gap-4">
                                <label class="inline-flex items-center gap-2">
                                    <input type="checkbox" wire:model="scheduleData.include_comparison" class="rounded border-gray-300 text-primary-600">
                                    <span class="text-sm text-gray-600 dark:text-gray-400">{{ __('Include Period Comparison') }}</span>
                                </label>
                                <label class="inline-flex items-center gap-2">
                                    <input type="checkbox" wire:model="scheduleData.is_active" class="rounded border-gray-300 text-primary-600">
                                    <span class="text-sm text-gray-600 dark:text-gray-400">{{ __('Active') }}</span>
                                </label>
                            </div>
                            <div class="pt-4 flex justify-end gap-3">
                                <button type="button" wire:click="$set('showScheduleModal', false)" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-lg transition-colors">
                                    {{ __('Cancel') }}
                                </button>
                                <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 rounded-lg transition-colors">
                                    {{ $this->editingScheduleId ? 'Update Schedule' : 'Create Schedule' }}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        {{-- Milestone Detail Modal --}}
        <div x-show="$wire.showMilestoneDetailModal" x-transition class="fixed inset-0 z-50" x-cloak>
            <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" wire:click="$set('showMilestoneDetailModal', false)"></div>
            <div class="fixed inset-0 flex items-center justify-center p-4">
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-lg max-h-[90vh] overflow-y-auto" @click.stop>
                    @if($this->selectedMilestone)
                    <div class="p-6 border-b border-gray-100 dark:border-gray-700">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl flex items-center justify-center" style="background-color: {{ $this->selectedMilestone['color'] }}20">
                                    <x-heroicon-o-megaphone class="w-5 h-5" style="color: {{ $this->selectedMilestone['color'] }}" />
                                </div>
                                <div>
                                    <h2 class="text-lg font-semibold text-gray-900 dark:text-white">{{ $this->selectedMilestone['title'] }}</h2>
                                    <p class="text-sm text-gray-500">{{ $this->selectedMilestone['label'] }}</p>
                                </div>
                            </div>
                            <button wire:click="$set('showMilestoneDetailModal', false)" class="p-2 text-gray-400 hover:text-gray-600 transition-colors">
                                <x-heroicon-o-x-mark class="w-5 h-5" />
                            </button>
                        </div>
                    </div>
                    <div class="p-6 space-y-6">
                        @if($this->selectedMilestone['description'])
                        <div>
                            <p class="text-sm text-gray-600 dark:text-gray-400">{{ $this->selectedMilestone['description'] }}</p>
                        </div>
                        @endif

                        <div class="flex items-center gap-4 p-4 rounded-xl bg-gray-50 dark:bg-gray-700/50">
                            <div class="flex-1">
                                <div class="text-xs text-gray-500 mb-1">{{ __('Start Date') }}</div>
                                <div class="font-medium text-gray-900 dark:text-white">{{ $this->selectedMilestone['start_date_formatted'] ?? 'N/A' }}</div>
                            </div>
                            <x-heroicon-o-arrow-right class="w-5 h-5 text-gray-400" />
                            <div class="flex-1">
                                <div class="text-xs text-gray-500 mb-1">{{ __('End Date') }}</div>
                                <div class="font-medium text-gray-900 dark:text-white">{{ $this->selectedMilestone['end_date_formatted'] ?? __('În desfășurare') }}</div>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div class="p-4 rounded-xl bg-blue-50 dark:bg-blue-900/20">
                                <div class="text-xs text-blue-600 dark:text-blue-400 mb-1">{{ __('Budget') }}</div>
                                <div class="text-xl font-bold text-blue-700 dark:text-blue-300">
                                    {{ number_format($this->selectedMilestone['budget'] ?? 0, 2) }} {{ $this->selectedMilestone['currency'] ?? 'RON' }}
                                </div>
                            </div>
                            <div class="p-4 rounded-xl bg-emerald-50 dark:bg-emerald-900/20">
                                <div class="text-xs text-emerald-600 dark:text-emerald-400 mb-1">{{ __('Revenue') }}</div>
                                <div class="text-xl font-bold text-emerald-700 dark:text-emerald-300">
                                    {{ number_format($this->selectedMilestone['attributed_revenue'] ?? 0, 2) }} RON
                                </div>
                            </div>
                            <div class="p-4 rounded-xl bg-purple-50 dark:bg-purple-900/20">
                                <div class="text-xs text-purple-600 dark:text-purple-400 mb-1">{{ __('Conversions') }}</div>
                                <div class="text-xl font-bold text-purple-700 dark:text-purple-300">
                                    {{ number_format($this->selectedMilestone['conversions'] ?? 0) }}
                                </div>
                            </div>
                            <div class="p-4 rounded-xl {{ ($this->selectedMilestone['roi'] ?? 0) >= 0 ? 'bg-green-50 dark:bg-green-900/20' : 'bg-red-50 dark:bg-red-900/20' }}">
                                <div class="text-xs {{ ($this->selectedMilestone['roi'] ?? 0) >= 0 ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400' }} mb-1">ROI</div>
                                <div class="text-xl font-bold {{ ($this->selectedMilestone['roi'] ?? 0) >= 0 ? 'text-green-700 dark:text-green-300' : 'text-red-700 dark:text-red-300' }}">
                                    {{ number_format($this->selectedMilestone['roi'] ?? 0, 1) }}%
                                </div>
                            </div>
                        </div>

                        @if(($this->selectedMilestone['cac'] ?? null) || ($this->selectedMilestone['targeting'] ?? null))
                        <div class="space-y-3">
                            @if($this->selectedMilestone['cac'] ?? null)
                            <div class="flex items-center justify-between p-3 rounded-lg bg-gray-50 dark:bg-gray-700/50">
                                <span class="text-sm text-gray-600 dark:text-gray-400">{{ __('Customer Acquisition Cost') }}</span>
                                <span class="font-medium text-gray-900 dark:text-white">{{ number_format($this->selectedMilestone['cac'], 2) }} RON</span>
                            </div>
                            @endif
                            @if($this->selectedMilestone['targeting'] ?? null)
                            <div class="p-3 rounded-lg bg-gray-50 dark:bg-gray-700/50">
                                <div class="text-xs text-gray-500 mb-1">{{ __('Targeting') }}</div>
                                <p class="text-sm text-gray-700 dark:text-gray-300">{{ $this->selectedMilestone['targeting'] }}</p>
                            </div>
                            @endif
                        </div>
                        @endif
                    </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Buyer Journey Modal --}}
        <div x-show="$wire.showBuyerJourneyModal" x-transition class="fixed inset-0 z-50" x-cloak>
            <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" wire:click="$set('showBuyerJourneyModal', false)"></div>
            <div class="fixed inset-0 flex items-center justify-center p-4">
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-y-auto" @click.stop>
                    @if($this->selectedBuyer)
                    <div class="p-6 border-b border-gray-100 dark:border-gray-700">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-3">
                                <div class="w-12 h-12 rounded-full bg-gradient-to-br from-primary-400 to-primary-600 flex items-center justify-center text-white font-bold text-lg">
                                    {{ $this->selectedBuyer['customer']['initials'] ?? 'U' }}
                                </div>
                                <div>
                                    <h2 class="text-lg font-semibold text-gray-900 dark:text-white">{{ $this->selectedBuyer['customer']['name'] ?? __('Client') }}</h2>
                                    <p class="text-sm text-gray-500">{{ $this->selectedBuyer['customer']['email'] ?? '' }}</p>
                                </div>
                            </div>
                            <button wire:click="$set('showBuyerJourneyModal', false)" class="p-2 text-gray-400 hover:text-gray-600 transition-colors">
                                <x-heroicon-o-x-mark class="w-5 h-5" />
                            </button>
                        </div>
                    </div>
                    <div class="p-6 space-y-6">
                        <div class="grid grid-cols-3 gap-4">
                            <div class="p-4 rounded-xl bg-emerald-50 dark:bg-emerald-900/20 text-center">
                                <div class="text-2xl font-bold text-emerald-700 dark:text-emerald-300">{{ number_format($this->selectedBuyer['purchase']['amount'] ?? 0, 2) }}</div>
                                <div class="text-xs text-emerald-600">{{ __('Amount (RON)') }}</div>
                            </div>
                            <div class="p-4 rounded-xl bg-blue-50 dark:bg-blue-900/20 text-center">
                                <div class="text-2xl font-bold text-blue-700 dark:text-blue-300">{{ $this->selectedBuyer['purchase']['quantity'] ?? 0 }}</div>
                                <div class="text-xs text-blue-600">{{ __('Tickets') }}</div>
                            </div>
                            <div class="p-4 rounded-xl bg-purple-50 dark:bg-purple-900/20 text-center">
                                <div class="text-2xl font-bold text-purple-700 dark:text-purple-300">{{ $this->selectedBuyer['timing']['sessions_count'] ?? 1 }}</div>
                                <div class="text-xs text-purple-600">{{ __('Sessions') }}</div>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div class="p-4 rounded-xl bg-gray-50 dark:bg-gray-700/50">
                                <div class="text-xs text-gray-500 mb-2">{{ __('Source') }}</div>
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-1 text-xs font-medium rounded-lg bg-primary-100 text-primary-700 dark:bg-primary-900/30 dark:text-primary-400">
                                        {{ $this->selectedBuyer['source']['channel'] ?? 'Direct' }}
                                    </span>
                                    @if($this->selectedBuyer['source']['campaign'] ?? null)
                                    <span class="text-xs text-gray-500">{{ $this->selectedBuyer['source']['campaign'] }}</span>
                                    @endif
                                </div>
                            </div>
                            <div class="p-4 rounded-xl bg-gray-50 dark:bg-gray-700/50">
                                <div class="text-xs text-gray-500 mb-2">{{ __('Device') }}</div>
                                <div class="flex items-center gap-2">
                                    @if(($this->selectedBuyer['device']['type'] ?? 'Desktop') === 'Mobile')
                                    <x-heroicon-o-device-phone-mobile class="w-4 h-4 text-gray-500" />
                                    @else
                                    <x-heroicon-o-computer-desktop class="w-4 h-4 text-gray-500" />
                                    @endif
                                    <span class="text-sm text-gray-700 dark:text-gray-300">{{ $this->selectedBuyer['device']['type'] ?? 'Desktop' }}</span>
                                    <span class="text-xs text-gray-400">{{ $this->selectedBuyer['device']['browser'] ?? '' }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div class="p-4 rounded-xl bg-gray-50 dark:bg-gray-700/50">
                                <div class="text-xs text-gray-500 mb-2">{{ __('Location') }}</div>
                                <div class="flex items-center gap-2">
                                    @php
                                        $buyerCc = strtoupper((string) ($this->selectedBuyer['location']['country_code'] ?? ''));
                                        if ($buyerCc === '' && ! empty($this->selectedBuyer['location']['flag'])) {
                                            // Flag emoji = two regional-indicator letters
                                            $buyerCc = implode('', array_map(fn ($ch) => ($o = mb_ord($ch)) >= 0x1F1E6 && $o <= 0x1F1FF ? chr($o - 0x1F1E6 + 65) : '', mb_str_split($this->selectedBuyer['location']['flag'])));
                                        }
                                    @endphp
                                    <span class="font-mono text-[11px] font-bold tracking-wide text-gray-600 dark:text-gray-300 px-1.5 py-0.5 rounded bg-gray-200 dark:bg-gray-600">{{ $buyerCc ?: '—' }}</span>
                                    <span class="text-sm text-gray-700 dark:text-gray-300">{{ $this->selectedBuyer['location']['city'] ?? __('Necunoscut') }}</span>
                                </div>
                            </div>
                            <div class="p-4 rounded-xl bg-gray-50 dark:bg-gray-700/50">
                                <div class="text-xs text-gray-500 mb-2">{{ __('Time to Purchase') }}</div>
                                <div class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ $this->selectedBuyer['timing']['time_to_purchase'] ?? 'N/A' }}</div>
                            </div>
                        </div>

                        @if(!empty($this->selectedBuyer['journey']))
                        <div>
                            <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-3">{{ __('Customer Journey') }}</h3>
                            <div class="relative pl-6 space-y-4">
                                <div class="absolute left-2 top-2 bottom-2 w-0.5 bg-gray-200 dark:bg-gray-600"></div>
                                @foreach($this->selectedBuyer['journey'] as $step)
                                <div class="relative flex items-start gap-3">
                                    <div class="absolute -left-4 w-4 h-4 rounded-full {{ ($step['type'] ?? '') === 'purchase' ? 'bg-emerald-500' : 'bg-gray-300 dark:bg-gray-500' }} ring-4 ring-white dark:ring-gray-800"></div>
                                    <div class="flex-1 p-3 rounded-lg bg-gray-50 dark:bg-gray-700/50">
                                        <div class="flex items-center justify-between">
                                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ $step['title'] ?? $step['type'] ?? 'Event' }}</span>
                                            <span class="text-xs text-gray-400">{{ $step['time'] ?? '' }}</span>
                                        </div>
                                        @if(!empty($step['description']))
                                        <p class="text-xs text-gray-500 mt-1">{{ $step['description'] }}</p>
                                        @endif
                                    </div>
                                </div>
                                @endforeach
                            </div>
                        </div>
                        @endif

                        @if($this->selectedBuyer['customer']['is_returning'] ?? false)
                        <div class="p-4 rounded-xl bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700">
                            <div class="flex items-center gap-2 mb-2">
                                <x-heroicon-s-star class="w-5 h-5 text-amber-500" />
                                <span class="font-medium text-amber-700 dark:text-amber-300">{{ __('Returning Customer') }}</span>
                            </div>
                            <div class="text-sm text-amber-600 dark:text-amber-400">
                                {{ $this->selectedBuyer['customer']['previous_purchases'] ?? 0 }} previous purchases •
                                {{ number_format($this->selectedBuyer['customer']['lifetime_value'] ?? 0, 2) }} RON lifetime value
                            </div>
                        </div>
                        @endif
                    </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Globe Modal - Using template x-if for proper DOM insertion --}}
        <template x-if="showGlobeModal">
            <div class="fixed inset-0" style="z-index: 99999;">
                <div class="fixed inset-0 bg-black/80 backdrop-blur-sm" @click="showGlobeModal = false"></div>
                <div class="fixed top-4 left-4 right-4 bottom-4 bg-slate-50 rounded-3xl overflow-hidden shadow-2xl" style="z-index: 100000;">
                    <div id="globeMapContainer" style="position: absolute; top: 0; left: 0; right: 0; bottom: 0; width: 100%; height: 100%; min-height: 400px; background: #f8fafc;"></div>

                {{-- Header Overlay --}}
                <div class="absolute top-0 left-0 right-0 p-6 bg-gradient-to-b from-slate-50 via-slate-50/80 to-transparent pointer-events-none" style="z-index: 1000;">
                    <div class="flex items-center justify-between pointer-events-auto">
                        <div class="flex items-center gap-4">
                            <div class="w-12 h-12 rounded-xl bg-slate-800 flex items-center justify-center">
                                <x-heroicon-o-globe-alt class="w-6 h-6 text-white" />
                            </div>
                            <div>
                                <h2 class="text-xl font-bold text-slate-800">{{ __('Live Visitors') }}</h2>
                                <p class="text-sm text-slate-500">{{ __('Real-time global activity') }}</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-4">
                            <div class="flex items-center gap-3 px-4 py-2 bg-white rounded-xl shadow-sm border border-slate-200">
                                <span class="relative flex h-3 w-3">
                                    <span class="pulse-ring absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                                    <span class="relative inline-flex rounded-full h-3 w-3 bg-emerald-500"></span>
                                </span>
                                <span class="text-lg font-bold text-slate-800" x-text="liveVisitors"></span>
                                <span class="text-sm text-slate-500">{{ __('online now') }}</span>
                            </div>
                            <button @click="showGlobeModal = false" class="p-3 bg-white hover:bg-slate-100 rounded-xl shadow-sm border border-slate-200 transition-colors">
                                <x-heroicon-o-x-mark class="w-5 h-5 text-slate-600" />
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Live Activity Panel (Bottom Left) --}}
                <div class="absolute bottom-6 left-6 w-80 bg-white/95 backdrop-blur-xl rounded-2xl shadow-lg border border-slate-200 overflow-hidden" style="z-index: 1000;">
                    <div class="p-4 border-b border-slate-200">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-semibold text-slate-800">{{ __('Live Activity') }}</span>
                            <span class="text-xs text-slate-400">{{ __('Last 5 minutes') }}</span>
                        </div>
                    </div>
                    <div class="p-2 max-h-64 overflow-y-auto">
                        <template x-for="(a, i) in liveActivities" :key="i">
                            <div class="flex items-center gap-3 p-2 rounded-lg hover:bg-slate-50 transition-colors">
                                <div class="w-8 h-8 rounded-full bg-slate-100 flex items-center justify-center font-mono text-[10px] font-bold text-slate-600" x-text="countryCode(a)"></div>
                                <div class="flex-1 min-w-0">
                                    <div class="text-sm text-slate-800 truncate" x-text="a.action"></div>
                                    <div class="text-xs text-slate-400" x-text="a.city + ', ' + a.country"></div>
                                </div>
                                <div class="text-xs text-slate-300" x-text="a.time"></div>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- Top Locations Panel (Bottom Right) --}}
                <div class="absolute bottom-6 right-6 w-64 bg-white/95 backdrop-blur-xl rounded-2xl shadow-lg border border-slate-200 p-4" style="z-index: 1000;">
                    <div class="text-sm font-semibold text-slate-800 mb-3">{{ __('Top Locations') }}</div>
                    <div class="space-y-2">
                        <template x-for="l in topLocations.slice(0, 5)" :key="l.city">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <span class="font-mono text-[10px] font-bold text-slate-500 w-6" x-text="countryCode(l)"></span>
                                    <span class="text-sm text-slate-600" x-text="l.city"></span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <div class="w-16 h-1.5 bg-slate-200 rounded-full overflow-hidden">
                                        <div class="h-full bg-emerald-500 rounded-full" :style="'width:' + (l.tickets / (topLocations[0]?.tickets || 1) * 100) + '%'"></div>
                                    </div>
                                    <span class="text-xs text-slate-400 w-8 text-right" x-text="l.tickets"></span>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </template>

    </div>

    @push('scripts')
    <script>
        function eventAnalyticsDashboard(initialData) {
            return {
                eventId: initialData.eventId,
                eventMode: initialData.eventMode,
                period: initialData.period,
                overview: initialData.overview,
                chartData: initialData.chartData,
                ticketPerformance: initialData.ticketPerformance,
                trafficSources: initialData.trafficSources,
                topLocations: initialData.topLocations,
                milestones: initialData.milestones,
                recentSales: initialData.recentSales,
                adCampaigns: initialData.adCampaigns,
                funnel: initialData.funnel,
                liveVisitors: initialData.liveVisitors,
                showGlobeModal: false,

                // Live activity feed for globe modal - use real data or fallback to demo
                liveActivities: initialData.liveActivity && initialData.liveActivity.length > 0
                    ? initialData.liveActivity
                    : [
                        {flag: '', action: @js(__('Niciun vizitator acum')), city: '-', country: '-', time: '-'},
                    ],

                // Globe marker data for the map
                globeData: initialData.globeData || [],

                chartMetrics: [
                    {key: 'revenue', label: @js(__('Revenue')), color: '#8b5cf6', active: true},
                    {key: 'tickets', label: @js(__('Tickets')), color: '#06b6d4', active: true},
                    {key: 'visits', label: @js(__('Vizite')), color: '#f59e0b', active: false}
                ],

                // Polling intervals for live visitor data
                globePollingInterval: null,
                liveCountPollingInterval: null,

                init() {
                    this.$nextTick(() => this.initCharts());

                    // Start permanent polling for live visitor count (every 15s)
                    if (this.eventMode === 'live') {
                        this.startLiveCountPolling();
                    }

                    // Watch for globe modal - use $nextTick to ensure x-if template is rendered
                    this.$watch('showGlobeModal', (value) => {
                        console.log('showGlobeModal changed to:', value);
                        if (value) {
                            // Use $nextTick to ensure template x-if has rendered the DOM
                            this.$nextTick(() => {
                                console.log('Calling initGlobe after $nextTick');
                                this.initGlobe();
                                // Start fast polling for full updates when modal is open
                                this.startGlobePolling();
                            });
                        } else {
                            // Stop fast polling when modal closes (count polling continues)
                            this.stopGlobePolling();
                        }
                    });
                },

                // Permanent polling for live count (runs always in live mode)
                startLiveCountPolling() {
                    this.stopLiveCountPolling();
                    // Poll every 15 seconds for the count
                    this.liveCountPollingInterval = setInterval(() => {
                        this.refreshLiveCount();
                    }, 15000);
                    console.log('Live count polling started (every 15s)');
                },

                stopLiveCountPolling() {
                    if (this.liveCountPollingInterval) {
                        clearInterval(this.liveCountPollingInterval);
                        this.liveCountPollingInterval = null;
                    }
                },

                async refreshLiveCount() {
                    try {
                        const data = await this.$wire.fetchLiveVisitorData();
                        if (data) {
                            this.liveVisitors = data.count || 0;
                            // Also update activity if not in modal (will be overwritten by fast polling if modal open)
                            if (!this.showGlobeModal) {
                                this.liveActivities = data.activity && data.activity.length > 0
                                    ? data.activity
                                    : [{flag: '🌍', action: 'No live visitors', city: '-', country: '-', time: '-'}];
                                this.globeData = data.globeData || [];
                            }
                            console.log('Live count updated:', data.count);
                        }
                    } catch (e) {
                        console.error('Failed to refresh live count:', e);
                    }
                },

                startGlobePolling() {
                    // Clear any existing interval
                    this.stopGlobePolling();
                    // Poll every 10 seconds
                    this.globePollingInterval = setInterval(() => {
                        this.refreshLiveData();
                    }, 10000);
                    console.log('Globe polling started (every 10s)');
                },

                stopGlobePolling() {
                    if (this.globePollingInterval) {
                        clearInterval(this.globePollingInterval);
                        this.globePollingInterval = null;
                        console.log('Globe polling stopped');
                    }
                },

                async refreshLiveData() {
                    try {
                        const data = await this.$wire.fetchLiveVisitorData();
                        if (data) {
                            this.liveVisitors = data.count || 0;
                            this.liveActivities = data.activity && data.activity.length > 0
                                ? data.activity
                                : [{flag: '🌍', action: 'No live visitors', city: '-', country: '-', time: '-'}];
                            this.globeData = data.globeData || [];

                            // Update map markers if map exists
                            if (window.globeMap && this.showGlobeModal) {
                                this.updateGlobeMarkers();
                            }
                            console.log('Live data refreshed:', data.count, 'visitors');
                        }
                    } catch (e) {
                        console.error('Failed to refresh live data:', e);
                    }
                },

                updateGlobeMarkers() {
                    if (!window.globeMap) return;

                    // Clear existing markers
                    window.globeMap.eachLayer((layer) => {
                        if (layer instanceof L.CircleMarker) {
                            window.globeMap.removeLayer(layer);
                        }
                    });

                    // Add new markers from updated globeData
                    const locations = this.globeData.map(v => ({
                        lat: v.lat,
                        lng: v.lng,
                        city: v.city || @js(__('Necunoscut')),
                        country: v.country || '',
                        time: v.time || '',
                    }));

                    locations.forEach(loc => {
                        if (loc.lat && loc.lng) {
                            L.circleMarker([loc.lat, loc.lng], {
                                radius: 12,
                                fillColor: '#10b981',
                                color: '#fff',
                                weight: 2,
                                opacity: 1,
                                fillOpacity: 0.8,
                            }).addTo(window.globeMap)
                              .bindPopup(`<b>${loc.city}</b>${loc.country ? ', ' + loc.country : ''}<br><span style="color:#10b981">Online ${loc.time}</span>`);
                        }
                    });

                    // Fit bounds if we have locations
                    if (locations.length > 0 && locations[0].lat) {
                        const bounds = L.latLngBounds(locations.map(l => [l.lat, l.lng]));
                        window.globeMap.fitBounds(bounds, { padding: [50, 50], maxZoom: 8 });
                    }
                },

                async changePeriod(newPeriod) {
                    if (this.period === newPeriod) return;
                    this.period = newPeriod;

                    try {
                        const data = await this.$wire.fetchDashboardData(newPeriod);
                        if (data) {
                            this.overview = data.overview || this.overview;
                            this.chartData = data.chartData || this.chartData;
                            this.ticketPerformance = data.ticketPerformance || this.ticketPerformance;
                            this.trafficSources = data.trafficSources || this.trafficSources;
                            this.topLocations = data.topLocations || this.topLocations;
                            this.milestones = data.milestones || this.milestones;
                            this.recentSales = data.recentSales || this.recentSales;
                            this.$nextTick(() => this.initCharts());
                        }
                    } catch (e) {
                        console.error('Failed to fetch dashboard data:', e);
                    }
                },

                async openBuyerJourney(orderId) {
                    this.$dispatch('open-buyer-journey', { orderId: orderId });
                },

                formatCurrency(v) {
                    if (!v) return '0 RON';
                    if (v >= 1000000) return (v / 1000000).toFixed(1) + 'M RON';
                    if (v >= 10000) return Math.round(v / 1000) + 'K RON';
                    if (v >= 1000) return (v / 1000).toFixed(1) + 'K RON';
                    return Math.round(v) + ' RON';
                },

                getTotalAdSpend() {
                    return this.adCampaigns.reduce((s, c) => s + (c.budget || 0), 0);
                },

                getBiggestDropoff() {
                    const f = this.funnel || {};
                    const dropoffs = [
                        { stage: 'View → Cart', rate: 100 - (f.view_to_cart_rate || 0) },
                        { stage: 'Cart → Checkout', rate: 100 - (f.cart_to_checkout_rate || 0) },
                        { stage: 'Checkout → Purchase', rate: 100 - (f.checkout_to_purchase_rate || 0) }
                    ];
                    const biggest = dropoffs.reduce((max, d) => d.rate > max.rate ? d : max, dropoffs[0]);
                    return biggest.stage + ' (-' + biggest.rate.toFixed(0) + '%)';
                },

                // AI Forecast functions - simple trend-based predictions
                getForecastRevenue(days) {
                    // Calculate average daily revenue from recent data
                    const recentData = this.chartData?.slice(-7) || [];
                    if (recentData.length === 0) return 0;

                    // Server values can be strings: "0" + "215.00" concatenated instead of adding up
                    const avgDaily = recentData.reduce((sum, d) => sum + (Number(d.revenue) || 0), 0) / recentData.length;
                    // Apply trend multiplier (slight growth assumption)
                    const trendMultiplier = 1.05;
                    return Math.round(avgDaily * this.forecastDays(days) * trendMultiplier);
                },

                getForecastTickets(days) {
                    // Calculate average daily tickets from recent data
                    const recentData = this.chartData?.slice(-7) || [];
                    if (recentData.length === 0) return 0;

                    const avgDaily = recentData.reduce((sum, d) => sum + (Number(d.tickets) || 0), 0) / recentData.length;
                    // Apply trend multiplier
                    const trendMultiplier = 1.03;
                    return Math.round(avgDaily * this.forecastDays(days) * trendMultiplier);
                },

                // Sales stop at the event: never forecast past it (an event today has 1 day left)
                // Two-letter country code instead of the flag emoji (from country_code, else read back from the flag)
                countryCode(x) {
                    const code = String(x?.country_code || '').trim().toUpperCase();
                    if (/^[A-Z]{2}$/.test(code)) return code;
                    const letters = [...String(x?.flag || '')].map((c) => c.codePointAt(0)).filter((p) => p >= 0x1F1E6 && p <= 0x1F1FF).map((p) => String.fromCharCode(p - 0x1F1E6 + 65)).join('');
                    return letters.length === 2 ? letters : '—';
                },

                forecastDays(days) {
                    const left = Number(this.overview?.event?.days_until);
                    return Number.isFinite(left) ? Math.max(1, Math.min(days, left + 1)) : days;
                },

                forecastLabel(days) {
                    const n = this.forecastDays(days);
                    if (n < days) return n === 1 ? @js(__('Până la eveniment (azi)')) : @js(__('Până la eveniment')) + ' (' + n + ' ' + @js(__('zile')) + ')';
                    return days === 3 ? @js(__('Next 3 Days')) : @js(__('Next 7 Days'));
                },

                getForecastConfidence(days) {
                    // Confidence decreases with longer forecast periods
                    const baseConfidence = 90;
                    const decayPerDay = 2;
                    return Math.max(60, Math.round(baseConfidence - (days * decayPerDay)));
                },

                toggleMetric(key) {
                    const m = this.chartMetrics.find(x => x.key === key);
                    if (m) {
                        if (this.chartMetrics.filter(x => x.active).length === 1 && m.active) return;
                        m.active = !m.active;
                        this.$nextTick(() => this.initCharts());
                    }
                },

                getMilestoneIconClass(type) {
                    const classes = {
                        'campaign_fb': 'bg-blue-100',
                        'campaign_google': 'bg-red-100',
                        'campaign_tiktok': 'bg-pink-100',
                        'campaign_instagram': 'bg-fuchsia-100',
                        'email': 'bg-amber-100',
                        'price': 'bg-emerald-100',
                        'announcement': 'bg-purple-100',
                        'press': 'bg-cyan-100',
                        'lineup': 'bg-rose-100',
                    };
                    return classes[type] || 'bg-gray-100';
                },

                getMilestoneColor(type) {
                    const colors = {
                        'campaign_fb': '#1877f2',
                        'campaign_google': '#ea4335',
                        'campaign_tiktok': '#000000',
                        'campaign_instagram': '#e4405f',
                        'campaign_other': '#6b7280',
                        'email': '#f59e0b',
                        'price': '#10b981',
                        'announcement': '#8b5cf6',
                        'press': '#3b82f6',
                        'lineup': '#ec4899',
                        'custom': '#6b7280',
                    };
                    return colors[type] || '#6b7280';
                },

                getMilestoneIcon(type, size = 16) {
                    // SVG heroicon paths for each milestone type
                    const paths = {
                        'campaign_fb': 'M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z', // Facebook
                        'campaign_google': 'M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z', // Search
                        'campaign_tiktok': 'M9 19V6l12-3v13M9 19c0 1.105-1.343 2-3 2s-3-.895-3-2 1.343-2 3-2 3 .895 3 2zm12-3c0 1.105-1.343 2-3 2s-3-.895-3-2 1.343-2 3-2 3 .895 3 2zM9 10l12-3', // Music
                        'campaign_instagram': 'M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z M12 17a4 4 0 1 0 0-8 4 4 0 0 0 0 8z', // Camera
                        'campaign_other': 'M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z', // Megaphone
                        'email': 'M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z', // Envelope
                        'price': 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z', // Currency
                        'announcement': 'M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z', // Megaphone
                        'press': 'M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z', // Newspaper
                        'lineup': 'M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 01-3-3V5a3 3 0 116 0v6a3 3 0 01-3 3z', // Microphone
                        'custom': 'M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z M15 11a3 3 0 11-6 0 3 3 0 016 0z', // Location pin
                    };
                    const path = paths[type] || paths['custom'];
                    return `<svg xmlns="http://www.w3.org/2000/svg" width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${path.split(' M').map((p, i) => `<path d="${i > 0 ? 'M' : ''}${p}"/>`).join('')}</svg>`;
                },

                getSourceClass(source) {
                    const classes = {
                        'Facebook': 'bg-blue-100 text-blue-700',
                        'Google': 'bg-red-100 text-red-700',
                        'Instagram': 'bg-pink-100 text-pink-700',
                        'TikTok': 'bg-purple-100 text-purple-700',
                        'Email': 'bg-amber-100 text-amber-700',
                        'Direct': 'bg-gray-100 text-gray-700',
                    };
                    return classes[source] || 'bg-green-100 text-green-700';
                },

                initCharts() {
                    const el = document.querySelector("#mainChart");
                    if (!el || typeof ApexCharts === 'undefined') return;

                    el.innerHTML = '';

                    const data = this.chartData || [];
                    const series = [];
                    const colors = [];
                    const yaxis = [];

                    this.chartMetrics.forEach((m, i) => {
                        if (m.active) {
                            series.push({
                                name: m.label,
                                type: m.key === 'tickets' ? 'column' : 'area',
                                data: data.map(d => d[m.key] || 0)
                            });
                            colors.push(m.color);
                            yaxis.push({
                                opposite: i > 0,
                                title: {text: m.label, style: {color: m.color, fontSize: '11px'}},
                                labels: {
                                    style: {colors: '#9ca3af', fontSize: '10px'},
                                    formatter: v => v >= 1000 ? (v / 1000).toFixed(0) + 'K' : v
                                }
                            });
                        }
                    });

                    const self = this;

                    // Build milestone lookup by date for tooltips
                    const milestonesOnDate = {};
                    (this.milestones || []).forEach(m => {
                        if (m.start_date) {
                            const milestoneDate = m.start_date.split('T')[0]; // "2026-01-14"
                            const dateIndex = data.findIndex(d => d.raw_date === milestoneDate);
                            if (dateIndex >= 0) {
                                const dateKey = data[dateIndex]?.date; // Use display format as key
                                if (!milestonesOnDate[dateKey]) milestonesOnDate[dateKey] = [];
                                milestonesOnDate[dateKey].push(m);
                            }
                        }
                    });

                    // Build milestone annotations for the chart with type-specific colors
                    const milestoneAnnotations = (this.milestones || [])
                        .filter(m => m.start_date)
                        .map(m => {
                            const milestoneDate = m.start_date.split('T')[0]; // "2026-01-14"
                            const dateIndex = data.findIndex(d => d.raw_date === milestoneDate);
                            if (dateIndex === -1) return null;

                            const color = self.getMilestoneColor(m.type);

                            return {
                                x: data[dateIndex]?.date,
                                borderColor: color,
                                borderWidth: 2,
                                strokeDashArray: 0,
                                label: {
                                    borderColor: color,
                                    borderWidth: 0,
                                    borderRadius: 6,
                                    style: {
                                        color: '#fff',
                                        background: color,
                                        fontSize: '10px',
                                        fontWeight: 600,
                                        padding: { left: 8, right: 8, top: 4, bottom: 4 }
                                    },
                                    text: (m.title?.substring(0, 18) || '') + (m.title?.length > 18 ? '...' : ''),
                                    position: 'top',
                                    offsetY: -8
                                }
                            };
                        })
                        .filter(Boolean);

                    new ApexCharts(el, {
                        chart: {
                            type: 'line',
                            height: 300,
                            toolbar: {show: false},
                            fontFamily: 'Inter',
                            animations: {enabled: true, speed: 400}
                        },
                        series: series,
                        colors: colors,
                        annotations: {
                            xaxis: milestoneAnnotations
                        },
                        stroke: {curve: 'smooth', width: series.map(s => s.type === 'column' ? 0 : 2.5)},
                        fill: {
                            type: series.map(s => s.type === 'column' ? 'solid' : 'gradient'),
                            gradient: {shadeIntensity: 1, opacityFrom: 0.4, opacityTo: 0.1}
                        },
                        plotOptions: {bar: {borderRadius: 4, columnWidth: '40%'}},
                        dataLabels: {enabled: false},
                        xaxis: {
                            categories: data.map(d => d.date),
                            labels: {style: {colors: '#9ca3af', fontSize: '10px'}},
                            axisBorder: {show: false},
                            axisTicks: {show: false}
                        },
                        yaxis: yaxis,
                        grid: {borderColor: '#f1f5f9'},
                        legend: {show: false},
                        tooltip: {
                            shared: true,
                            intersect: false,
                            custom: function(opts) {
                                const d = data[opts.dataPointIndex];
                                let h = '<div style="background:#fff;border-radius:12px;box-shadow:0 10px 40px rgba(0,0,0,.15);padding:14px;font-size:12px;min-width:220px;"><div style="font-weight:600;color:#1f2937;margin-bottom:10px;">' + (d.full_date || d.date) + '</div>';
                                self.chartMetrics.forEach(m => {
                                    if (m.active) {
                                        h += '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;"><div style="display:flex;align-items:center;gap:6px;"><div style="width:8px;height:8px;border-radius:50%;background:' + m.color + ';"></div><span style="color:#6b7280;">' + m.label + '</span></div><span style="font-weight:600;color:#1f2937;">' + (m.key === 'revenue' ? self.formatCurrency(d[m.key]) : (d[m.key] || 0).toLocaleString('ro-RO')) + '</span></div>';
                                    }
                                });

                                // Check for milestones on this date
                                const dateMilestones = milestonesOnDate[d.date] || [];
                                if (dateMilestones.length > 0) {
                                    h += '<div style="margin-top:12px;padding-top:12px;border-top:1px solid #e5e7eb;">';
                                    dateMilestones.forEach(m => {
                                        const color = self.getMilestoneColor(m.type);
                                        const icon = self.getMilestoneIcon(m.type);
                                        h += '<div style="margin-bottom:10px;padding:10px;background:#f9fafb;border-radius:8px;border-left:3px solid ' + color + ';">';
                                        h += '<div style="display:flex;align-items:center;gap:6px;margin-bottom:6px;"><span style="font-size:14px;">' + icon + '</span><span style="font-weight:600;color:#1f2937;">' + m.title + '</span></div>';

                                        // Show metrics for ad campaigns
                                        if (m.budget) {
                                            h += '<div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;font-size:11px;">';
                                            h += '<div><span style="color:#6b7280;">' + @js(__('Buget:')) + '</span> <span style="font-weight:600;">' + self.formatCurrency(m.budget) + '</span></div>';
                                            h += '<div><span style="color:#6b7280;">' + @js(__('Revenue:')) + '</span> <span style="font-weight:600;color:#10b981;">' + self.formatCurrency(m.attributed_revenue || 0) + '</span></div>';
                                            if (m.conversions) {
                                                h += '<div><span style="color:#6b7280;">' + @js(__('Conversii:')) + '</span> <span style="font-weight:600;">' + m.conversions + '</span></div>';
                                            }
                                            if (m.cac) {
                                                h += '<div><span style="color:#6b7280;">CAC:</span> <span style="font-weight:600;">' + self.formatCurrency(m.cac) + '</span></div>';
                                            }
                                            if (m.roi !== null && m.roi !== undefined) {
                                                const roiColor = m.roi >= 0 ? '#10b981' : '#ef4444';
                                                h += '<div style="grid-column:span 2;"><span style="color:#6b7280;">ROI:</span> <span style="font-weight:700;color:' + roiColor + ';">' + (m.roi >= 0 ? '+' : '') + m.roi + '%</span></div>';
                                            }
                                            h += '</div>';
                                        }

                                        // Show impact for non-campaign milestones
                                        if (m.impact && !m.budget) {
                                            h += '<div style="font-size:11px;color:#10b981;font-weight:500;">' + m.impact + '</div>';
                                        }

                                        h += '</div>';
                                    });
                                    h += '</div>';
                                }

                                return h + '</div>';
                            }
                        }
                    }).render();
                },

                openGlobeModal() {
                    this.showGlobeModal = true;
                },

                initGlobe(retryCount = 0) {
                    const container = document.getElementById('globeMapContainer');
                    console.log('initGlobe called, retryCount:', retryCount, 'container:', container);

                    // Check if Leaflet is loaded
                    if (typeof L === 'undefined') {
                        console.warn('Leaflet not loaded yet, retrying...', retryCount);
                        if (retryCount < 10) {
                            setTimeout(() => this.initGlobe(retryCount + 1), 200);
                        }
                        return;
                    }

                    // Check if container exists (with x-if, it may take a moment to appear in DOM)
                    if (!container) {
                        console.warn('Globe container not found, retrying...', retryCount);
                        if (retryCount < 15) {
                            setTimeout(() => this.initGlobe(retryCount + 1), 100);
                        }
                        return;
                    }

                    // Remove existing map if any
                    if (window.globeMap) {
                        try {
                            window.globeMap.remove();
                        } catch (e) {
                            console.warn('Error removing old map:', e);
                        }
                        window.globeMap = null;
                    }

                    try {
                        const map = L.map(container, {
                            center: [46, 20],
                            zoom: 5,
                            zoomControl: true,
                            attributionControl: false
                        });

                        L.tileLayer('https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png', {
                            subdomains: 'abcd',
                            maxZoom: 19
                        }).addTo(map);

                        window.globeMap = map;

                        // Add markers from live globe data (real visitors) or topLocations as fallback
                        let locations = [];

                        if (this.globeData && this.globeData.length > 0) {
                            // Use real live visitor data
                            locations = this.globeData.map(v => ({
                                lat: v.lat,
                                lng: v.lng,
                                city: v.city || @js(__('Necunoscut')),
                                country: v.country || '',
                                time: v.time || '',
                                isLive: true
                            }));
                        } else if (this.topLocations && this.topLocations.length > 0) {
                            // Fallback to topLocations
                            locations = this.topLocations.slice(0, 10).map(l => ({
                                lat: l.lat || null,
                                lng: l.lng || null,
                                city: l.city,
                                visitors: l.tickets,
                                isLive: false
                            })).filter(l => l.lat && l.lng);
                        }

                        // No demo data fallback - show empty map if no real data

                        locations.forEach(loc => {
                            if (loc.lat && loc.lng) {
                                const marker = L.circleMarker([loc.lat, loc.lng], {
                                    radius: loc.isLive ? 12 : Math.max(8, Math.min(25, (loc.visitors || 1) / 2)),
                                    fillColor: loc.isLive ? '#10b981' : '#6366f1',
                                    color: '#fff',
                                    weight: 2,
                                    opacity: 1,
                                    fillOpacity: loc.isLive ? 0.8 : 0.6,
                                    className: loc.isLive ? 'live-marker-pulse' : ''
                                }).addTo(map);

                                const popupContent = loc.isLive
                                    ? `<b>${loc.city}</b>${loc.country ? ', ' + loc.country : ''}<br><span class="text-emerald-600">Online ${loc.time}</span>`
                                    : `<b>${loc.city}</b><br>${loc.visitors || 0} tickets sold`;
                                marker.bindPopup(popupContent);
                            }
                        });

                        // Force map to recalculate size after container is visible
                        setTimeout(() => {
                            map.invalidateSize();
                            // Fit bounds to markers if we have locations
                            if (locations.length > 0 && locations[0].lat) {
                                const bounds = L.latLngBounds(locations.map(l => [l.lat, l.lng]));
                                map.fitBounds(bounds, { padding: [50, 50] });
                            }
                        }, 200);

                        console.log('Globe map initialized successfully');
                    } catch (e) {
                        console.error('Error initializing globe map:', e);
                    }
                }
            };
        }
    </script>
    @endpush
</x-filament-panels::page>
