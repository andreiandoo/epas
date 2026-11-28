<?php

namespace App\Filament\Marketplace\Resources\PageResource\Pages;

use App\Filament\Marketplace\Resources\PageResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditPage extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = PageResource::class;

    protected function recordChromeTitle(): string
    {
        $title = $this->record?->getTranslation('title', 'ro') ?: $this->record?->getTranslation('title', 'en');

        return filled($title) ? html_entity_decode((string) $title, ENT_QUOTES | ENT_HTML5, 'UTF-8') : (string) parent::getTitle();
    }

    protected function recordChromePills(): array
    {
        return [$this->record->is_published ? [__('Publicată'), 'ok'] : [__('Ciornă'), 'mute']];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;
        $menu = match ($r->menu_location) {
            'header' => __('Header Menu'),
            'footer' => __('Footer Menu'),
            default => __('Not in menu'),
        };

        return [
            $this->recordChromeCode($r->slug, '/'),
            $menu,
            $r->updated_at ? __('Actualizat') . ' ' . $r->updated_at->format('d.m.Y H:i') : null,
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
