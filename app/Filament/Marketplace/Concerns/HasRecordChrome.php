<?php

namespace App\Filament\Marketplace\Concerns;

use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * Common header for redesigned edit / view pages (same look as the venue, ticket
 * and order pages): breadcrumb "List / name", title + status pills, one meta line
 * under it, actions on the right. Layout only; the page keeps its form and actions.
 *
 * Override recordChromeTitle(), recordChromePills() and recordChromeMeta() per page.
 * CSS: filament.marketplace.records.styles, scoped under .ep-rec.
 */
trait HasRecordChrome
{
    public function bootHasRecordChrome(): void
    {
        FilamentView::registerRenderHook(
            PanelsRenderHook::PAGE_START,
            fn (): string => view('filament.marketplace.records.styles')->render(),
            scopes: static::class,
        );
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'ep-rec'];
    }

    /** Plain name of the record shown as page title. */
    protected function recordChromeTitle(): string
    {
        $title = $this->getRecordTitle();
        $title = $title instanceof Htmlable ? strip_tags($title->toHtml()) : (string) $title;

        return html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Status pills next to the title.
     *
     * @return array<int, array{0: string, 1: string}> [label, tone ok|warn|bad|mute|info]
     */
    protected function recordChromePills(): array
    {
        return [];
    }

    /**
     * Meta line pieces under the title. Strings are escaped; pass HtmlString for markup.
     *
     * @return array<int, string|Htmlable|null>
     */
    protected function recordChromeMeta(): array
    {
        return [];
    }

    public function getTitle(): string|Htmlable
    {
        return $this->recordChromeTitle() ?: parent::getTitle();
    }

    public function getHeading(): string|Htmlable
    {
        $html = e($this->recordChromeTitle() ?: (string) parent::getHeading());
        foreach ($this->recordChromePills() as [$label, $tone]) {
            $html .= ' <span class="ep-rec-pill ep-rec-pill--' . e($tone) . '"><i></i>' . e($label) . '</span>';
        }

        return new HtmlString($html);
    }

    public function getSubheading(): string|Htmlable|null
    {
        $parts = [];
        foreach ($this->recordChromeMeta() as $part) {
            if ($part === null || $part === '') {
                continue;
            }
            $parts[] = $part instanceof Htmlable ? $part->toHtml() : e($part);
        }

        return $parts ? new HtmlString('<span class="ep-rec-meta">' . implode(' <span class="ep-rec-sep">|</span> ', $parts) . '</span>') : null;
    }

    public function getBreadcrumbs(): array
    {
        $resource = static::getResource();
        if (! $resource::hasPage('index')) {
            return [];
        }

        return [
            $resource::getUrl('index') => \Illuminate\Support\Str::ucfirst($resource::getPluralModelLabel() ?: $resource::getNavigationLabel()),
            $this->recordChromeTitle(),
        ];
    }

    /** Monospace fragment for the meta line (slug, code, id). */
    protected function recordChromeCode(?string $value, string $prefix = ''): ?HtmlString
    {
        return filled($value) ? new HtmlString('<span class="ep-rec-code">' . e($prefix . $value) . '</span>') : null;
    }
}
