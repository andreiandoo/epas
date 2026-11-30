<x-filament-panels::page>
    <div class="ep-ob space-y-6">

        {{-- Rezumat sold: total vânzări și din ce se compune (plătit + POS + în procesare + sold) --}}
        @php
            $fmt = fn ($v) => number_format((float) $v, 2, ',', '.');
            // Currency of the marketplace (all balances are in it).
            $cur = $organizer->marketplaceClient?->currency ?? 'RON';
            $total = (float) $summary['total_sales'];
            $negative = $summary['available'] < -0.004;
            $parts = [
                ['key' => 'paid', 'label' => __('Plătit de AmBilet'), 'value' => $summary['paid'], 'color' => '#3b82f6', 'text' => 'text-blue-600 dark:text-blue-400',
                 'hint' => __('Deconturi marcate finalizate + avansuri.')],
                ['key' => 'pos', 'label' => __('Încasat direct (POS)'), 'value' => $summary['pos'], 'color' => '#8b5cf6', 'text' => 'text-gray-900 dark:text-white',
                 'hint' => __('Vândut la ușă: banii sunt deja la organizator. Comisionul POS se facturează separat.')],
                ['key' => 'pending', 'label' => __('În procesare'), 'value' => $summary['pending'], 'color' => '#f59e0b', 'text' => 'text-yellow-600 dark:text-yellow-400',
                 'hint' => __('Deconturi aprobate, încă nemarcate finalizate. Marchează-le din Lista deconturi după plată.')],
                ['key' => 'available', 'label' => __('Sold disponibil'), 'value' => $summary['available'], 'color' => $negative ? '#ef4444' : '#10b981',
                 'text' => $negative ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400',
                 'hint' => $negative
                    ? __('Negativ: s-a plătit mai mult decât vânzările — diferența se recuperează din vânzările următoare.')
                    : __('Vânzări pentru care nu s-a emis încă decont.')],
            ];
            $barBase = collect($parts)->sum(fn ($p) => max(0, (float) $p['value']));
        @endphp
        <section class="ep-ob-card p-5" aria-label="{{ __('Rezumat sold') }}">
            <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
                <div>
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Total vânzări (net)') }}</p>
                    <p class="text-2xl font-bold text-gray-900 dark:text-white tabular-nums">{{ $fmt($total) }} {{ $cur }}</p>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Calculat la :time · se actualizează la 5 minute sau din „Reîmprospătează”.', ['time' => $summary['computed_at']]) }}</p>
            </div>

            @if($barBase > 0.004)
                <div class="mt-4 flex h-2.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-700" role="img"
                     aria-label="{{ collect($parts)->map(fn ($p) => $p['label'] . ' ' . $fmt($p['value']) . ' ' . $cur)->implode(', ') }}">
                    @foreach($parts as $p)
                        @if((float) $p['value'] > 0.004)
                            <div style="width: {{ round(max(0, (float) $p['value']) / $barBase * 100, 3) }}%; background: {{ $p['color'] }};" title="{{ $p['label'] }}: {{ $fmt($p['value']) }} {{ $cur }}"></div>
                        @endif
                    @endforeach
                </div>
            @endif

            <dl class="ep-ob-tiles">
                @foreach($parts as $p)
                    <div class="ep-ob-tile">
                        <dt>
                            <span class="ep-ob-dot" style="background: {{ $p['color'] }};" aria-hidden="true"></span>
                            {{ $p['label'] }}
                        </dt>
                        <dd class="ep-ob-tile-v {{ $p['text'] }}">{{ $fmt($p['value']) }} {{ $cur }}</dd>
                        <dd class="ep-ob-tile-h">{{ $p['hint'] }}</dd>
                    </div>
                @endforeach
            </dl>

            <p class="mt-4 text-xs text-gray-500 dark:text-gray-400">
                {{ __('Plătit') }} {{ $fmt($summary['paid']) }} + POS {{ $fmt($summary['pos']) }} + {{ __('în procesare') }} {{ $fmt($summary['pending']) }} + {{ __('sold') }} {{ $fmt($summary['available']) }} = <span class="font-semibold text-gray-700 dark:text-gray-200">{{ $fmt($summary['paid'] + $summary['pos'] + $summary['pending'] + $summary['available']) }} {{ $cur }}</span> {{ __('(total vânzări)') }}
            </p>
        </section>

        {{-- Avansuri --}}
        @if($advances->isNotEmpty())
            <div x-data="{ open: false }" class="ep-ob-card overflow-hidden">
                <button type="button" x-on:click="open = !open" x-bind:aria-expanded="open" class="w-full px-6 py-4 flex flex-wrap items-center justify-between gap-2 text-left" x-bind:class="open ? 'border-b border-gray-200 dark:border-gray-700' : ''">
                    <h3 class="text-base font-semibold text-gray-900 dark:text-white flex items-center gap-2">
                        <x-heroicon-o-arrow-trending-up class="w-5 h-5 text-gray-400" />
                        {{ __('Avansuri') }}
                        <span class="text-sm font-normal text-gray-500 dark:text-gray-400">({{ $advances->count() }})</span>
                    </h3>
                    <span class="flex items-center gap-3">
                        <span class="text-sm {{ $advanceOpen > 0 ? 'text-amber-600 dark:text-amber-400 font-semibold' : 'text-gray-500 dark:text-gray-400' }}">
                            {{ __('Avans nedecontat:') }} {{ number_format($advanceOpen, 2, ',', '.') }} {{ $cur }}
                        </span>
                        <x-heroicon-o-chevron-down class="w-5 h-5 text-gray-400 flex-shrink-0 transition-transform" x-bind:class="open ? 'rotate-180' : ''" />
                    </span>
                </button>
                <div x-show="open" x-cloak>
                <p class="px-6 pt-3 text-xs text-gray-500 dark:text-gray-400">
                    {{ __('Avansul se scade din sold la înregistrare. Deconturile pe eveniment aprobate după aceea se compensează automat din el, cel mai vechi avans întâi; la plată se transferă doar restul.') }}
                </p>
                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700 mt-3">
                    <thead class="ep-ob-thead">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('Avans') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('Plătit la') }}</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('Sumă') }}</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('Compensat') }}</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('Rămas') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('Compensat în deconturile') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach($advances as $advance)
                            <tr>
                                <td class="px-6 py-3 text-sm font-mono">
                                    <a href="{{ url('/marketplace/payouts/' . $advance->id) }}" class="text-primary-600 hover:text-primary-500 dark:text-primary-400 hover:underline">{{ $advance->reference }}</a>
                                    @if($advance->payment_reference)
                                        <div class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 font-sans">{{ __('Ref:') }} {{ $advance->payment_reference }}</div>
                                    @endif
                                </td>
                                <td class="px-6 py-3 text-sm text-gray-600 dark:text-gray-300">{{ \App\Support\MarketplaceTz::fmt($advance->completed_at ?? $advance->created_at, 'd.m.Y', fallback: '') }}</td>
                                <td class="px-6 py-3 text-sm text-right font-medium text-gray-900 dark:text-white">{{ number_format((float) $advance->amount, 2, ',', '.') }} {{ $cur }}</td>
                                <td class="px-6 py-3 text-sm text-right text-gray-600 dark:text-gray-300">{{ number_format((float) $advance->advance_used, 2, ',', '.') }} {{ $cur }}</td>
                                <td class="px-6 py-3 text-sm text-right font-semibold {{ $advance->advance_remaining > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-gray-400' }}">{{ number_format((float) $advance->advance_remaining, 2, ',', '.') }} {{ $cur }}</td>
                                <td class="px-6 py-3 text-xs text-gray-600 dark:text-gray-300">
                                    @forelse($advance->allocationsFromAdvance as $alloc)
                                        @php
                                            $allocEvent = $alloc->payout?->event;
                                            $allocTitle = $allocEvent ? (is_array($allocEvent->title) ? ($allocEvent->title['ro'] ?? $allocEvent->title['en'] ?? (reset($allocEvent->title) ?: null)) : $allocEvent->title) : null;
                                        @endphp
                                        <div>
                                            <a href="{{ url('/marketplace/payouts/' . $alloc->payout_id) }}" class="font-mono text-primary-600 dark:text-primary-400 hover:underline">{{ $alloc->payout?->decont_series ?? $alloc->payout?->reference ?? ('#' . $alloc->payout_id) }}</a>
                                            @if($allocTitle) · {{ $allocTitle }} @endif
                                            · {{ number_format((float) $alloc->amount, 2, ',', '.') }} {{ $cur }}
                                        </div>
                                    @empty
                                        <span class="text-gray-400">{{ __('Încă necompensat') }}</span>
                                    @endforelse
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
            </div>
        @endif

        {{-- Bank Info: same source as the advance form (bank accounts table, then the old columns) --}}
        @php
            $primaryBank = \DB::table('marketplace_organizer_bank_accounts')
                ->where('marketplace_organizer_id', $organizer->id)
                ->orderByDesc('is_primary')
                ->orderByDesc('id')
                ->first();
            $bankName = $primaryBank->bank_name ?? $organizer->bank_name;
            $bankIban = $primaryBank->iban ?? $organizer->iban;
        @endphp
        @if($bankName || $bankIban)
            <div class="ep-ob-card p-4">
                <div class="flex items-center gap-3">
                    <x-heroicon-o-building-library class="w-5 h-5 text-gray-400" />
                    <div class="flex gap-6 text-sm">
                        @if($bankName)
                            <div>
                                <span class="text-gray-500 dark:text-gray-400">{{ __('Bancă:') }}</span>
                                <span class="font-medium text-gray-900 dark:text-white">{{ $bankName }}</span>
                            </div>
                        @endif
                        @if($bankIban)
                            <div>
                                <span class="text-gray-500 dark:text-gray-400">{{ __('IBAN:') }}</span>
                                <span class="font-mono font-medium text-gray-900 dark:text-white">{{ $bankIban }}</span>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        {{-- Sold pe eveniment --}}
        @php
            $th = 'px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400';
            $td = 'px-4 py-3 text-sm text-right whitespace-nowrap';
            $hasPos = $eventRows->contains(fn ($r) => abs($r['pos_net'] ?? 0) > 0.004);
        @endphp
        <div x-data="{ open: false }" class="ep-ob-card overflow-hidden">
            <button type="button" x-on:click="open = !open" x-bind:aria-expanded="open" class="w-full px-6 py-4 flex items-center justify-between gap-4 text-left" x-bind:class="open ? 'border-b border-gray-200 dark:border-gray-700' : ''">
                <div>
                    <h3 class="text-base font-semibold text-gray-900 dark:text-white flex items-center gap-2">
                        <x-heroicon-o-calendar class="w-5 h-5 text-gray-400" />
                        {{ __('Sold pe eveniment') }}
                        <span class="text-sm font-normal text-gray-500 dark:text-gray-400">({{ $eventRows->count() }})</span>
                    </h3>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('Brut − comision − reduceri − taxe peste preț (asigurare, card cultural) = net. Net − plătit − în procesare = sold. Comisionul inclus facturat separat nu se scade: organizatorul îl primește în transfer și îl plătește pe factură.') }}@if($hasPos) {{ __('Vânzările POS le-a încasat organizatorul la ușă: nu intră în net și nici în sold.') }}@endif</p>
                </div>
                <x-heroicon-o-chevron-down class="w-5 h-5 text-gray-400 flex-shrink-0 transition-transform" x-bind:class="open ? 'rotate-180' : ''" />
            </button>
            <div x-show="open" x-cloak>
            @if($eventRows->isEmpty())
                <div class="text-center py-8">
                    <x-heroicon-o-chart-bar class="mx-auto h-10 w-10 text-gray-400" />
                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">{{ __('Nu există încă vânzări.') }}</p>
                </div>
            @else
                <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                    <thead class="ep-ob-thead">
                        <tr>
                            <th class="{{ $th }} text-left">{{ __('Eveniment') }}</th>
                            <th class="{{ $th }} text-right">{{ __('Brut') }}</th>
                            <th class="{{ $th }} text-right">{{ __('Comision') }}</th>
                            <th class="{{ $th }} text-right">{{ __('Reduceri') }}</th>
                            <th class="{{ $th }} text-right">{{ __('Taxe peste preț') }}</th>
                            <th class="{{ $th }} text-right">{{ __('Net') }}</th>
                            <th class="{{ $th }} text-right">{{ __('Plătit') }}</th>
                            <th class="{{ $th }} text-right">{{ __('În procesare') }}</th>
                            <th class="{{ $th }} text-right">{{ __('Sold') }}</th>
                            @if($hasPos)
                                <th class="{{ $th }} text-right" title="{{ __('Net din vânzări POS, încasat direct de organizator. Informativ, nu intră în sold.') }}">{{ __('POS (la organizator)') }}</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach($eventRows as $row)
                            <tr>
                                <td class="px-4 py-3 text-sm">
                                    <a href="{{ url('/marketplace/events/' . $row['id'] . '/edit') }}" class="font-medium text-primary-600 hover:text-primary-500 dark:text-primary-400 hover:underline">{{ $row['title'] }}</a>
                                    @if($row['is_past'])
                                        <span class="ml-1 px-1.5 py-0.5 text-[10px] font-semibold rounded bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300">{{ __('Încheiat') }}</span>
                                    @endif
                                    <div class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ implode(' - ', array_filter([$row['date'], $row['venue'], $row['city']])) }}</div>
                                </td>
                                <td class="{{ $td }} text-gray-900 dark:text-white">{{ number_format((float) $row['revenue'], 2, ',', '.') }}</td>
                                <td class="{{ $td }} text-red-600 dark:text-red-400">
                                    {{ $row['commission'] > 0 ? '−' : '' }}{{ number_format((float) $row['commission'], 2, ',', '.') }}
                                    @if(($row['commission_invoiced'] ?? 0) > 0.004)
                                        <div class="text-[11px] font-normal text-gray-500 dark:text-gray-400">{{ number_format((float) $row['commission_invoiced'], 2, ',', '.') }} {{ __('facturat separat') }}</div>
                                    @endif
                                </td>
                                <td class="{{ $td }} text-red-600 dark:text-red-400">{{ $row['discount'] > 0 ? '−' : '' }}{{ number_format((float) $row['discount'], 2, ',', '.') }}</td>
                                <td class="{{ $td }} text-red-600 dark:text-red-400">{{ $row['extras'] > 0 ? '−' : '' }}{{ number_format((float) $row['extras'], 2, ',', '.') }}</td>
                                <td class="{{ $td }} font-medium text-gray-900 dark:text-white">{{ number_format((float) $row['net'], 2, ',', '.') }}</td>
                                <td class="{{ $td }} text-blue-600 dark:text-blue-400">{{ number_format((float) $row['paid'], 2, ',', '.') }}</td>
                                <td class="{{ $td }} text-yellow-600 dark:text-yellow-400">{{ number_format((float) $row['pending'], 2, ',', '.') }}</td>
                                <td class="{{ $td }} font-semibold {{ $row['balance'] < -0.004 ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400' }}">
                                    {{ number_format((float) $row['balance'], 2, ',', '.') }}
                                    @if($row['balance'] < -0.004)
                                        <div class="text-[11px] font-normal">{{ __('de regularizat') }}</div>
                                    @endif
                                </td>
                                @if($hasPos)
                                    <td class="{{ $td }} text-gray-500 dark:text-gray-400">{{ abs($row['pos_net'] ?? 0) > 0.004 ? number_format((float) $row['pos_net'], 2, ',', '.') : '—' }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="ep-ob-thead text-sm">
                        <tr>
                            <td class="px-4 py-3 font-semibold text-gray-900 dark:text-white">{{ __('Total evenimente') }}</td>
                            <td class="{{ $td }} font-semibold text-gray-900 dark:text-white">{{ number_format((float) $eventRows->sum('revenue'), 2, ',', '.') }}</td>
                            <td class="{{ $td }} font-semibold text-red-600 dark:text-red-400">−{{ number_format((float) $eventRows->sum('commission'), 2, ',', '.') }}</td>
                            <td class="{{ $td }} font-semibold text-red-600 dark:text-red-400">−{{ number_format((float) $eventRows->sum('discount'), 2, ',', '.') }}</td>
                            <td class="{{ $td }} font-semibold text-red-600 dark:text-red-400">−{{ number_format((float) $eventRows->sum('extras'), 2, ',', '.') }}</td>
                            <td class="{{ $td }} font-semibold text-gray-900 dark:text-white">{{ number_format((float) $eventRows->sum('net'), 2, ',', '.') }}</td>
                            <td class="{{ $td }} font-semibold text-blue-600 dark:text-blue-400">{{ number_format((float) $eventRows->sum('paid'), 2, ',', '.') }}</td>
                            <td class="{{ $td }} font-semibold text-yellow-600 dark:text-yellow-400">{{ number_format((float) $eventRows->sum('pending'), 2, ',', '.') }}</td>
                            <td class="{{ $td }} font-semibold text-gray-900 dark:text-white">{{ number_format((float) $eventRows->sum('balance'), 2, ',', '.') }}</td>
                            @if($hasPos)
                                <td class="{{ $td }} font-semibold text-gray-500 dark:text-gray-400">{{ number_format((float) $eventRows->sum('pos_net'), 2, ',', '.') }}</td>
                            @endif
                        </tr>
                        @if($orgWidePaid > 0 || $orgWidePending > 0)
                            <tr>
                                <td class="px-4 py-2 text-gray-600 dark:text-gray-300" colspan="6">{{ __('Plăți fără eveniment (avansuri, deconturi multi-eveniment)') }}</td>
                                <td class="{{ $td }} text-blue-600 dark:text-blue-400">{{ number_format((float) $orgWidePaid, 2, ',', '.') }}</td>
                                <td class="{{ $td }} text-yellow-600 dark:text-yellow-400">{{ number_format((float) $orgWidePending, 2, ',', '.') }}</td>
                                <td class="{{ $td }} text-gray-600 dark:text-gray-300">−{{ number_format((float) $orgWidePaid + $orgWidePending, 2, ',', '.') }}</td>
                                @if($hasPos)<td></td>@endif
                            </tr>
                        @endif
                        @if($advanceOffset > 0.004)
                            <tr>
                                <td class="px-4 py-2 text-gray-600 dark:text-gray-300" colspan="8">{{ __('Deconturi acoperite din avans (avansul e numărat o singură dată)') }}</td>
                                <td class="{{ $td }} text-gray-600 dark:text-gray-300">+{{ number_format((float) $advanceOffset, 2, ',', '.') }}</td>
                                @if($hasPos)<td></td>@endif
                            </tr>
                        @endif
                        @if($orgWidePaid > 0 || $orgWidePending > 0 || $advanceOffset > 0.004)
                            <tr>
                                <td class="px-4 py-3 font-semibold text-gray-900 dark:text-white" colspan="8">{{ __('Sold disponibil') }}</td>
                                <td class="{{ $td }} font-semibold text-gray-900 dark:text-white">{{ number_format((float) $summary['available'], 2, ',', '.') }}</td>
                                @if($hasPos)<td></td>@endif
                            </tr>
                        @endif
                    </tfoot>
                </table>
                </div>
            @endif
            </div>
        </div>

        {{-- Payout History --}}
        {{-- Starea deschis/închis ține minte peste re-randări (ex. după Finalizează). --}}
        <div wire:key="payouts-list-panel"
             x-data="{ open: !!(window.__epPayoutsOpen || {})[{{ (int) $this->organizer?->id }}] }"
             x-init="$watch('open', v => { (window.__epPayoutsOpen ??= {})[{{ (int) $this->organizer?->id }}] = v })"
             data-payouts-panel
             class="ep-ob-card overflow-hidden">
            <button type="button" x-on:click="open = !open" x-bind:aria-expanded="open" class="w-full px-6 py-4 flex items-center justify-between gap-4 text-left" x-bind:class="open ? 'border-b border-gray-200 dark:border-gray-700' : ''">
                <h3 class="text-base font-semibold text-gray-900 dark:text-white flex items-center gap-2">
                    <x-heroicon-o-banknotes class="w-5 h-5 text-gray-400" />
                    {{ __('Lista deconturi') }}
                    <span class="text-sm font-normal text-gray-500 dark:text-gray-400">({{ $payouts->count() }})</span>
                </h3>
                <x-heroicon-o-chevron-down class="w-5 h-5 text-gray-400 flex-shrink-0 transition-transform" x-bind:class="open ? 'rotate-180' : ''" />
            </button>
            <div x-show="open" x-cloak>
            @if($payouts->isEmpty())
                <div class="text-center py-8">
                    <x-heroicon-o-banknotes class="mx-auto h-10 w-10 text-gray-400" />
                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">{{ __('Nu există încă deconturi.') }}</p>
                </div>
            @else
                <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                    <thead class="ep-ob-thead">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400" style="min-width:16rem">{{ __('Eveniment') }}</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('Referință') }}</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('Sumă') }}</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('Referință plată') }}</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('Creat') }}</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('Finalizat') }}</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('Acțiuni') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach($payouts as $payout)
                            @php
                                $ev = $payout->event;
                                $evTitle = null;
                                $evDate = null;
                                $evVenue = null;
                                $evCity = null;
                                if ($ev) {
                                    $t = $ev->title;
                                    $evTitle = is_array($t) ? ($t['ro'] ?? $t['en'] ?? (reset($t) ?: null)) : $t;
                                    $evDate = $ev->start_date?->format('d.m.Y');
                                    if ($ev->venue) {
                                        $vn = $ev->venue->name;
                                        $evVenue = is_array($vn) ? ($vn['ro'] ?? $vn['en'] ?? (reset($vn) ?: null)) : $vn;
                                        $evCity = $ev->venue->city ?: null;
                                    }
                                    // Event date - venue - city, only the parts we have
                                    $metaParts = array_filter([$evDate, $evVenue, $evCity]);
                                    $evMeta = implode(' - ', $metaParts);
                                }
                            @endphp
                            <tr wire:key="payout-row-{{ $payout->id }}">
                                <td class="px-4 py-3 text-sm">
                                    @if($ev)
                                        <a href="{{ url('/marketplace/events/' . $ev->id . '/edit') }}" class="font-medium text-primary-600 hover:text-primary-500 dark:text-primary-400 dark:hover:text-primary-300 hover:underline">
                                            {{ $evTitle ?? (__('Eveniment') . ' #' . $ev->id) }}
                                        </a>
                                        @if(!empty($evMeta))
                                            <div class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ $evMeta }}</div>
                                        @endif
                                    @elseif($payout->isAdvance())
                                        <span class="px-2 py-0.5 text-xs font-semibold rounded-full bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-300">{{ __('Avans') }}</span>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-sm font-mono whitespace-nowrap">
                                    {{-- Seria AmBilet întâi, cu link; referința internă dedesubt. --}}
                                    @if($payout->decont_series)
                                        <a href="{{ url('/marketplace/payouts/' . $payout->id) }}" class="text-base font-semibold text-primary-600 hover:text-primary-500 dark:text-primary-400 dark:hover:text-primary-300 hover:underline">{{ $payout->decont_series }}</a>
                                        @if($payout->reference)
                                            <div class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ $payout->reference }}</div>
                                        @endif
                                    @else
                                        <a href="{{ url('/marketplace/payouts/' . $payout->id) }}" class="text-primary-600 hover:text-primary-500 dark:text-primary-400 dark:hover:text-primary-300 hover:underline">{{ $payout->reference ?: ('#' . $payout->id) }}</a>
                                    @endif
                                    @php
                                        $statusColors = [
                                            'pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/50 dark:text-yellow-300',
                                            'approved' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-300',
                                            'processing' => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/50 dark:text-indigo-300',
                                            'completed' => 'bg-green-100 text-green-800 dark:bg-green-900/50 dark:text-green-300',
                                            'rejected' => 'bg-red-100 text-red-800 dark:bg-red-900/50 dark:text-red-300',
                                            'cancelled' => 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300',
                                        ];
                                        $color = $statusColors[$payout->status] ?? $statusColors['cancelled'];
                                    @endphp
                                    <div class="mt-1"><span class="inline-block px-2 py-0.5 text-xs font-sans font-semibold rounded-full {{ $color }}">
                                        {{ __(['pending' => 'În așteptare', 'approved' => 'Aprobat', 'processing' => 'În procesare', 'completed' => 'Finalizat', 'rejected' => 'Respins', 'cancelled' => 'Anulat'][$payout->status] ?? ucfirst($payout->status)) }}
                                    </span></div>
                                </td>
                                <td class="px-4 py-3 text-sm text-right font-medium text-gray-900 dark:text-white whitespace-nowrap">
                                    @php
                                        // Comision inclus facturat separat: organizatorul primește brutul.
                                        $shownAmount = (float) $payout->amount + (float) ($payout->invoiced_commission_amount ?? 0);
                                    @endphp
                                    {{ number_format($shownAmount, 2, ',', '.') }} {{ $payout->currency ?? 'RON' }}
                                    @if((float) ($payout->advance_covered ?? 0) > 0)
                                        <div class="text-xs font-normal text-amber-600 dark:text-amber-400 mt-0.5">{{ __('din avans:') }} −{{ number_format((float) $payout->advance_covered, 2, ',', '.') }}</div>
                                        <div class="text-xs font-normal text-gray-500 dark:text-gray-400">{{ __('de plată:') }} {{ number_format(max(0, $shownAmount - (float) $payout->advance_covered), 2, ',', '.') }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-sm text-gray-600 dark:text-gray-300">
                                    {{ $payout->payment_reference ?? '-' }}
                                </td>
                                <td class="px-4 py-3 text-sm text-gray-600 dark:text-gray-300">
                                    <span class="whitespace-nowrap">{{ \App\Support\MarketplaceTz::fmt($payout->created_at, 'd.m.Y', fallback: '') }}</span>
                                </td>
                                <td class="px-4 py-3 text-sm text-gray-600 dark:text-gray-300">
                                    <span class="whitespace-nowrap">{{ \App\Support\MarketplaceTz::fmt($payout->completed_at, 'd.m.Y', fallback: '-') }}</span>
                                </td>
                                <td class="px-4 py-3 text-sm text-right whitespace-nowrap">
                                    @if($payout->canBeCompleted())
                                        {{-- Finalizare rapidă: referința e opțională, Enter sau butonul
                                             finalizează, rândul se actualizează pe loc. --}}
                                        <div style="display:inline-flex;flex-direction:column;align-items:flex-end;gap:.375rem" data-quick-row="{{ $payout->id }}">
                                            <input type="text"
                                                   wire:model="payRefs.{{ $payout->id }}"
                                                   wire:keydown.enter.prevent="quickComplete({{ $payout->id }})"
                                                   data-quick-ref="{{ $payout->id }}"
                                                   placeholder="{{ __('Referință plată (opțional)') }}"
                                                   maxlength="255"
                                                   class="ep-quick-ref">
                                            <button type="button"
                                                    wire:click="quickComplete({{ $payout->id }})"
                                                    wire:loading.attr="disabled"
                                                    wire:target="quickComplete({{ $payout->id }})"
                                                    title="{{ __('Marchează plătit') }}"
                                                    class="ep-quick-btn">
                                                <span wire:loading.remove wire:target="quickComplete({{ $payout->id }})">{{ __('Finalizează') }}</span>
                                                <span wire:loading wire:target="quickComplete({{ $payout->id }})">…</span>
                                            </button>
                                        </div>
                                    @elseif($payout->isCompleted())
                                        {{ ($this->editPaymentReferenceAction)(['payout' => $payout->id]) }}
                                    @elseif($payout->isPending())
                                        <a href="{{ url('/marketplace/payouts/' . $payout->id) }}" class="text-xs text-gray-500 hover:underline dark:text-gray-400" title="{{ __('Decontul trebuie aprobat înainte de a fi finalizat') }}">{{ __('Aprobă întâi') }}</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
            @endif
            </div>
        </div>

    </div>

    {{-- După finalizarea rapidă, focusul trece pe referința următorului decont
         de finalizat, fără să se miște pagina. --}}
    <style>
        .ep-ob-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; }
        .dark .ep-ob-card { background: #12161c; border-color: #232a35; }
        .ep-ob section.ep-ob-card { padding: 20px; }
        .ep-ob .ep-ob-thead { background: transparent; }
        .ep-ob table thead th { font-weight: 500; font-size: 12px; white-space: nowrap; }
        .ep-ob-tiles { margin: 16px 0 0; display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px; }
        .ep-ob-tile { min-width: 0; border: 1px solid #e5e7eb; border-radius: 10px; padding: 12px 14px; }
        .dark .ep-ob-tile { border-color: #232a35; }
        .ep-ob-tile dt { display: flex; align-items: center; gap: 8px; font-size: 12px; color: #6b7280; }
        .dark .ep-ob-tile dt { color: #8b95a3; }
        .ep-ob-dot { width: 9px; height: 9px; border-radius: 999px; flex: none; display: inline-block; }
        .ep-ob-tile-v { margin: 6px 0 0; font-size: 19px; font-weight: 700; font-variant-numeric: tabular-nums; }
        .ep-ob-tile-h { margin: 4px 0 0; font-size: 12px; line-height: 1.4; color: #6b7280; }
        .dark .ep-ob-tile-h { color: #8b95a3; }
        .ep-quick-ref { width: 11rem; padding: .25rem .5rem; font-size: .75rem; border-radius: .5rem; border: 1px solid rgba(107,114,128,.4); background: #fff; color: #111827; }
        .ep-quick-ref:focus { outline: 2px solid rgba(37,99,235,.5); outline-offset: 0; border-color: rgb(37,99,235); }
        .dark .ep-quick-ref { background: rgba(255,255,255,.05); color: #f9fafb; border-color: rgba(255,255,255,.2); }
        .ep-quick-btn { display: inline-flex; align-items: center; padding: .25rem .65rem; font-size: .75rem; font-weight: 600; border-radius: .5rem; background: #16a34a; color: #fff; }
        .ep-quick-btn:hover { background: #15803d; }
        .ep-quick-btn:disabled { opacity: .5; }
    </style>
    <script>
        (() => {
            if (window.__epQuickPayoutFocus) return;
            window.__epQuickPayoutFocus = true;
            let order = [];
            document.addEventListener('focusin', (e) => {
                if (e.target?.matches?.('[data-quick-ref]')) {
                    order = [...document.querySelectorAll('[data-quick-ref]')].map((el) => el.dataset.quickRef);
                }
            });
            window.addEventListener('ep-payout-completed', (e) => {
                const id = String(e.detail?.id ?? '');
                const list = order.length ? order : [...document.querySelectorAll('[data-quick-ref]')].map((el) => el.dataset.quickRef);
                const next = list.slice(list.indexOf(id) + 1);
                requestAnimationFrame(() => {
                    for (const nid of next) {
                        const el = document.querySelector('[data-quick-ref="' + nid + '"]');
                        if (el) { el.focus({ preventScroll: true }); break; }
                    }
                });
            });

            // La finalizare (rapidă sau din modal) pagina rămâne la rândul la care era.
            const hookScroll = () => {
                if (!window.Livewire?.hook) return false;
                window.Livewire.hook('commit', ({ commit, succeed }) => {
                    const calls = (commit?.calls || []).map((c) => c.method);
                    if (!calls.some((m) => m === 'quickComplete' || m === 'callMountedAction')) return;
                    if (!document.querySelector('[data-payouts-panel]')) return;
                    const y = window.scrollY;
                    succeed(() => {
                        requestAnimationFrame(() => requestAnimationFrame(() => {
                            if (Math.abs(window.scrollY - y) > 1) window.scrollTo({ top: y, behavior: 'instant' });
                        }));
                    });
                });
                return true;
            };
            if (!hookScroll()) document.addEventListener('livewire:init', hookScroll, { once: true });
        })();
    </script>
</x-filament-panels::page>
