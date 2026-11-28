{{-- Un email din jurnal: antetul si continutul in stanga, traseul si legaturile in dreapta --}}
<x-filament-panels::page>
    @php
        $log = $this->record;
        $links = $this->relatedLinks();
    @endphp

    <style>
        .ep-rec .ep-em{display:flex;flex-wrap:wrap;align-items:flex-start;gap:20px}
        .ep-rec .ep-em-main{flex:999 1 560px;min-width:0;display:flex;flex-direction:column;gap:16px}
        .ep-rec .ep-em-side{flex:1 1 280px;max-width:380px;min-width:0;display:flex;flex-direction:column;gap:16px}
        @media (max-width:900px){.ep-rec .ep-em-side{max-width:none}}
        .ep-rec .ep-em-card{border:1px solid var(--rec-line);border-radius:12px;background:#fff}
        .dark .ep-rec .ep-em-card{background:#12161c}
        .ep-rec .ep-em-card h2{margin:0;padding:14px 20px;border-bottom:1px solid var(--rec-line);font-size:15px;font-weight:600;color:var(--rec-text)}
        .ep-rec .ep-em-head{display:grid;grid-template-columns:70px minmax(0,1fr);gap:6px 12px;padding:16px 20px;border-bottom:1px solid var(--rec-line);font-size:13px;color:var(--rec-text);overflow-wrap:anywhere}
        .ep-rec .ep-em-k{color:var(--rec-muted)}
        .ep-rec .ep-em-body{padding:16px 20px}
        .ep-rec .ep-em-body iframe{display:block;width:100%;height:640px;border:1px solid var(--rec-line);border-radius:8px;background:#fff}
        .ep-rec .ep-em-steps{display:flex;flex-direction:column;gap:14px;margin:0;padding:16px 20px;list-style:none;font-size:13px}
        .ep-rec .ep-em-steps li{display:flex;align-items:center;gap:10px;color:var(--rec-muted)}
        .ep-rec .ep-em-steps li span{flex:1}
        .ep-rec .ep-em-steps i{width:10px;height:10px;flex:none;border:1px solid var(--rec-sep);border-radius:999px}
        .ep-rec .ep-em-steps li.ok,.ep-rec .ep-em-steps li.bad{color:var(--rec-text)}
        .ep-rec .ep-em-steps li.ok i{border-color:#10b981;background:#10b981}
        .ep-rec .ep-em-steps li.bad i{border-color:#ef4444;background:#ef4444}
        .ep-rec .ep-em-links{padding:6px 20px 12px}
        .ep-rec .ep-em-links div{display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-top:1px solid var(--rec-line);font-size:13px}
        .ep-rec .ep-em-links div:first-child{border-top:0}
        .ep-rec .ep-em-links a{min-width:0;text-align:right;overflow-wrap:anywhere;color:#2563eb}
        .dark .ep-rec .ep-em-links a{color:#7cb4ff}
        .ep-rec .ep-em-error{padding:14px 20px;border:1px solid rgba(239,68,68,.4);border-radius:12px;background:rgba(239,68,68,.08);color:#b91c1c;font-size:13px;overflow-wrap:anywhere;white-space:pre-wrap}
        .dark .ep-rec .ep-em-error{color:#fca5a5}
    </style>

    @if (filled($log->error_message))
        <div class="ep-em-error" role="alert"><strong>{{ __('Error Message') }}:</strong> {{ $log->error_message }}</div>
    @endif

    <div class="ep-em">
        <div class="ep-em-main">
            <section class="ep-em-card">
                <div class="ep-em-head">
                    <span class="ep-em-k">{{ __('De la') }}</span>
                    <span>{{ $log->from_name ? $log->from_name . ' <' . $log->from_email . '>' : ($log->from_email ?: '—') }}</span>
                    <span class="ep-em-k">{{ __('Către') }}</span>
                    <span>{{ $log->to_name ? $log->to_name . ' <' . $log->to_email . '>' : ($log->to_email ?: '—') }}</span>
                    <span class="ep-em-k">{{ __('Subiect') }}</span>
                    <strong>{{ $log->subject ?: '—' }}</strong>
                </div>
                <div class="ep-em-body">
                    @if (filled($log->body_html))
                        <iframe title="{{ __('Conținutul emailului') }}" srcdoc="{{ $log->body_html }}" sandbox="allow-same-origin"></iframe>
                    @else
                        <p class="ep-em-k">{{ __('Fără conținut HTML') }}</p>
                    @endif
                </div>
            </section>
        </div>

        <div class="ep-em-side">
            <section class="ep-em-card">
                <h2>{{ __('Traseul emailului') }}</h2>
                <ul class="ep-em-steps">
                    @foreach ($this->timeline() as $step)
                        <li class="{{ $step['at'] ? $step['tone'] : '' }}"><i></i><span>{{ $step['label'] }}</span>{{ $step['at'] ?: '—' }}</li>
                    @endforeach
                </ul>
            </section>

            @if ($links)
                <section class="ep-em-card">
                    <h2>{{ __('Legat de') }}</h2>
                    <div class="ep-em-links">
                        @foreach ($links as $link)
                            <div><span class="ep-em-k">{{ $link['label'] }}</span><a href="{{ $link['url'] }}">{{ $link['text'] }}</a></div>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    </div>
</x-filament-panels::page>
