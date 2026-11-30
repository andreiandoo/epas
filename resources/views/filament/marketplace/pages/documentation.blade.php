<x-filament-panels::page>
    @include('filament.marketplace.pages.c6-styles')
    <div class="ep-c6" style="display:flex;flex-direction:column;gap:28px">
        @php $featured = $this->getFeaturedDocs(); @endphp
        @php $categories = $this->getCategories(); @endphp

        {{-- Recomandate --}}
        @if($featured->isNotEmpty())
            <section>
                <h2 class="c6-h2">{{ __('Featured') }}</h2>
                <div class="c6-grid">
                    @foreach($featured as $doc)
                        <div class="c6-card c6-tile">
                            <div class="c6-title">{{ $doc->title }}</div>
                            @if($doc->excerpt)
                                <p class="c6-sub c6-clip" style="margin:0 0 10px">{{ $doc->excerpt }}</p>
                            @endif
                            <div style="display:flex;align-items:center;gap:8px">
                                <span class="c6-pill c6-pill--mute">{{ $doc->getTypeLabel() }}</span>
                                <span class="c6-sub c6-num" style="margin:0">{{ $doc->read_time }} {{ __('min citire') }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Categorii cu documente --}}
        @foreach($categories as $category)
            @if($category->docs->isNotEmpty())
                <section>
                    <h2 class="c6-h2">
                        @if($category->icon)<span style="font-size:16px;color:inherit">{{ $category->icon }}</span>@endif
                        {{ $category->name }}
                        @if($category->description)<span>{{ $category->description }}</span>@endif
                    </h2>
                    <div class="c6-card" style="overflow:hidden">
                        <ul role="list" class="c6-list">
                            @foreach($category->docs as $doc)
                                <li class="c6-row">
                                    <div class="c6-main">
                                        <div class="c6-title">{{ $doc->title }}</div>
                                        @if($doc->excerpt)
                                            <div class="c6-sub" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $doc->excerpt }}</div>
                                        @endif
                                    </div>
                                    <span class="c6-pill c6-pill--mute">{{ $doc->getTypeLabel() }}</span>
                                    <span class="c6-end c6-num" style="min-width:56px">{{ $doc->read_time }} min</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            @endif
        @endforeach

        {{-- Gol --}}
        @if($categories->isEmpty() || $categories->every(fn ($c) => $c->docs->isEmpty()))
            <div class="c6-card c6-empty">
                <x-heroicon-o-book-open />
                <h3>{{ __('No documentation yet') }}</h3>
                <p>{{ __('Documentation will appear here when published.') }}</p>
            </div>
        @endif
    </div>
</x-filament-panels::page>
