<x-filament-panels::page>
    @include('filament.marketplace.comms.c4-styles')
    <div class="ep-c4">
    @if ($activeView === 'list')
        {{-- Campaign List --}}
        <div class="space-y-4">
            <div class="flex justify-between items-center">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white ep-c4-h">{{ __('Campaniile tale SMS') }}</h2>
                <x-filament::button wire:click="switchToCreate" icon="heroicon-o-plus">
                    {{ __('Campanie nouă') }}
                </x-filament::button>
            </div>

            @if ($campaigns->isEmpty())
                <div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 p-8 text-center">
                    <div class="text-gray-400 mb-2">
                        <x-heroicon-o-megaphone class="w-12 h-12 mx-auto" />
                    </div>
                    <p class="text-gray-500 dark:text-gray-400">{{ __('Nu ai nicio campanie SMS încă.') }}</p>
                    <p class="text-sm text-gray-400 mt-1">{{ __('Creează prima campanie pentru a trimite SMS-uri promoționale.') }}</p>
                </div>
            @else
                <div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 overflow-hidden">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700">
                            <tr>
                                <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ __('Nume') }}</th>
                                <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ __('Status') }}</th>
                                <th class="px-4 py-3 text-right font-medium text-gray-600 dark:text-gray-300">{{ __('Audiență') }}</th>
                                <th class="px-4 py-3 text-right font-medium text-gray-600 dark:text-gray-300">{{ __('Trimise') }}</th>
                                <th class="px-4 py-3 text-right font-medium text-gray-600 dark:text-gray-300">{{ __('Cost') }}</th>
                                <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ __('Programat') }}</th>
                                <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ __('Creat') }}</th>
                                <th class="px-4 py-3 text-center font-medium text-gray-600 dark:text-gray-300">{{ __('Acțiuni') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            @foreach ($campaigns as $campaign)
                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                    <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">{{ $campaign->name }}</td>
                                    <td class="px-4 py-3">
                                        @php
                                            $statusColors = [
                                                'draft' => 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300',
                                                'scheduled' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/50 dark:text-blue-300',
                                                'sending' => 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/50 dark:text-yellow-300',
                                                'sent' => 'bg-green-100 text-green-700 dark:bg-green-900/50 dark:text-green-300',
                                                'failed' => 'bg-red-100 text-red-700 dark:bg-red-900/50 dark:text-red-300',
                                                'cancelled' => 'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-400',
                                            ];
                                            $statusLabels = [
                                                'draft' => __('Ciornă'),
                                                'scheduled' => __('Programat'),
                                                'sending' => __('Se trimite...'),
                                                'sent' => __('Trimis'),
                                                'failed' => __('Eșuat'),
                                                'cancelled' => __('Anulat'),
                                            ];
                                        @endphp
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $statusColors[$campaign->status] ?? $statusColors['draft'] }}">
                                            {{ $statusLabels[$campaign->status] ?? $campaign->status }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-right text-gray-600 dark:text-gray-400">
                                        {{ $campaign->audience_with_phone ?? 0 }} / {{ $campaign->total_audience ?? 0 }}
                                    </td>
                                    <td class="px-4 py-3 text-right text-gray-600 dark:text-gray-400">
                                        @if ($campaign->status === 'sent')
                                            <span class="text-green-600 dark:text-green-400">{{ $campaign->sms_sent ?? 0 }}</span>
                                            @if ($campaign->sms_failed > 0)
                                                / <span class="text-red-500">{{ $campaign->sms_failed }} eșuate</span>
                                            @endif
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right text-gray-600 dark:text-gray-400">
                                        @if ($campaign->total_cost > 0)
                                            {{ number_format($campaign->total_cost, 2) }} €
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-400">
                                        {{ $campaign->scheduled_at ? $campaign->scheduled_at->format('d.m.Y H:i') : '—' }}
                                    </td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-400">
                                        {{ \App\Support\MarketplaceTz::fmt($campaign->created_at, 'd.m.Y H:i', fallback: '') }}
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        @if ($campaign->status === 'draft')
                                            <div class="flex items-center justify-center gap-2">
                                                <button wire:click="editCampaign({{ $campaign->id }})" class="text-primary-500 hover:text-primary-400 text-xs font-medium">
                                                    Editează
                                                </button>
                                                <button wire:click="cancelCampaign({{ $campaign->id }})" class="text-red-500 hover:text-red-400 text-xs font-medium" onclick="return confirm('Sigur anulezi această campanie?')">
                                                    Anulează
                                                </button>
                                            </div>
                                        @elseif ($campaign->status === 'scheduled')
                                            <button wire:click="cancelCampaign({{ $campaign->id }})" class="text-red-500 hover:text-red-400 text-xs font-medium" onclick="return confirm('Sigur anulezi această campanie programată?')">
                                                Anulează
                                            </button>
                                        @else
                                            <span class="text-gray-400 text-xs">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

    @else
        {{-- Create / Edit Campaign --}}
        <div x-data="{
            msg: @entangle('messageText'),
            get charCount() { return this.msg.length },
            get smsCount() {
                if (this.charCount === 0) return 0;
                if (this.charCount <= 160) return 1;
                return Math.ceil(this.charCount / 153);
            },
            get isOverSingle() { return this.charCount > 160 },
        }" class="space-y-6">

            <div class="flex items-center gap-4">
                <button wire:click="switchToList" class="text-gray-400 hover:text-gray-900 dark:hover:text-white transition">
                    <x-heroicon-o-arrow-left class="w-5 h-5" />
                </button>
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
                    {{ $editingCampaignId ? 'Editează campania' : 'Campanie SMS nouă' }}
                </h2>
            </div>

            {{-- Campaign Name --}}
            <div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 p-6">
                <h3 class="text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider mb-4">{{ __('Detalii campanie') }}</h3>

                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('Nume campanie *') }}</label>
                        <input type="text" wire:model="campaignName" class="block w-full rounded-lg border border-gray-300 bg-white dark:bg-white text-slate-800 dark:text-slate-800 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm px-3 py-2" placeholder="{{ __('ex: Promo festival vara 2026') }}">
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('Mesaj SMS *') }}</label>
                        <textarea x-model="msg" rows="4" class="block w-full rounded-lg border border-gray-300 bg-white dark:bg-white text-slate-800 dark:text-slate-800 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm px-3 py-2" placeholder="{{ __('Scrie mesajul SMS...') }}"></textarea>

                        <div class="mt-2 flex items-center justify-between text-xs">
                            <div class="flex items-center gap-4">
                                <span class="text-gray-400">
                                    <span x-text="charCount" :class="isOverSingle ? 'text-yellow-400 font-semibold' : ''">0</span> caractere
                                </span>
                                <span class="text-gray-400">
                                    <span x-text="smsCount" :class="smsCount > 1 ? 'text-yellow-400 font-semibold' : ''">0</span> {{ __('SMS / destinatar') }}
                                </span>
                            </div>
                            <div x-show="isOverSingle" x-cloak class="text-yellow-400 flex items-center gap-1">
                                <x-heroicon-o-exclamation-triangle class="w-3.5 h-3.5" />
                                <span>{{ __('Mesaj lung → mai multe SMS-uri per destinatar (153 car/SMS)') }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Audience Filters --}}
            <div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 p-6">
                <h3 class="text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider mb-4">{{ __('Filtre audiență') }}</h3>
                <p class="text-xs text-gray-500 mb-4">{{ __('Filtrele se aplică cumulativ (intersecție). Lasă gol pentru toți clienții activi.') }}</p>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

                    {{-- Organizer (searchable single select) --}}
                    <div x-data="{
                        open: false,
                        search: '',
                        options: {{ Js::from(collect($organizerOptions)->map(fn($name, $id) => ['id' => (string)$id, 'name' => $name])->values()) }},
                        selected: @entangle('filterOrganizer').live,
                        norm(s) { return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase() },
                        get filtered() { const q = this.norm(this.search); return this.options.filter(o => this.norm(o.name).includes(q)); },
                        get selectedLabel() { const o = this.options.find(o => o.id === this.selected); return o ? o.name : ''; },
                        pick(id) { this.selected = id; this.open = false; this.search = ''; },
                        clear() { this.selected = ''; this.open = false; this.search = ''; },
                    }" @click.outside="open = false" class="relative">
                        <label class="block text-sm font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('Organizator') }}</label>
                        <button @click="open = !open" type="button" class="flex items-center justify-between w-full rounded-lg border border-gray-300 bg-white dark:bg-white text-slate-800 dark:text-slate-800 shadow-sm text-sm px-3 py-2 text-left">
                            <span x-text="selectedLabel || '— Toți organizatorii —'" :class="!selected && 'text-gray-400'"></span>
                            <div class="flex items-center gap-1">
                                <template x-if="selected">
                                    <button @click.stop="clear()" class="text-gray-400 hover:text-red-500" type="button">&times;</button>
                                </template>
                                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </div>
                        </button>
                        <div x-show="open" x-cloak x-transition class="absolute z-50 mt-1 w-full rounded-lg border border-gray-200 bg-white shadow-lg max-h-60 overflow-hidden">
                            <div class="p-2 border-b border-gray-100">
                                <input x-model="search" type="text" placeholder="{{ __('Caută...') }}" class="w-full rounded border border-gray-200 bg-gray-50 dark:bg-gray-50 text-slate-800 dark:text-slate-800 text-sm px-2 py-1.5 focus:border-primary-500 focus:ring-primary-500" @click.stop>
                            </div>
                            <div class="max-h-48 overflow-y-auto">
                                <template x-for="opt in filtered" :key="opt.id">
                                    <button @click="pick(opt.id)" type="button" class="w-full text-left px-3 py-2 text-sm hover:bg-primary-50 text-slate-700" :class="opt.id === selected && 'bg-primary-50 font-semibold text-primary-700'">
                                        <span x-text="opt.name"></span>
                                    </button>
                                </template>
                                <div x-show="filtered.length === 0" class="px-3 py-2 text-sm text-gray-400">{{ __('Niciun rezultat') }}</div>
                            </div>
                        </div>
                    </div>

                    {{-- Events (searchable multiselect) --}}
                    <div x-data="{
                        open: false,
                        search: '',
                        options: {{ Js::from(collect($eventOptions)->map(fn($name, $id) => ['id' => $id, 'name' => $name])->values()) }},
                        selected: @entangle('filterEvents'),
                        norm(s) { return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase() },
                        get filtered() { const q = this.norm(this.search); return this.options.filter(o => this.norm(o.name).includes(q)); },
                        toggle(id) { this.selected = this.selected.includes(id) ? this.selected.filter(x => x !== id) : [...this.selected, id]; },
                        isSelected(id) { return this.selected.includes(id); },
                        remove(id) { this.selected = this.selected.filter(x => x !== id); },
                        clearAll() { this.selected = []; },
                    }" @click.outside="open = false" class="relative">
                        <label class="block text-sm font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('Evenimente') }}</label>
                        <button @click="if (options.length > 0) open = !open" type="button" class="flex items-center justify-between w-full rounded-lg border border-gray-300 bg-white dark:bg-white text-slate-800 dark:text-slate-800 shadow-sm text-sm px-3 py-2 text-left min-h-[38px]" :class="options.length === 0 && 'opacity-60 cursor-not-allowed'">
                            <div class="flex flex-wrap gap-1 flex-1">
                                <template x-if="selected.length === 0 && options.length === 0">
                                    <span class="text-gray-400 italic">{{ __('— Selectează mai întâi un organizator —') }}</span>
                                </template>
                                <template x-if="selected.length === 0 && options.length > 0">
                                    <span class="text-gray-400">{{ __('— Selectează evenimente —') }}</span>
                                </template>
                                <template x-for="id in selected" :key="id">
                                    <span class="inline-flex items-center gap-0.5 bg-primary-100 text-primary-700 rounded px-1.5 py-0.5 text-xs font-medium">
                                        <span x-text="options.find(o => o.id === id)?.name"></span>
                                        <button @click.stop="remove(id)" type="button" class="hover:text-red-600">&times;</button>
                                    </span>
                                </template>
                            </div>
                            <div class="flex items-center gap-1 ml-2 flex-shrink-0">
                                <template x-if="selected.length > 0">
                                    <button @click.stop="clearAll()" class="text-gray-400 hover:text-red-500 text-xs" type="button">&times;</button>
                                </template>
                                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </div>
                        </button>
                        <div x-show="open" x-cloak x-transition class="absolute z-50 mt-1 w-full rounded-lg border border-gray-200 bg-white shadow-lg max-h-60 overflow-hidden">
                            <div class="p-2 border-b border-gray-100">
                                <input x-model="search" type="text" placeholder="{{ __('Caută...') }}" class="w-full rounded border border-gray-200 bg-gray-50 dark:bg-gray-50 text-slate-800 dark:text-slate-800 text-sm px-2 py-1.5 focus:border-primary-500 focus:ring-primary-500" @click.stop>
                            </div>
                            <div class="max-h-48 overflow-y-auto">
                                <template x-for="opt in filtered" :key="opt.id">
                                    <label @click.stop class="flex items-center gap-2 px-3 py-2 text-sm hover:bg-primary-50 cursor-pointer text-slate-700">
                                        <input type="checkbox" :checked="isSelected(opt.id)" @change="toggle(opt.id)" class="rounded border-gray-300 text-primary-500 focus:ring-primary-500">
                                        <span x-text="opt.name"></span>
                                    </label>
                                </template>
                                <div x-show="filtered.length === 0" class="px-3 py-2 text-sm text-gray-400">{{ __('Niciun rezultat') }}</div>
                            </div>
                        </div>
                    </div>

                    {{-- Cities (searchable multiselect) --}}
                    <div x-data="{
                        open: false,
                        search: '',
                        options: {{ Js::from(collect($cityOptions)->map(fn($name, $id) => ['id' => $id, 'name' => $name])->values()) }},
                        selected: @entangle('filterCities'),
                        norm(s) { return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase() },
                        get filtered() { const q = this.norm(this.search); return this.options.filter(o => this.norm(o.name).includes(q)); },
                        toggle(id) { this.selected = this.selected.includes(id) ? this.selected.filter(x => x !== id) : [...this.selected, id]; },
                        isSelected(id) { return this.selected.includes(id); },
                        get selectedLabels() { return this.options.filter(o => this.selected.includes(o.id)).map(o => o.name); },
                        remove(id) { this.selected = this.selected.filter(x => x !== id); },
                        clearAll() { this.selected = []; },
                    }" @click.outside="open = false" class="relative">
                        <label class="block text-sm font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('Orașe') }}</label>
                        <button @click="open = !open" type="button" class="flex items-center justify-between w-full rounded-lg border border-gray-300 bg-white dark:bg-white text-slate-800 dark:text-slate-800 shadow-sm text-sm px-3 py-2 text-left min-h-[38px]">
                            <div class="flex flex-wrap gap-1 flex-1">
                                <template x-if="selected.length === 0">
                                    <span class="text-gray-400">{{ __('— Selectează orașe —') }}</span>
                                </template>
                                <template x-for="id in selected" :key="id">
                                    <span class="inline-flex items-center gap-0.5 bg-primary-100 text-primary-700 rounded px-1.5 py-0.5 text-xs font-medium">
                                        <span x-text="options.find(o => o.id === id)?.name"></span>
                                        <button @click.stop="remove(id)" type="button" class="hover:text-red-600">&times;</button>
                                    </span>
                                </template>
                            </div>
                            <div class="flex items-center gap-1 ml-2 flex-shrink-0">
                                <template x-if="selected.length > 0">
                                    <button @click.stop="clearAll()" class="text-gray-400 hover:text-red-500 text-xs" type="button">&times;</button>
                                </template>
                                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </div>
                        </button>
                        <div x-show="open" x-cloak x-transition class="absolute z-50 mt-1 w-full rounded-lg border border-gray-200 bg-white shadow-lg max-h-60 overflow-hidden">
                            <div class="p-2 border-b border-gray-100">
                                <input x-model="search" type="text" placeholder="{{ __('Caută...') }}" class="w-full rounded border border-gray-200 bg-gray-50 dark:bg-gray-50 text-slate-800 dark:text-slate-800 text-sm px-2 py-1.5 focus:border-primary-500 focus:ring-primary-500" @click.stop>
                            </div>
                            <div class="max-h-48 overflow-y-auto">
                                <template x-for="opt in filtered" :key="opt.id">
                                    <label @click.stop class="flex items-center gap-2 px-3 py-2 text-sm hover:bg-primary-50 cursor-pointer text-slate-700">
                                        <input type="checkbox" :checked="isSelected(opt.id)" @change="toggle(opt.id)" class="rounded border-gray-300 text-primary-500 focus:ring-primary-500">
                                        <span x-text="opt.name"></span>
                                    </label>
                                </template>
                                <div x-show="filtered.length === 0" class="px-3 py-2 text-sm text-gray-400">{{ __('Niciun rezultat') }}</div>
                            </div>
                        </div>
                    </div>

                    {{-- Artists (searchable multiselect) --}}
                    <div x-data="{
                        open: false,
                        search: '',
                        options: {{ Js::from(collect($artistOptions)->map(fn($name, $id) => ['id' => $id, 'name' => $name])->values()) }},
                        selected: @entangle('filterArtists'),
                        norm(s) { return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase() },
                        get filtered() { const q = this.norm(this.search); return this.options.filter(o => this.norm(o.name).includes(q)); },
                        toggle(id) { this.selected = this.selected.includes(id) ? this.selected.filter(x => x !== id) : [...this.selected, id]; },
                        isSelected(id) { return this.selected.includes(id); },
                        get selectedLabels() { return this.options.filter(o => this.selected.includes(o.id)).map(o => o.name); },
                        remove(id) { this.selected = this.selected.filter(x => x !== id); },
                        clearAll() { this.selected = []; },
                    }" @click.outside="open = false" class="relative">
                        <label class="block text-sm font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('Artiști') }}</label>
                        <button @click="open = !open" type="button" class="flex items-center justify-between w-full rounded-lg border border-gray-300 bg-white dark:bg-white text-slate-800 dark:text-slate-800 shadow-sm text-sm px-3 py-2 text-left min-h-[38px]">
                            <div class="flex flex-wrap gap-1 flex-1">
                                <template x-if="selected.length === 0">
                                    <span class="text-gray-400">{{ __('— Selectează artiști —') }}</span>
                                </template>
                                <template x-for="id in selected" :key="id">
                                    <span class="inline-flex items-center gap-0.5 bg-primary-100 text-primary-700 rounded px-1.5 py-0.5 text-xs font-medium">
                                        <span x-text="options.find(o => o.id === id)?.name"></span>
                                        <button @click.stop="remove(id)" type="button" class="hover:text-red-600">&times;</button>
                                    </span>
                                </template>
                            </div>
                            <div class="flex items-center gap-1 ml-2 flex-shrink-0">
                                <template x-if="selected.length > 0">
                                    <button @click.stop="clearAll()" class="text-gray-400 hover:text-red-500 text-xs" type="button">&times;</button>
                                </template>
                                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </div>
                        </button>
                        <div x-show="open" x-cloak x-transition class="absolute z-50 mt-1 w-full rounded-lg border border-gray-200 bg-white shadow-lg max-h-60 overflow-hidden">
                            <div class="p-2 border-b border-gray-100">
                                <input x-model="search" type="text" placeholder="{{ __('Caută...') }}" class="w-full rounded border border-gray-200 bg-gray-50 dark:bg-gray-50 text-slate-800 dark:text-slate-800 text-sm px-2 py-1.5 focus:border-primary-500 focus:ring-primary-500" @click.stop>
                            </div>
                            <div class="max-h-48 overflow-y-auto">
                                <template x-for="opt in filtered" :key="opt.id">
                                    <label @click.stop class="flex items-center gap-2 px-3 py-2 text-sm hover:bg-primary-50 cursor-pointer text-slate-700">
                                        <input type="checkbox" :checked="isSelected(opt.id)" @change="toggle(opt.id)" class="rounded border-gray-300 text-primary-500 focus:ring-primary-500">
                                        <span x-text="opt.name"></span>
                                    </label>
                                </template>
                                <div x-show="filtered.length === 0" class="px-3 py-2 text-sm text-gray-400">{{ __('Niciun rezultat') }}</div>
                            </div>
                        </div>
                    </div>

                    {{-- Genres (searchable multiselect) --}}
                    <div x-data="{
                        open: false,
                        search: '',
                        options: {{ Js::from(collect($genreOptions)->map(fn($name, $id) => ['id' => $id, 'name' => $name])->values()) }},
                        selected: @entangle('filterGenres'),
                        norm(s) { return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase() },
                        get filtered() { const q = this.norm(this.search); return this.options.filter(o => this.norm(o.name).includes(q)); },
                        toggle(id) { this.selected = this.selected.includes(id) ? this.selected.filter(x => x !== id) : [...this.selected, id]; },
                        isSelected(id) { return this.selected.includes(id); },
                        remove(id) { this.selected = this.selected.filter(x => x !== id); },
                        clearAll() { this.selected = []; },
                    }" @click.outside="open = false" class="relative">
                        <label class="block text-sm font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('Genuri muzicale') }}</label>
                        <button @click="open = !open" type="button" class="flex items-center justify-between w-full rounded-lg border border-gray-300 bg-white dark:bg-white text-slate-800 dark:text-slate-800 shadow-sm text-sm px-3 py-2 text-left min-h-[38px]">
                            <div class="flex flex-wrap gap-1 flex-1">
                                <template x-if="selected.length === 0">
                                    <span class="text-gray-400">{{ __('— Selectează genuri —') }}</span>
                                </template>
                                <template x-for="id in selected" :key="id">
                                    <span class="inline-flex items-center gap-0.5 bg-primary-100 text-primary-700 rounded px-1.5 py-0.5 text-xs font-medium">
                                        <span x-text="options.find(o => o.id === id)?.name"></span>
                                        <button @click.stop="remove(id)" type="button" class="hover:text-red-600">&times;</button>
                                    </span>
                                </template>
                            </div>
                            <div class="flex items-center gap-1 ml-2 flex-shrink-0">
                                <template x-if="selected.length > 0">
                                    <button @click.stop="clearAll()" class="text-gray-400 hover:text-red-500 text-xs" type="button">&times;</button>
                                </template>
                                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </div>
                        </button>
                        <div x-show="open" x-cloak x-transition class="absolute z-50 mt-1 w-full rounded-lg border border-gray-200 bg-white shadow-lg max-h-60 overflow-hidden">
                            <div class="p-2 border-b border-gray-100">
                                <input x-model="search" type="text" placeholder="{{ __('Caută...') }}" class="w-full rounded border border-gray-200 bg-gray-50 dark:bg-gray-50 text-slate-800 dark:text-slate-800 text-sm px-2 py-1.5 focus:border-primary-500 focus:ring-primary-500" @click.stop>
                            </div>
                            <div class="max-h-48 overflow-y-auto">
                                <template x-for="opt in filtered" :key="opt.id">
                                    <label @click.stop class="flex items-center gap-2 px-3 py-2 text-sm hover:bg-primary-50 cursor-pointer text-slate-700">
                                        <input type="checkbox" :checked="isSelected(opt.id)" @change="toggle(opt.id)" class="rounded border-gray-300 text-primary-500 focus:ring-primary-500">
                                        <span x-text="opt.name"></span>
                                    </label>
                                </template>
                                <div x-show="filtered.length === 0" class="px-3 py-2 text-sm text-gray-400">{{ __('Niciun rezultat') }}</div>
                            </div>
                        </div>
                    </div>

                    {{-- Venues (searchable multiselect) --}}
                    <div x-data="{
                        open: false,
                        search: '',
                        options: {{ Js::from(collect($venueOptions)->map(fn($name, $id) => ['id' => $id, 'name' => $name])->values()) }},
                        selected: @entangle('filterVenues'),
                        norm(s) { return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase() },
                        get filtered() { const q = this.norm(this.search); return this.options.filter(o => this.norm(o.name).includes(q)); },
                        toggle(id) { this.selected = this.selected.includes(id) ? this.selected.filter(x => x !== id) : [...this.selected, id]; },
                        isSelected(id) { return this.selected.includes(id); },
                        remove(id) { this.selected = this.selected.filter(x => x !== id); },
                        clearAll() { this.selected = []; },
                    }" @click.outside="open = false" class="relative">
                        <label class="block text-sm font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('Locații') }}</label>
                        <button @click="open = !open" type="button" class="flex items-center justify-between w-full rounded-lg border border-gray-300 bg-white dark:bg-white text-slate-800 dark:text-slate-800 shadow-sm text-sm px-3 py-2 text-left min-h-[38px]">
                            <div class="flex flex-wrap gap-1 flex-1">
                                <template x-if="selected.length === 0">
                                    <span class="text-gray-400">{{ __('— Selectează locații —') }}</span>
                                </template>
                                <template x-for="id in selected" :key="id">
                                    <span class="inline-flex items-center gap-0.5 bg-primary-100 text-primary-700 rounded px-1.5 py-0.5 text-xs font-medium">
                                        <span x-text="options.find(o => o.id === id)?.name"></span>
                                        <button @click.stop="remove(id)" type="button" class="hover:text-red-600">&times;</button>
                                    </span>
                                </template>
                            </div>
                            <div class="flex items-center gap-1 ml-2 flex-shrink-0">
                                <template x-if="selected.length > 0">
                                    <button @click.stop="clearAll()" class="text-gray-400 hover:text-red-500 text-xs" type="button">&times;</button>
                                </template>
                                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </div>
                        </button>
                        <div x-show="open" x-cloak x-transition class="absolute z-50 mt-1 w-full rounded-lg border border-gray-200 bg-white shadow-lg max-h-60 overflow-hidden">
                            <div class="p-2 border-b border-gray-100">
                                <input x-model="search" type="text" placeholder="{{ __('Caută...') }}" class="w-full rounded border border-gray-200 bg-gray-50 dark:bg-gray-50 text-slate-800 dark:text-slate-800 text-sm px-2 py-1.5 focus:border-primary-500 focus:ring-primary-500" @click.stop>
                            </div>
                            <div class="max-h-48 overflow-y-auto">
                                <template x-for="opt in filtered" :key="opt.id">
                                    <label @click.stop class="flex items-center gap-2 px-3 py-2 text-sm hover:bg-primary-50 cursor-pointer text-slate-700">
                                        <input type="checkbox" :checked="isSelected(opt.id)" @change="toggle(opt.id)" class="rounded border-gray-300 text-primary-500 focus:ring-primary-500">
                                        <span x-text="opt.name"></span>
                                    </label>
                                </template>
                                <div x-show="filtered.length === 0" class="px-3 py-2 text-sm text-gray-400">{{ __('Niciun rezultat') }}</div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Calculate Audience Button --}}
                <div class="mt-4">
                    <x-filament::button wire:click="calculateAudience" color="gray" icon="heroicon-o-calculator" size="sm">
                        {{ __('Calculează audiența') }}
                    </x-filament::button>
                </div>
            </div>

            {{-- Audience Preview & Credit Check --}}
            @php
                $smsPerRecipient = $messageText ? \App\Models\SmsCampaign::calculateSmsCount($messageText) : 0;
                $totalSmsNeeded = $audienceWithPhone * $smsPerRecipient;
                $hasEnoughCredits = $promotionalCredits >= $totalSmsNeeded;
                $deficit = $totalSmsNeeded - $promotionalCredits;
                $costEur = $totalSmsNeeded * $promotionalPrice;
            @endphp

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                {{-- Audience Stats --}}
                <div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 p-6">
                    <h3 class="text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider mb-3">{{ __('Audiență estimată') }}</h3>
                    <div class="space-y-2">
                        <div class="flex justify-between">
                            <span class="text-gray-400">{{ __('Total clienți potriviți:') }}</span>
                            <span class="font-semibold text-gray-900 dark:text-white">{{ number_format($totalAudience) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-400">{{ __('Cu nr. de telefon:') }}</span>
                            <span class="font-semibold text-gray-900 dark:text-white">{{ number_format($audienceWithPhone) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-400">{{ __('SMS / destinatar:') }}</span>
                            <span class="font-semibold text-gray-900 dark:text-white" x-text="smsCount">{{ $smsPerRecipient }}</span>
                        </div>
                        <hr class="border-gray-200 dark:border-gray-700">
                        <div class="flex justify-between">
                            <span class="text-gray-400">{{ __('Total SMS necesare:') }}</span>
                            <span class="font-bold text-lg {{ $hasEnoughCredits ? 'text-green-400' : 'text-red-400' }}">
                                <span x-text="{{ $audienceWithPhone }} * smsCount">{{ $totalSmsNeeded }}</span>
                            </span>
                        </div>
                    </div>
                </div>

                {{-- Credits Check --}}
                <div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 p-6">
                    <h3 class="text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider mb-3">{{ __('Credite promoționale') }}</h3>
                    <div class="space-y-2">
                        <div class="flex justify-between">
                            <span class="text-gray-400">{{ __('Credite disponibile:') }}</span>
                            <span class="font-semibold text-gray-900 dark:text-white">{{ number_format($promotionalCredits) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-400">{{ __('Credite necesare:') }}</span>
                            <span class="font-semibold {{ $hasEnoughCredits ? 'text-gray-900 dark:text-white' : 'text-red-400' }}">
                                <span x-text="{{ $audienceWithPhone }} * smsCount">{{ $totalSmsNeeded }}</span>
                            </span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-400">{{ __('Preț / SMS:') }}</span>
                            <span class="text-gray-900 dark:text-white">
                                {{ number_format($promotionalPrice, 5) }} EUR
                                @if ($clientCurrency === 'RON' && $eurToRon)
                                    <span class="text-gray-500">({{ number_format($promotionalPrice * $eurToRon, 4) }} RON)</span>
                                @endif
                            </span>
                        </div>
                        <hr class="border-gray-200 dark:border-gray-700">
                        <div class="flex justify-between">
                            <span class="text-gray-400">{{ __('Cost estimat:') }}</span>
                            <span class="font-bold text-gray-900 dark:text-white">
                                <span x-text="({{ $audienceWithPhone }} * smsCount * {{ $promotionalPrice }}).toFixed(2)">{{ number_format($costEur, 2) }}</span> EUR
                                @if ($clientCurrency === 'RON' && $eurToRon)
                                    <span class="text-gray-500">
                                        (<span x-text="({{ $audienceWithPhone }} * smsCount * {{ $promotionalPrice }} * {{ $eurToRon }}).toFixed(2)">{{ number_format($costEur * $eurToRon, 2) }}</span> {{ __('RON)') }}
                                    </span>
                                @endif
                            </span>
                        </div>

                        @if (!$hasEnoughCredits && $audienceWithPhone > 0 && $smsPerRecipient > 0)
                            <div class="mt-3 p-3 rounded-lg bg-red-900/30 border border-red-700/50">
                                <div class="flex items-start gap-2">
                                    <x-heroicon-o-exclamation-triangle class="w-5 h-5 text-red-400 flex-shrink-0 mt-0.5" />
                                    <div class="text-sm">
                                        <p class="text-red-300 font-medium">{{ __('Credite insuficiente!') }}</p>
                                        <p class="text-red-400 mt-1">
                                            {{ __('Îți lipsesc') }} <strong>{{ number_format($deficit) }}</strong> {{ __('credite. Poți trimite maxim') }} <strong>{{ number_format(floor($promotionalCredits / max($smsPerRecipient, 1))) }}</strong> {{ __('destinatari cu creditele actuale.') }}
                                        </p>
                                        <a href="{{ url('/marketplace/sms-notifications') }}" class="inline-flex items-center gap-1 mt-2 text-primary-400 hover:text-primary-300 font-medium">
                                            <x-heroicon-o-shopping-cart class="w-4 h-4" />
                                            {{ __('Cumpără credite') }}
                                        </a>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Schedule --}}
            <div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 p-6">
                <h3 class="text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider mb-4">{{ __('Programare') }}</h3>
                <div>
                    <label class="block text-sm font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('Data și ora trimiterii (opțional)') }}</label>
                    <input type="datetime-local" wire:model="scheduledAt" class="block w-full max-w-xs rounded-lg border border-gray-300 bg-white dark:bg-white text-slate-800 dark:text-slate-800 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm px-3 py-2">
                    <p class="text-xs text-gray-500 mt-1">{{ __('Lasă gol dacă vrei să trimiți manual sau să salvezi ca ciornă.') }}</p>
                </div>
            </div>

            {{-- Actions --}}
            @php
                $sendDisabled = !$hasEnoughCredits && $audienceWithPhone > 0 && $smsPerRecipient > 0;
            @endphp
            <div class="flex flex-wrap items-center gap-3">
                <x-filament::button wire:click="saveDraft" color="gray" icon="heroicon-o-document">
                    {{ __('Salvează ciornă') }}
                </x-filament::button>

                @if ($scheduledAt)
                    <x-filament::button wire:click="saveAndSchedule" color="warning" icon="heroicon-o-clock">
                        {{ __('Programează trimiterea') }}
                    </x-filament::button>
                @endif

                <button
                    wire:click="sendNow"
                    wire:confirm="Ești sigur că vrei să trimiți {{ $audienceWithPhone }} SMS-uri ACUM?"
                    class="fi-btn fi-btn-size-md gap-1.5 rounded-lg px-4 py-2 text-sm font-semibold inline-flex items-center justify-center transition-colors focus:outline-none focus:ring-2 focus:ring-offset-2 {{ $sendDisabled ? 'bg-gray-400 cursor-not-allowed opacity-50' : 'bg-success-600 hover:bg-success-500 text-white focus:ring-success-500' }}"
                    {{ $sendDisabled ? 'disabled' : '' }}
                >
                    <x-heroicon-o-paper-airplane class="w-5 h-5" />
                    {{ __('Trimite acum') }}
                </button>

                <x-filament::button wire:click="switchToList" color="gray" outlined icon="heroicon-o-x-mark">
                    {{ __('Anulează') }}
                </x-filament::button>
            </div>
        </div>
    @endif
    </div>
</x-filament-panels::page>
