<x-filament-panels::page>
    @include('filament.marketplace.event-pages.styles')

    <div class="ep-ev space-y-4">
        {{-- Month navigation --}}
        <div class="ep-ev-card flex items-center justify-between gap-3">
            <x-filament::button wire:click="previousMonth" color="gray" icon="heroicon-o-chevron-left" size="sm">
                {{ __('Luna anterioară') }}
            </x-filament::button>
            <h2 class="ep-ev-card-t text-center">{{ $monthLabel }}</h2>
            <x-filament::button wire:click="nextMonth" color="gray" icon="heroicon-o-chevron-right" icon-position="after" size="sm">
                {{ __('Luna următoare') }}
            </x-filament::button>
        </div>

        {{-- Legend --}}
        <div class="ep-ev-legend">
            <span><b class="bg-green-100 border-green-300 dark:bg-green-900/40 dark:border-green-700"></b> {{ __('Disponibil') }}</span>
            <span><b class="bg-amber-100 border-amber-300 dark:bg-amber-900/40 dark:border-amber-700"></b> {{ __('Limitat (<30%)') }}</span>
            <span><b class="bg-red-100 border-red-300 dark:bg-red-900/40 dark:border-red-700"></b> {{ __('Sold out') }}</span>
            <span><b class="bg-gray-200 border-gray-300 dark:bg-gray-700 dark:border-gray-600"></b> {{ __('Închis') }}</span>
        </div>

        {{-- Capacity grid --}}
        <div class="ep-ev-card ep-ev-card--flush overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="bg-gray-50 dark:bg-gray-800">
                        <th class="px-3 py-2 text-left font-semibold text-gray-600 dark:text-gray-300 sticky left-0 bg-gray-50 dark:bg-gray-800 z-10 min-w-[120px]">{{ __('Tip bilet') }}</th>
                        @foreach($days as $day)
                            <th class="px-2 py-2 text-center font-medium text-gray-500 dark:text-gray-400 min-w-[70px] {{ $day['is_past'] ? 'opacity-50' : '' }}">
                                <div class="text-xs text-gray-400">{{ $day['weekday'] }}</div>
                                <div>{{ $day['label'] }}</div>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($ticketTypes as $tt)
                        <tr class="border-t border-gray-100 dark:border-gray-700">
                            <td class="px-3 py-2 font-medium text-gray-700 dark:text-gray-200 sticky left-0 bg-white dark:bg-gray-900 z-10">
                                {{ $tt->name }}
                                <div class="text-xs text-gray-400">{{ number_format($tt->price, 2) }} {{ $tt->currency ?? 'RON' }} | {{ __("Cap") }}: {{ $tt->daily_capacity }}</div>
                            </td>
                            @foreach($days as $day)
                                @php
                                    $cell = $day['ticket_types'][$tt->id] ?? null;
                                    $capacity = $cell['capacity'] ?? $tt->daily_capacity;
                                    $sold = $cell['sold'] ?? 0;
                                    $reserved = $cell['reserved'] ?? 0;
                                    $available = max(0, $capacity - $sold - $reserved);
                                    $isClosed = $cell['is_closed'] ?? false;
                                    $priceOverride = $cell['price_override'] ?? null;

                                    $bgClass = 'bg-white dark:bg-gray-900';
                                    if (!$day['is_open'] || $isClosed) {
                                        $bgClass = 'bg-gray-100 dark:bg-gray-800';
                                    } elseif ($available <= 0) {
                                        $bgClass = 'bg-red-50 dark:bg-red-900/20';
                                    } elseif ($capacity > 0 && ($available / $capacity) < 0.3) {
                                        $bgClass = 'bg-amber-50 dark:bg-amber-900/20';
                                    } else {
                                        $bgClass = 'bg-green-50 dark:bg-green-900/20';
                                    }
                                @endphp
                                <td class="px-1 py-1 text-center {{ $bgClass }} {{ $day['is_past'] ? 'opacity-40' : '' }}">
                                    @if(!$day['is_open'] || $isClosed)
                                        <div class="text-xs text-gray-400">
                                            @if($isClosed)
                                                <button wire:click="toggleClosed('{{ $day['date'] }}', {{ $tt->id }})" class="hover:text-blue-500" title="{{ __('Click pentru a deschide') }}">
                                                    {{ __('Închis') }}
                                                </button>
                                            @else
                                                —
                                            @endif
                                        </div>
                                    @else
                                        <div class="text-xs font-semibold {{ $available <= 0 ? 'text-red-600' : 'text-gray-700 dark:text-gray-200' }}">
                                            {{ $sold }}/{{ $capacity }}
                                        </div>
                                        @if($priceOverride)
                                            <div class="text-[10px] text-purple-600">{{ number_format($priceOverride, 0) }} {{ $tt->currency ?? 'RON' }}</div>
                                        @endif
                                        @if(!$day['is_past'])
                                            <div class="flex gap-0.5 justify-center mt-0.5">
                                                <button wire:click="toggleClosed('{{ $day['date'] }}', {{ $tt->id }})" class="text-[10px] text-gray-400 hover:text-red-500" title="{{ __('Închide') }}">✕</button>
                                            </div>
                                        @endif
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Totals row --}}
        <div class="ep-ev-card text-sm ep-ev-mute">
            <strong>{{ __('Total bilete vândute luna aceasta:') }}</strong>
            <span class="font-semibold" style="color:var(--ev-text)">{{ collect($days)->flatMap(fn($d) => collect($d['ticket_types'])->pluck('sold'))->sum() }}</span>
        </div>
    </div>
</x-filament-panels::page>
