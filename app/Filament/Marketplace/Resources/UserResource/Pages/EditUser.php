<?php

namespace App\Filament\Marketplace\Resources\UserResource\Pages;

use App\Filament\Marketplace\Resources\UserResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = UserResource::class;

    protected function recordChromeTitle(): string
    {
        $r = $this->record;

        return trim(($r?->first_name ?? '') . ' ' . ($r?->last_name ?? '')) ?: (string) ($r?->email ?? '');
    }

    protected function recordChromePills(): array
    {
        return $this->record?->position ? [[(string) $this->record->position, 'info']] : [];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;

        return [
            $r?->email ? (string) $r->email : null,
            $r?->phone ? (string) $r->phone : null,
            $r?->created_at ? __('Creat la') . ' ' . $r->created_at->format('d.m.Y') : null,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ActionGroup::make([
                Actions\DeleteAction::make(),
            ])
                ->label(__('Mai multe'))
                ->icon('heroicon-m-ellipsis-horizontal')
                ->color('gray')
                ->button(),
        ];
    }
}
