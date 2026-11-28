<?php

namespace App\Filament\Marketplace\Resources\KbArticleResource\Pages;

use App\Filament\Marketplace\Resources\KbArticleResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditKbArticle extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = KbArticleResource::class;

    protected function recordChromeTitle(): string
    {
        $r = $this->record;
        $field = $r?->type === 'faq' ? 'question' : 'title';
        $value = $r?->getTranslation($field, 'ro') ?: $r?->getTranslation($field, 'en');

        return filled($value) ? html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8') : (string) parent::getTitle();
    }

    protected function recordChromePills(): array
    {
        $pills = [$this->record->is_visible ? [__('Vizibil'), 'ok'] : [__('Ascuns'), 'mute']];
        if ($this->record->is_featured) {
            $pills[] = [__('Featured'), 'info'];
        }

        return $pills;
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;
        $cat = $r->category?->name;
        $cat = is_array($cat) ? ($cat['ro'] ?? $cat['en'] ?? null) : $cat;

        return [
            strtoupper((string) $r->type),
            $cat,
            (int) $r->view_count . ' ' . __('vizualizări'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ActionGroup::make([Actions\DeleteAction::make()])
                ->label(__('Mai multe'))->icon('heroicon-m-ellipsis-horizontal')->color('gray')->button(),
        ];
    }
}
