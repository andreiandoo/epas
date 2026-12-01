<?php

namespace App\Filament\Marketplace\Resources\SoldPassResource\Pages;

use App\Filament\Marketplace\Resources\SoldPassResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListSoldPasses extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;

    protected static string $resource = SoldPassResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('deleteTests')
                ->label('Șterge abonamentele de probă')
                ->icon('heroicon-o-trash')
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Se șterg doar cele cumpărate cu plată simulată. Comenzile de test rămân în lista de comenzi; biletele lor cadou se anulează.')
                ->action(function () {
                    // biletele cadou de probă nu mai țin locuri
                    SoldPassResource::getEloquentQuery()->whereNotNull('meta->test')->get()
                        ->each(fn ($pass) => \App\Services\Passes\PassGifts::cancelForPass($pass));
                    $deleted = SoldPassResource::getEloquentQuery()->whereNotNull('meta->test')->delete();
                    Notification::make()->success()->title('Șterse: ' . $deleted)->send();
                }),
        ];
    }
}
