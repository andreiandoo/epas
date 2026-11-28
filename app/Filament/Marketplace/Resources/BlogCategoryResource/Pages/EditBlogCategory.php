<?php

namespace App\Filament\Marketplace\Resources\BlogCategoryResource\Pages;

use App\Filament\Marketplace\Resources\BlogCategoryResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditBlogCategory extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = BlogCategoryResource::class;

    protected function recordChromeTitle(): string
    {
        $name = $this->record?->name;
        $name = is_array($name) ? ($name['ro'] ?? $name['en'] ?? reset($name)) : $name;

        return filled($name) ? html_entity_decode((string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8') : (string) parent::getTitle();
    }

    protected function recordChromePills(): array
    {
        return [$this->record->is_visible ? [__('Vizibilă'), 'ok'] : [__('Ascunsă'), 'mute']];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            $this->recordChromeCode($r->slug, '/'),
            __('Ordine') . ' ' . (int) $r->sort_order,
            $r->articles()->count() . ' ' . __('articole'),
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
