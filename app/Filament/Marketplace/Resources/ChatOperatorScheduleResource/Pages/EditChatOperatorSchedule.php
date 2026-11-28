<?php

namespace App\Filament\Marketplace\Resources\ChatOperatorScheduleResource\Pages;

use App\Filament\Marketplace\Resources\ChatOperatorScheduleResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditChatOperatorSchedule extends EditRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = ChatOperatorScheduleResource::class;

    protected function recordChromeTitle(): string
    {
        return (string) ($this->record?->operator?->name ?: __('Program operator'));
    }

    protected function recordChromePills(): array
    {
        return [$this->record?->is_active ? [__('Activ'), 'ok'] : [__('Inactiv'), 'mute']];
    }

    protected function recordChromeMeta(): array
    {
        $days = [0 => 'Duminică', 1 => 'Luni', 2 => 'Marți', 3 => 'Miercuri', 4 => 'Joi', 5 => 'Vineri', 6 => 'Sâmbătă'];
        $r = $this->record;

        return [
            $r ? ($days[$r->day_of_week] ?? null) : null,
            $r && filled($r->start_time) ? substr((string) $r->start_time, 0, 5) . ' - ' . substr((string) $r->end_time, 0, 5) : null,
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
