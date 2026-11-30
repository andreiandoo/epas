<x-filament-panels::page>
    @include('filament.marketplace.pages.c6-styles')
    <div class="ep-c6">
        @if($activities->isEmpty())
            <div class="c6-card c6-empty">
                <x-heroicon-o-clock />
                <h3>{{ __('No activity yet') }}</h3>
                <p>{{ __('Activity will appear here as you use the platform.') }}</p>
            </div>
        @else
            <p class="c6-hint">{{ __('Ultimele :n acțiuni înregistrate', ['n' => $activities->count()]) }}</p>
            <div class="c6-card" style="overflow:hidden">
                <ul role="list" class="c6-list">
                    @foreach($activities as $activity)
                        <li class="c6-row">
                            <div class="c6-av"><x-heroicon-o-user /></div>
                            <div class="c6-main">
                                <div class="c6-title">{{ $activity->description }}</div>
                                <div class="c6-sub">
                                    @if($activity->causer)
                                        {{ $activity->causer->name ?? $activity->causer->email ?? 'System' }}
                                    @else
                                        System
                                    @endif
                                    &middot;
                                    {{ $activity->created_at->diffForHumans() }}
                                </div>
                            </div>
                            <div class="c6-end c6-num">
                                {{ \App\Support\MarketplaceTz::fmt($activity->created_at, 'd.m.Y H:i', fallback: '') }}
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</x-filament-panels::page>
