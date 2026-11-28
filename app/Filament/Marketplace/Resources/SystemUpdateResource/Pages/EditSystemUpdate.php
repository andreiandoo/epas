<?php

namespace App\Filament\Marketplace\Resources\SystemUpdateResource\Pages;

use App\Filament\Marketplace\Resources\SystemUpdateResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSystemUpdate extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = SystemUpdateResource::class;

    protected function recordChromeTitle(): string
    {
        $title = $this->record?->title;

        return filled($title) ? html_entity_decode((string) $title, ENT_QUOTES | ENT_HTML5, 'UTF-8') : (string) parent::getTitle();
    }

    protected function recordChromePills(): array
    {
        return [$this->record->status === 'published' ? [__('Publicat'), 'ok'] : [__('Ciornă'), 'mute']];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;
        $category = match ($r->category) {
            'interfata' => __('Interfață'),
            'organizator' => __('Organizator'),
            'client' => __('Client'),
            'aplicatie-mobila' => __('Aplicație mobilă'),
            default => $r->category,
        };

        return [
            $category,
            $this->recordChromeCode($r->slug, '/'),
            $r->published_at ? __('Publicat') . ' ' . $r->published_at->format('d.m.Y H:i') : null,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([DeleteAction::make()])
                ->label(__('Mai multe'))->icon('heroicon-m-ellipsis-horizontal')->color('gray')->button(),
        ];
    }
}
