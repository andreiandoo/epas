<?php

namespace App\Filament\Marketplace\Resources\CustomerPointsResource\Pages;

use App\Filament\Marketplace\Resources\CustomerPointsResource;
use App\Models\Gamification\PointsTransaction;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Schemas\Schema;
use Filament\Infolists\Components as Info;

class ViewCustomerPoints extends ViewRecord
{
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    protected static string $resource = CustomerPointsResource::class;

    protected function recordChromeTitle(): string
    {
        $c = $this->record?->marketplaceCustomer ?? $this->record?->customer;
        $name = trim(($c->first_name ?? '') . ' ' . ($c->last_name ?? ''));

        return $name !== '' ? $name : (string) ($c->email ?? __('Puncte client'));
    }

    protected function recordChromePills(): array
    {
        $r = $this->record;

        return [$r && (int) $r->current_balance > 0 ? [(int) $r->current_balance . ' ' . __('puncte'), 'ok'] : [__('Fără puncte'), 'mute']];
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;
        $c = $r?->marketplaceCustomer ?? $r?->customer;

        return [
            $c->email ?? null,
            filled($r?->current_tier) ? (string) $r->current_tier : null,
            $this->recordChromeCode($r?->referral_code),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('adjust')
                ->label(__('Adjust Points'))
                ->icon('heroicon-o-adjustments-horizontal')
                ->form([
                    Forms\Components\TextInput::make('points')
                        ->label(__('Points'))
                        ->numeric()
                        ->required()
                        ->helperText(__('Use negative to remove points')),
                    Forms\Components\Textarea::make('reason')
                        ->label(__('Reason'))
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $this->record->adjustPoints(
                        (int) $data['points'],
                        $data['reason'],
                        auth()->id()
                    );

                    Notification::make()
                        ->title(__('Points adjusted successfully'))
                        ->success()
                        ->send();

                    $this->refreshFormData(['current_balance', 'total_earned', 'total_spent']);
                }),
        ];
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->schema([
                \Filament\Schemas\Components\Section::make(__('Customer'))
                    ->schema([
                        Info\TextEntry::make('customer_email')
                            ->label(__('Email'))
                            ->state(fn ($record) => ($record->marketplaceCustomer ?? $record->customer)?->email ?? '-'),
                        Info\TextEntry::make('customer_name')
                            ->label(__('Name'))
                            ->state(function ($record) {
                                $c = $record->marketplaceCustomer ?? $record->customer;

                                return trim(($c?->first_name ?? '') . ' ' . ($c?->last_name ?? '')) ?: '-';
                            }),
                        Info\TextEntry::make('referral_code')
                            ->label(__('Referral Code'))
                            ->copyable(),
                    ])->columns(3),

                \Filament\Schemas\Components\Section::make(__('Points Balance'))
                    ->schema([
                        Info\TextEntry::make('current_balance')
                            ->label(__('Current Balance'))
                            ->badge()
                            ->color('success'),
                        Info\TextEntry::make('total_earned')
                            ->label(__('Total Earned')),
                        Info\TextEntry::make('total_spent')
                            ->label(__('Total Spent')),
                        Info\TextEntry::make('total_expired')
                            ->label(__('Total Expired')),
                        Info\TextEntry::make('pending_points')
                            ->label(__('Pending')),
                    ])->columns(5),

                \Filament\Schemas\Components\Section::make(__('Tier & Activity'))
                    ->schema([
                        Info\TextEntry::make('current_tier')
                            ->label(__('Tier'))
                            ->badge(),
                        Info\TextEntry::make('tier_points')
                            ->label(__('Tier Points')),
                        Info\TextEntry::make('last_earned_at')
                            ->label(__('Last Earned'))
                            ->dateTime(),
                        Info\TextEntry::make('last_spent_at')
                            ->label(__('Last Spent'))
                            ->dateTime(),
                    ])->columns(4),

                \Filament\Schemas\Components\Section::make(__('Referrals'))
                    ->schema([
                        Info\TextEntry::make('referral_count')
                            ->label(__('Total Referrals')),
                        Info\TextEntry::make('referral_points_earned')
                            ->label(__('Points from Referrals')),
                    ])->columns(2),
            ]);
    }
}
