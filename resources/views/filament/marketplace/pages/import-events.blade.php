<x-filament-panels::page>
    {{-- Marketplace copy of filament.pages.import-events: same steps, same actions, new layout. --}}
    <style>
        .ep-imp-steps { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 0; padding: 14px 18px; }
        .ep-imp-step { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .ep-imp-step + .ep-imp-step { padding-left: 14px; border-left: 1px solid rgb(229 231 235); }
        .dark .ep-imp-step + .ep-imp-step { border-left-color: rgb(255 255 255 / .08); }
        .ep-imp-num { flex: none; width: 28px; height: 28px; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; }
        .ep-imp-k { font-size: 12px; color: rgb(107 114 128); }
        .ep-imp-kpis { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); border: 1px solid rgb(229 231 235); border-radius: 12px; overflow: hidden; }
        .dark .ep-imp-kpis { border-color: rgb(255 255 255 / .1); }
        .ep-imp-kpis > div { padding: 14px 18px; border-left: 1px solid rgb(229 231 235); }
        .dark .ep-imp-kpis > div { border-left-color: rgb(255 255 255 / .1); }
        .ep-imp-kpis > div:first-child { border-left: 0; }
        .ep-imp-kpis .v { margin-top: 4px; font-size: 20px; font-weight: 700; font-variant-numeric: tabular-nums; }
        @media (max-width: 900px) {
            .ep-imp-steps { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
            .ep-imp-step + .ep-imp-step { padding-left: 0; border-left: 0; }
            .ep-imp-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
    </style>

    <div class="space-y-6">

        {{-- Progress Steps --}}
        <nav class="ep-imp-steps fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            @foreach ([1 => ['Detalii eveniment', 'eveniment nou sau existent'], 2 => ['Fișier și previzualizare', 'tipuri de bilete descoperite'], 3 => ['Procesare', 'rulează în fundal'], 4 => ['Rezultate', 'comenzi, bilete, clienți']] as $num => [$label, $sub])
                <div class="ep-imp-step">
                    <span @class([
                        'ep-imp-num',
                        'bg-primary-600 text-white' => $stage === $num,
                        'bg-success-100 text-success-700 dark:bg-success-500/20 dark:text-success-400' => $stage > $num,
                        'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-400' => $stage < $num,
                    ])>
                        @if($stage > $num)
                            <x-heroicon-m-check class="w-4 h-4" />
                        @else
                            {{ $num }}
                        @endif
                    </span>
                    <span class="min-w-0">
                        <span @class([
                            'block text-sm',
                            'font-semibold text-gray-900 dark:text-white' => $stage === $num,
                            'text-gray-500 dark:text-gray-400' => $stage !== $num,
                        ])>{{ __($label) }}</span>
                        <span class="block ep-imp-k">{{ __($sub) }}</span>
                    </span>
                </div>
            @endforeach
        </nav>

        {{-- Stage 1: Event Setup Form --}}
        @if($stage === 1)
            <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px] items-start">
                <div class="min-w-0">
                    {{ $this->eventSetupForm }}
                </div>

                <aside class="space-y-4 lg:sticky lg:top-4">
                    <x-filament::section>
                        <x-slot name="heading">{{ __('Ce urmează') }}</x-slot>
                        <div class="space-y-2 text-sm text-gray-600 dark:text-gray-400">
                            <p>{{ __('Datele despre bilete, comenzi și clienți vor fi extrase din fișierul încărcat.') }}</p>
                            <p>2 · {{ __('Încarci fișierul și vezi tipurile de bilete descoperite și primele rânduri.') }}</p>
                            <p>3 · {{ __('Importul rulează în fundal; pagina se actualizează singură.') }}</p>
                            <p>4 · {{ __('Vezi comenzile create, biletele importate, clienții noi și cei îmbogățiți.') }}</p>
                        </div>
                    </x-filament::section>

                    <x-filament::button wire:click="goToStage2" icon="heroicon-m-arrow-right" icon-position="after" class="w-full">
                        {{ __('Continuă la Upload Fișier') }}
                    </x-filament::button>
                </aside>
            </div>
        @endif

        {{-- Stage 2: File Upload & Preview --}}
        @if($stage === 2)
            <x-filament::section>
                <x-slot name="heading">{{ __('Încărcare Fișier') }}</x-slot>
                <x-slot name="description">
                    {{ __('Încarcă fișierul CSV/TSV exportat din') }} {{ $eventFormData['import_source'] === 'iabilet' ? 'iabilet.ro' : __('sursa selectată') }}.
                </x-slot>

                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                            {{ __('Fișier CSV / TSV') }}
                        </label>
                        <input type="file" wire:model="uploadedFile" accept=".csv,.tsv,.txt,.xlsx"
                            class="block w-full text-sm text-gray-500 dark:text-gray-400
                                file:mr-4 file:py-2 file:px-4
                                file:rounded-lg file:border-0
                                file:text-sm file:font-semibold
                                file:bg-primary-50 file:text-primary-700
                                dark:file:bg-primary-500/10 dark:file:text-primary-400
                                hover:file:bg-primary-100" />

                        <div wire:loading wire:target="uploadedFile" class="mt-2 text-sm text-gray-500">
                            <x-filament::loading-indicator class="w-4 h-4 inline" /> {{ __('Se încarcă fișierul...') }}
                        </div>
                    </div>

                    <div class="flex gap-3">
                        <x-filament::button wire:click="uploadAndPreview" icon="heroicon-m-eye"
                            wire:loading.attr="disabled" wire:target="uploadAndPreview,uploadedFile">
                            {{ __('Previzualizare') }}
                        </x-filament::button>

                        <x-filament::button wire:click="goBackToStage1" color="gray" icon="heroicon-m-arrow-left">
                            {{ __('Înapoi') }}
                        </x-filament::button>
                    </div>
                </div>
            </x-filament::section>

            {{-- Preview Table --}}
            @if(!empty($csvPreview))
                <x-filament::section>
                    <x-slot name="heading">
                        {{ __('Previzualizare date (primele :n din :total rânduri)', ['n' => count($csvPreview), 'total' => number_format($csvTotalRows)]) }}
                    </x-slot>

                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="text-xs text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-white/10">
                                <tr>
                                    <th class="px-3 py-2 font-medium">{{ __('ID Comandă') }}</th>
                                    <th class="px-3 py-2 font-medium">{{ __('Data') }}</th>
                                    <th class="px-3 py-2 font-medium">{{ __('Client') }}</th>
                                    <th class="px-3 py-2 font-medium">{{ __('Email') }}</th>
                                    <th class="px-3 py-2 font-medium">{{ __('Tip Bilet') }}</th>
                                    <th class="px-3 py-2 font-medium">{{ __('Loc') }}</th>
                                    <th class="px-3 py-2 font-medium">{{ __('Preț') }}</th>
                                    <th class="px-3 py-2 font-medium">{{ __('Cod Bare') }}</th>
                                    <th class="px-3 py-2 font-medium">{{ __('Status') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($csvPreview as $row)
                                    <tr class="border-b border-gray-100 dark:border-white/5">
                                        <td class="px-3 py-2 font-mono text-xs">{{ $row['order_id'] ?? '-' }}</td>
                                        <td class="px-3 py-2 text-xs">{{ $row['order_date'] ?? '-' }}</td>
                                        <td class="px-3 py-2">{{ $row['client_name'] ?? '-' }}</td>
                                        <td class="px-3 py-2 text-xs">{{ $row['email'] ?? '-' }}</td>
                                        <td class="px-3 py-2">{{ $row['ticket_type'] ?? '-' }}</td>
                                        <td class="px-3 py-2">{{ $row['seat'] ?? '-' }}</td>
                                        <td class="px-3 py-2 font-mono">{{ $row['price'] ?? '-' }}</td>
                                        <td class="px-3 py-2 font-mono text-xs">{{ $row['barcode'] ?? '-' }}</td>
                                        <td class="px-3 py-2 text-xs">{{ $row['order_status'] ?? '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>

                {{-- Discovered Ticket Types --}}
                @if(!empty($discoveredTicketTypes))
                    <x-filament::section>
                        <x-slot name="heading">{{ __('Tipuri bilete descoperite') }}</x-slot>

                        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
                            @foreach($discoveredTicketTypes as $name => $info)
                                <div class="rounded-lg border border-gray-200 dark:border-white/10 p-4">
                                    <div class="font-semibold text-gray-900 dark:text-white">{{ $name }}</div>
                                    <div class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                        {{ number_format($info['count']) }} {{ __('bilete') }} &middot;
                                        {{ number_format($info['price'], 2) }} RON
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="mt-4 p-3 bg-blue-50 dark:bg-blue-500/10 rounded-lg text-sm text-blue-700 dark:text-blue-400">
                            <strong>{{ __('Total:') }}</strong> {{ number_format($csvTotalRows) }} {{ __('bilete') }} &middot;
                            {{ number_format($totalOrders) }} {{ __('comenzi') }} &middot;
                            {{ count($discoveredTicketTypes) }} {{ __('tipuri bilete') }}
                        </div>
                    </x-filament::section>

                    <div class="flex justify-end gap-3">
                        <x-filament::button wire:click="goBackToStage1" color="gray" icon="heroicon-m-arrow-left">
                            {{ __('Modifică detalii eveniment') }}
                        </x-filament::button>
                        <x-filament::button wire:click="startProcessing" color="success" icon="heroicon-m-play"
                            wire:loading.attr="disabled">
                            {{ __('Procesează Import') }}
                        </x-filament::button>
                    </div>
                @endif
            @endif
        @endif

        {{-- Stage 3: Processing --}}
        @if($stage === 3)
            <x-filament::section>
                <x-slot name="heading">{{ __('Se procesează importul...') }}</x-slot>

                <div class="space-y-4" wire:poll.3s="checkImportStatus">
                    @if($isProcessing)
                        <div class="flex items-center gap-3 text-sm text-gray-600 dark:text-gray-400">
                            <x-filament::loading-indicator class="w-5 h-5" />
                            <span>{{ __('Importul rulează în background. Pagina se actualizează automat...') }}</span>
                        </div>

                        <div class="w-full bg-gray-200 rounded-full h-2 dark:bg-gray-700">
                            <div class="bg-primary-600 h-2 rounded-full transition-all duration-300 animate-pulse"
                                style="width: 100%"></div>
                        </div>

                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{ __('Se creează comenzi, bilete și clienți... Nu închide pagina.') }}
                        </p>
                    @else
                        @if($processingStatus && str_starts_with($processingStatus, 'Eroare'))
                            <div class="p-4 bg-danger-50 dark:bg-danger-500/10 rounded-lg text-danger-700 dark:text-danger-400">
                                {{ $processingStatus }}
                            </div>
                            <x-filament::button wire:click="goBackToStage1" color="gray" icon="heroicon-m-arrow-left">
                                {{ __('Înapoi la configurare') }}
                            </x-filament::button>
                        @endif
                    @endif
                </div>
            </x-filament::section>
        @endif

        {{-- Stage 4: Results --}}
        @if($stage === 4 && $importResults)
            <x-filament::section>
                <x-slot name="heading">
                    <span class="flex items-center gap-2">
                        <x-heroicon-o-check-circle class="w-6 h-6 text-success-500" />
                        {{ __('Import Finalizat') }}
                    </span>
                </x-slot>

                {{-- Stats --}}
                <div class="ep-imp-kpis mb-6">
                    <div><div class="ep-imp-k">{{ __('Comenzi create') }}</div><div class="v text-gray-900 dark:text-white">{{ number_format($importResults['total_orders']) }}</div></div>
                    <div><div class="ep-imp-k">{{ __('Bilete importate') }}</div><div class="v text-gray-900 dark:text-white">{{ number_format($importResults['total_tickets']) }}</div></div>
                    <div><div class="ep-imp-k">{{ __('Clienți noi') }}</div><div class="v text-gray-900 dark:text-white">{{ number_format($importResults['customers_created']) }}</div></div>
                    <div><div class="ep-imp-k">{{ __('Clienți îmbogățiți') }}</div><div class="v text-gray-900 dark:text-white">{{ number_format($importResults['customers_enriched']) }}</div></div>
                    <div><div class="ep-imp-k">{{ __('Tipuri de bilet create') }}</div><div class="v text-gray-900 dark:text-white">{{ number_format(count($importResults['ticket_types_summary'] ?? [])) }}</div></div>
                </div>

                {{-- Additional Stats --}}
                @if($importResults['anonymous_orders'] > 0)
                    <div class="mb-4 p-3 bg-yellow-50 dark:bg-yellow-500/10 rounded-lg text-sm text-yellow-700 dark:text-yellow-400">
                        <x-heroicon-m-exclamation-triangle class="w-4 h-4 inline" />
                        {{ __(':n comenzi anonime (fără email client) au fost importate cu succes.', ['n' => $importResults['anonymous_orders']]) }}
                    </div>
                @endif

                {{-- Ticket Types Summary --}}
                @if(!empty($importResults['ticket_types_summary']))
                    <div class="mt-4">
                        <h4 class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">{{ __('Tipuri bilete create:') }}</h4>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm text-left">
                                <thead class="text-xs text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-white/10">
                                    <tr>
                                        <th class="px-3 py-2 font-medium">{{ __('Tip bilet') }}</th>
                                        <th class="px-3 py-2 font-medium text-right">{{ __('Cantitate') }}</th>
                                        <th class="px-3 py-2 font-medium text-right">{{ __('Preț') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($importResults['ticket_types_summary'] as $tt)
                                        <tr class="border-b border-gray-100 dark:border-white/5">
                                            <td class="px-3 py-2 font-medium">{{ $tt['name'] }}</td>
                                            <td class="px-3 py-2 text-right tabular-nums">{{ number_format($tt['count']) }}</td>
                                            <td class="px-3 py-2 text-right font-mono">{{ number_format($tt['price'], 2) }} RON</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                {{-- Errors --}}
                @if(!empty($importResults['errors']))
                    <div class="mt-4 p-3 bg-danger-50 dark:bg-danger-500/10 rounded-lg">
                        <h4 class="text-sm font-semibold text-danger-700 dark:text-danger-400 mb-2">
                            {{ __('Erori') }} ({{ count($importResults['errors']) }}):
                        </h4>
                        <ul class="list-disc list-inside text-xs text-danger-600 dark:text-danger-400 space-y-1">
                            @foreach(array_slice($importResults['errors'], 0, 20) as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                            @if(count($importResults['errors']) > 20)
                                <li>{{ __('... și încă :n erori', ['n' => count($importResults['errors']) - 20]) }}</li>
                            @endif
                        </ul>
                    </div>
                @endif
            </x-filament::section>

            {{-- Actions --}}
            <div class="flex justify-between">
                <x-filament::button wire:click="resetImport" color="gray" icon="heroicon-m-arrow-path">
                    {{ __('Import Nou') }}
                </x-filament::button>

                @if($importResults['event_id'])
                    {{-- The shared view pointed to /admin; here it opens the event in this panel. --}}
                    <x-filament::button
                        tag="a"
                        href="{{ \App\Filament\Marketplace\Resources\EventResource::getUrl('edit', ['record' => $importResults['event_id']]) }}"
                        icon="heroicon-m-arrow-top-right-on-square"
                        icon-position="after">
                        {{ __('Vezi Evenimentul') }}
                    </x-filament::button>
                @endif
            </div>
        @endif

    </div>
</x-filament-panels::page>
