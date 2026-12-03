<x-filament-panels::page>
    @php
        $logs = $this->getActivityLogs();
    @endphp

    @php
        $approval = $this->getApprovalStatus();
        $approvalColor = ['success' => '#16a34a', 'warning' => '#d97706', 'danger' => '#dc2626', 'gray' => '#6b7280'][$approval['tone']] ?? '#6b7280';
        $workflowColors = [
            'submitted' => '#d97706', 'resubmitted' => '#d97706',
            'approved' => '#16a34a', 'published_directly' => '#16a34a',
            'unpublished' => '#6b7280', 'rejected' => '#dc2626',
            'change_requested' => '#d97706', 'change_approved' => '#16a34a', 'change_rejected' => '#dc2626',
        ];
    @endphp

    @include('filament.marketplace.event-pages.styles')

    <div class="ep-ev space-y-4">
        {{-- Approval status --}}
        <div class="ep-ev-card flex items-start gap-3"
             style="border-left: 3px solid {{ $approvalColor }}">
            <div class="min-w-0">
                <div class="ep-ev-kpi-l">{{ __('Stare aprobare') }}</div>
                <div class="text-sm font-semibold" style="color: {{ $approvalColor }}">{{ $approval['label'] }}</div>
                <div class="text-sm text-gray-600 dark:text-gray-300 break-words">{{ $approval['detail'] }}</div>
            </div>
        </div>

        {{-- Summary Stats --}}
        <div class="ep-ev-kpis">
            <div class="ep-ev-kpi">
                <div class="ep-ev-kpi-l">{{ __('Total modificări') }}</div>
                <div class="ep-ev-kpi-v">{{ $logs->count() }}</div>
            </div>
            <div class="ep-ev-kpi">
                <div class="ep-ev-kpi-l">{{ __('Create') }}</div>
                <div class="ep-ev-kpi-v">{{ $logs->where('event', 'created')->count() }}</div>
            </div>
            <div class="ep-ev-kpi">
                <div class="ep-ev-kpi-l">{{ __('Actualizări') }}</div>
                <div class="ep-ev-kpi-v">{{ $logs->where('event', 'updated')->count() }}</div>
            </div>
            <div class="ep-ev-kpi">
                <div class="ep-ev-kpi-l">{{ __('Contribuitori') }}</div>
                <div class="ep-ev-kpi-v">{{ $logs->pluck('causer_email')->filter()->unique()->count() }}</div>
            </div>
        </div>

        {{-- Activity Timeline --}}
        @if($logs->isEmpty())
            <div class="ep-ev-card text-center py-12">
                <x-heroicon-o-clock class="mx-auto h-12 w-12 text-gray-400" />
                <h3 class="mt-2 text-sm font-semibold text-gray-900 dark:text-white">{{ __('Nicio activitate înregistrată') }}</h3>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('Istoricul modificărilor va apărea aici pe măsură ce evenimentul este editat.') }}</p>
            </div>
        @else
            <div class="ep-ev-card ep-ev-card--flush mb-8">
                <div class="ep-ev-card-h">
                    <h2 class="ep-ev-card-t">{{ __('Cronologie activitate') }}</h2>
                </div>

                <ul role="list" class="divide-y divide-gray-100 dark:divide-gray-700/70">
                    @foreach($logs as $log)
                        <li class="px-4 py-2.5">
                            <div class="flex items-start gap-2.5">
                                {{-- Small action icon (solid, high-contrast) --}}
                                <div class="flex-shrink-0 mt-0.5">
                                    <div class="w-6 h-6 rounded-full flex items-center justify-center
                                        @switch($log['event'])
                                            @case('created') bg-green-600 @break
                                            @case('deleted') bg-red-600 @break
                                            @default bg-blue-600
                                        @endswitch
                                    " @if($log['is_automated']) style="background-color:#d97706" @elseif($log['workflow']) style="background-color:{{ $workflowColors[$log['workflow']] ?? '#2563eb' }}" @endif>
                                        @if($log['is_automated'])
                                            <x-heroicon-s-bolt class="w-3.5 h-3.5 text-white" />
                                        @elseif(in_array($log['workflow'], ['submitted', 'resubmitted', 'change_requested'], true))
                                            <x-heroicon-s-paper-airplane class="w-3.5 h-3.5 text-white" />
                                        @elseif(in_array($log['workflow'], ['approved', 'published_directly', 'change_approved'], true))
                                            <x-heroicon-s-check class="w-3.5 h-3.5 text-white" />
                                        @elseif(in_array($log['workflow'], ['rejected', 'change_rejected'], true))
                                            <x-heroicon-s-x-mark class="w-3.5 h-3.5 text-white" />
                                        @elseif($log['workflow'] === 'unpublished')
                                            <x-heroicon-s-eye-slash class="w-3.5 h-3.5 text-white" />
                                        @elseif($log['subject_kind'] === 'ticket_type')
                                            <x-heroicon-s-ticket class="w-3.5 h-3.5 text-white" />
                                        @else
                                            @switch($log['event'])
                                                @case('created')
                                                    <x-heroicon-s-plus class="w-4 h-4 text-white" />
                                                    @break
                                                @case('deleted')
                                                    <x-heroicon-s-trash class="w-3.5 h-3.5 text-white" />
                                                    @break
                                                @default
                                                    <x-heroicon-s-pencil class="w-3 h-3 text-white" />
                                            @endswitch
                                        @endif
                                    </div>
                                </div>

                                {{-- Content --}}
                                <div class="flex-1 min-w-0">
                                    {{-- Line 1: summary + timestamp --}}
                                    <div class="flex items-baseline justify-between gap-3">
                                        <span class="text-sm font-medium text-gray-900 dark:text-white {{ $log['is_automated'] ? '' : 'truncate' }}">
                                            {{ $log['summary'] }}
                                        </span>
                                        <span class="flex-shrink-0 text-xs text-gray-400 dark:text-gray-500 whitespace-nowrap"
                                              title="{{ $log['relative_time'] }}">
                                            {{ $log['formatted_date'] }}, {{ $log['formatted_time'] }}
                                        </span>
                                    </div>

                                    {{-- Line 2: who + role badge --}}
                                    <div class="flex items-center flex-wrap gap-1.5 mt-0.5">
                                        @if($log['causer_url'])
                                            <a href="{{ $log['causer_url'] }}"
                                               class="text-xs font-medium text-primary-600 dark:text-primary-400 hover:underline truncate">
                                                {{ $log['causer_name'] }}
                                            </a>
                                        @else
                                            <span class="text-xs font-medium text-gray-600 dark:text-gray-300 truncate">
                                                {{ $log['causer_name'] }}
                                            </span>
                                        @endif

                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[11px] font-medium leading-none
                                            @switch($log['causer_type'])
                                                @case('admin') bg-red-100 text-red-700 dark:bg-red-900/50 dark:text-red-300 @break
                                                @case('organizer') bg-blue-100 text-blue-700 dark:bg-blue-900/50 dark:text-blue-300 @break
                                                @case('customer') bg-green-100 text-green-700 dark:bg-green-900/50 dark:text-green-300 @break
                                                @case('staff') bg-amber-100 text-amber-700 dark:bg-amber-900/50 dark:text-amber-300 @break
                                                @default bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300
                                            @endswitch
                                        ">
                                            {{ $log['causer_type_label'] }}
                                        </span>

                                        @if(!empty($log['badge']))
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[11px] font-medium leading-none bg-green-100 text-green-700 dark:bg-green-900/50 dark:text-green-300">
                                                {{ $log['badge'] }}
                                            </span>
                                        @endif
                                    </div>

                                    @if(!empty($log['note']))
                                        <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $log['note'] }}</div>
                                    @endif

                                    {{-- Line 3+: inline change diff (events + created ticket types) --}}
                                    @if(count($log['changes']) > 0 && !($log['subject_kind'] === 'ticket_type' && $log['event'] === 'updated'))
                                        <div class="mt-1 space-y-0.5">
                                            @foreach($log['changes'] as $change)
                                                <div class="text-xs leading-snug">
                                                    <span class="text-gray-500 dark:text-gray-400">{{ $change['field'] }}:</span>
                                                    @if($change['old'] !== '(empty)')
                                                        @if(!empty($change['old_image']))
                                                            <a href="{{ $change['old_image'] }}" target="_blank" rel="noopener" class="inline-block align-middle"><img src="{{ $change['old_image'] }}" alt="" loading="lazy" class="inline-block h-8 w-8 rounded object-cover opacity-60" onerror="this.parentNode.style.display='none'"></a>
                                                        @endif
                                                        <span class="text-gray-400 dark:text-gray-500 line-through break-words">{{ $change['old'] }}</span>
                                                        <span class="text-gray-400 dark:text-gray-500">→</span>
                                                    @endif
                                                    @if($change['new'] !== '(empty)')
                                                        @if(!empty($change['new_image']))
                                                            <a href="{{ $change['new_image'] }}" target="_blank" rel="noopener" class="inline-block align-middle"><img src="{{ $change['new_image'] }}" alt="" loading="lazy" class="inline-block h-8 w-8 rounded object-cover" onerror="this.parentNode.style.display='none'"></a>
                                                        @endif
                                                        <span class="text-gray-700 dark:text-gray-200 font-medium break-words">{{ $change['new'] }}</span>
                                                    @elseif($change['old'] !== '(empty)')
                                                        <span class="text-gray-400 dark:text-gray-500 italic">(gol)</span>
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</x-filament-panels::page>
