<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Resources\TicketResource\Pages;
use App\Models\Ticket;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Support\MarketplaceTz;

class TicketResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = Ticket::class;
    protected static ?string $navigationLabel = 'Bilete';
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-ticket';
    protected static \UnitEnum|string|null $navigationGroup = 'Sales';
    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        $marketplace = static::getMarketplaceClient();
        if (!$marketplace) return null;

        return (string) static::getEloquentQuery()->count();
    }

    public static function getEloquentQuery(): Builder
    {
        $marketplace = static::getMarketplaceClient();

        // Match via order.marketplace_client_id (covers orphan tickets that
        // have no ticket_type linked — e.g. imported legacy_import rows) and
        // fall back to ticketType.event for tickets created before orders had
        // marketplace_client_id denormalised.
        $query = parent::getEloquentQuery()
            // the two title columns read either side, so load both in one go
            ->with(['ticketType.event', 'activityBooking.activity', 'activityBooking.variant'])
            ->where(function ($q) use ($marketplace) {
                $q->whereHas('order', function ($q2) use ($marketplace) {
                    $q2->where('marketplace_client_id', $marketplace?->id);
                })->orWhereHas('ticketType.event', function ($q2) use ($marketplace) {
                    $q2->where('marketplace_client_id', $marketplace?->id);
                });
            });

        // Filter by customer from URL query param
        if ($customerId = request()->query('customer')) {
            $query->whereHas('order', fn ($q) => $q->where('marketplace_customer_id', $customerId));
        }

        return $query;
    }

    /** The event a ticket belongs to, or the activity product when it is an activities-module booking. */
    protected static function subjectTitle($record): string
    {
        $event = $record->ticketType?->event?->title;
        if (is_string($event) && $event !== '') {
            return $event;
        }
        $activity = $record->activityBooking?->activity;

        return $activity
            ? \App\Services\Activities\ActivityOrderBuilder::ro($activity->title, '—')
            : (is_array($event) ? \App\Services\Activities\ActivityOrderBuilder::ro($event, '—') : '—');
    }

    /** Under the title: the visit date of an activity ticket (an event carries its own date elsewhere). */
    protected static function subjectPlace($record): ?string
    {
        $booking = $record->activityBooking;
        if (!$booking) {
            return null;
        }
        $day = $booking->booking_date?->format('d.m.Y');
        $time = $booking->getRawOriginal('slot_start_time');

        return trim(($day ?: '') . ($time ? ', ' . substr((string) $time, 0, 5) : '')) ?: null;
    }

    /** The ticket type, or the variant of an activity booking. */
    protected static function variantTitle($record): string
    {
        $name = $record->ticketType?->name;
        if (is_string($name) && $name !== '') {
            return $name;
        }
        $variant = $record->activityBooking?->variant;

        return $variant
            ? \App\Services\Activities\ActivityOrderBuilder::ro($variant->name, '—')
            : (is_array($name) ? \App\Services\Activities\ActivityOrderBuilder::ro($name, '—') : '—');
    }

    /**
     * Resolved seat details (section, row, seat) when there are any, else the raw label.
     * Paid tickets show "PARTER 2 | Rând 8 | Loc 3" instead of the checkout seat_uid.
     */
    protected static function seatText($record): ?string
    {
        $details = $record->getSeatDetails();
        if ($details) {
            $parts = array_filter([
                $details['section_name'] ?? null,
                ($details['row_label'] ?? null) ? 'Rând ' . $details['row_label'] : null,
                ($details['seat_number'] ?? null) ? 'Loc ' . $details['seat_number'] : null,
            ]);
            if (!empty($parts)) {
                return implode(' | ', $parts);
            }
        }

        return $record->seat_label;
    }

    public static function table(Table $table): Table
    {
        return $table
            // Beneficiary falls back to the order's customer: one query for the page instead of one per row.
            ->modifyQueryUsing(fn (Builder $query) => $query->with('order'))
            ->reorderableColumns()
            ->filtersLayout(\Filament\Tables\Enums\FiltersLayout::Dropdown)
            ->filtersFormColumns(2)
            ->columns([
                Tables\Columns\TextColumn::make('code')
                    ->label(__('Cod Bilet'))
                    ->icon(fn ($record) => ($record->meta['has_insurance'] ?? false) ? 'heroicon-o-shield-check' : null)
                    ->iconColor('success')
                    ->iconPosition('before')
                    // Seat under the code (the Loc column stays in "Coloane").
                    ->description(fn ($record): ?string => static::seatText($record))
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('ticketType.event.title')
                    // A ticket of the activities module (bilete.online) has no event and no ticket type: it belongs to
                    // an activity booking, so these two columns read the product and the variant instead of staying empty.
                    ->label(__('Eveniment / produs'))
                    ->state(fn ($record) => static::subjectTitle($record))
                    ->description(fn ($record) => static::subjectPlace($record))
                    ->searchable()
                    ->sortable()
                    ->limit(30)
                    ->toggleable(),
                Tables\Columns\TextColumn::make('ticketType.name')
                    ->label(__('Tip bilet / variantă'))
                    ->state(fn ($record) => static::variantTitle($record))
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('order.id')
                    ->label(__('Nr. Comandă'))
                    ->formatStateUsing(fn ($state, $record) =>
                        $state
                            ? '#' . str_pad($state, 6, '0', STR_PAD_LEFT) .
                              ($record->order?->order_number ? " ({$record->order->order_number})" : '')
                            : '-'
                    )
                    ->searchable(query: function ($query, $search) {
                        $query->whereHas('order', function ($q) use ($search) {
                            $q->where('id', 'ilike', "%{$search}%")
                              ->orWhere('order_number', 'ilike', "%{$search}%");
                        });
                    })
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('beneficiary_name')
                    ->label(__('Beneficiar'))
                    ->html()
                    ->formatStateUsing(function ($state, $record) {
                        // E-mail as the muted line (the Email column stays in "Coloane").
                        $meta = $record->meta ?? [];
                        $email = $meta['beneficiary']['email'] ?? $record->order?->customer_email ?? null;
                        $html = '<div class="font-semibold">' . e($state) . '</div>';
                        if (filled($email) && $email !== $state) {
                            $html .= '<div class="ep-sub">' . e($email) . '</div>';
                        }

                        return new HtmlString($html);
                    })
                    ->getStateUsing(function ($record) {
                        // Check if ticket has beneficiary in meta
                        $meta = $record->meta ?? [];
                        if (!empty($meta['beneficiary']['name'])) {
                            return $meta['beneficiary']['name'];
                        }
                        if (!empty($meta['beneficiary_name'])) {
                            return $meta['beneficiary_name'];
                        }
                        // Check ticket-level attendee fields
                        if (!empty($record->attendee_name)) {
                            return $record->attendee_name;
                        }
                        // Fall back to customer name from order (direct column, then meta, then customer relation)
                        $order = $record->order;
                        if (!$order) return '-';
                        return $order->customer_name
                            ?? ($order->meta['customer_name'] ?? null)
                            ?? $order->marketplaceCustomer?->name
                            ?? $order->customer?->full_name
                            ?? $order->customer_email
                            ?? '-';
                    })
                    ->searchable(query: function ($query, $search) {
                        $query->where(function ($q) use ($search) {
                            $q->where('attendee_name', 'ilike', "%{$search}%")
                              ->orWhere('meta->beneficiary->name', 'ilike', "%{$search}%")
                              ->orWhere('meta->beneficiary->email', 'ilike', "%{$search}%")
                              ->orWhereHas('order', function ($q2) use ($search) {
                                  $q2->where('customer_name', 'ilike', "%{$search}%")
                                    ->orWhere('customer_email', 'ilike', "%{$search}%");
                              })
                              ->orWhereHas('order.marketplaceCustomer', function ($q2) use ($search) {
                                  $q2->where('email', 'ilike', "%{$search}%")
                                    ->orWhere('first_name', 'ilike', "%{$search}%")
                                    ->orWhere('last_name', 'ilike', "%{$search}%");
                              });
                        });
                    })
                    ->toggleable(),
                Tables\Columns\TextColumn::make('beneficiary_email')
                    ->label(__('Email'))
                    ->getStateUsing(function ($record) {
                        // Check if ticket has beneficiary email in meta (for invitations)
                        $meta = $record->meta ?? [];
                        if (!empty($meta['beneficiary']['email'])) {
                            return $meta['beneficiary']['email'];
                        }
                        // Fall back to customer email from order
                        return $record->order?->customer?->email ?? '-';
                    })
                    ->searchable(query: function ($query, $search) {
                        $query->where(function ($q) use ($search) {
                            $q->where('meta->beneficiary->email', 'ilike', "%{$search}%")
                              ->orWhereHas('order', function ($q2) use ($search) {
                                  $q2->where('customer_email', 'ilike', "%{$search}%");
                              })
                              ->orWhereHas('order.marketplaceCustomer', function ($q2) use ($search) {
                                  $q2->where('email', 'ilike', "%{$search}%");
                              })
                              ->orWhereHas('order.customer', function ($q2) use ($search) {
                                  $q2->where('email', 'ilike', "%{$search}%");
                              });
                        });
                    })
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('status')
                    ->label(__('Status'))
                    ->html()
                    ->state(function ($record): HtmlString {
                        [$label, $tone] = match ($record->status) {
                            'valid' => [__('Valid'), 'ok'],
                            'used' => [__('Utilizat'), 'warn'],
                            'cancelled' => [__('Anulat'), 'bad'],
                            'refunded' => [__('Rambursat'), 'mute'],
                            default => [ucfirst((string) $record->status), 'mute'],
                        };
                        $html = '<span class="ep-pill ep-pill--' . $tone . '"><span class="ep-dot"></span>' . e($label) . '</span>';
                        if (! empty($record->meta['is_invitation'])) {
                            $html .= ' <span class="ep-pill ep-pill--mute">' . e(__('Invitație')) . '</span>';
                        }

                        return new HtmlString('<div class="ep-stare">' . $html . '</div>');
                    })
                    ->toggleable(),
                Tables\Columns\TextColumn::make('seat_label')
                    ->label(__('Loc'))
                    ->getStateUsing(fn ($record) => static::seatText($record))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('Data achiziție'))
                    ->dateTime('d M Y H:i', timezone: MarketplaceTz::tz())
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'valid' => __('Valid'),
                        'used' => __('Utilizat'),
                        'cancelled' => __('Anulat'),
                        'refunded' => __('Rambursat'),
                    ]),
                Tables\Filters\Filter::make('event_id')
                    ->query(fn ($query, array $data) => $query->when(
                        $data['event_id'] ?? null,
                        fn ($q, $eventId) => $q->where('event_id', $eventId)
                    ))
                    ->form([
                        \Filament\Forms\Components\Select::make('event_id')
                            ->label(__('Eveniment'))
                            ->searchable()
                            ->getSearchResultsUsing(function (string $search) {
                                $marketplace = static::getMarketplaceClient();
                                $term = '%' . mb_strtolower($search) . '%';
                                $isPgsql = \DB::getDriverName() === 'pgsql';
                                return \App\Models\Event::where('marketplace_client_id', $marketplace?->id)
                                    ->where(function ($q) use ($term, $isPgsql) {
                                        $q->whereRaw($isPgsql ? "unaccent(LOWER(title::jsonb->>'ro')) LIKE unaccent(?)" : "LOWER(JSON_UNQUOTE(JSON_EXTRACT(title, '$.ro'))) LIKE ?", [$term])
                                          ->orWhereRaw($isPgsql ? "unaccent(LOWER(title::jsonb->>'en')) LIKE unaccent(?)" : "LOWER(JSON_UNQUOTE(JSON_EXTRACT(title, '$.en'))) LIKE ?", [$term]);
                                    })
                                    ->limit(20)
                                    ->get()
                                    ->mapWithKeys(fn ($e) => [$e->id => $e->getTranslation('title', 'ro') ?: $e->name]);
                            })
                            ->getOptionLabelUsing(fn ($value) => \App\Models\Event::find($value)?->getTranslation('title', 'ro') ?? $value),
                    ]),
                Tables\Filters\TernaryFilter::make('is_invitation')
                    ->label(__('Tip'))
                    ->placeholder(__('Toate'))
                    ->trueLabel(__('Doar Invitații'))
                    ->falseLabel(__('Doar Comenzi'))
                    ->queries(
                        true: fn (Builder $query) => $query->whereJsonContains('meta->is_invitation', true),
                        false: fn (Builder $query) => $query->where(function ($q) {
                            $q->whereNull('meta->is_invitation')
                              ->orWhereJsonContains('meta->is_invitation', false);
                        }),
                    ),
                Tables\Filters\Filter::make('purchase_period')
                    ->label(__('Perioadă achiziție'))
                    ->form([
                        \Filament\Forms\Components\DatePicker::make('from')
                            ->label(__('De la'))
                            ->native(false)
                            ->displayFormat('d M Y'),
                        \Filament\Forms\Components\DatePicker::make('to')
                            ->label(__('Până la'))
                            ->native(false)
                            ->displayFormat('d M Y'),
                    ])
                    ->columns(2)
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['from'] ?? null, fn ($q, $date) => $q->whereDate('tickets.created_at', '>=', $date))
                            ->when($data['to'] ?? null, fn ($q, $date) => $q->whereDate('tickets.created_at', '<=', $date));
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];
                        if ($from = $data['from'] ?? null) {
                            $indicators['from'] = 'De la: ' . \Carbon\Carbon::parse($from)->format('d M Y');
                        }
                        if ($to = $data['to'] ?? null) {
                            $indicators['to'] = 'Până la: ' . \Carbon\Carbon::parse($to)->format('d M Y');
                        }
                        return $indicators;
                    }),
            ])
            ->bulkActions([
                \Filament\Actions\BulkActionGroup::make([
                    \Filament\Actions\BulkAction::make('change_status')
                        ->label(__('Schimbă status'))
                        ->icon('heroicon-o-arrow-path')
                        ->form([
                            \Filament\Forms\Components\Select::make('status')
                                ->label(__('Status nou'))
                                ->options([
                                    'valid' => __('Valid'),
                                    'used' => __('Utilizat'),
                                    'cancelled' => __('Anulat'),
                                ])
                                ->helperText(__('Statusul Rambursat se setează automat la rambursarea comenzii.'))
                                ->required(),
                        ])
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records, array $data) {
                            $newStatus = $data['status'];
                            $cancelledTickets = collect();

                            $records->each(function ($record) use ($newStatus, &$cancelledTickets) {
                                $oldStatus = $record->status;
                                $record->update(['status' => $newStatus]);

                                // If changing TO cancelled from a non-cancelled status, track for stock release
                                if ($newStatus === 'cancelled' && $oldStatus !== 'cancelled') {
                                    $cancelledTickets->push($record);
                                }
                            });

                            // Release stock for newly cancelled tickets
                            if ($cancelledTickets->isNotEmpty()) {
                                $order = $cancelledTickets->first()->order;
                                if ($order) {
                                    $order->releaseStockForTickets($cancelledTickets);
                                }
                            }

                            \Filament\Notifications\Notification::make()
                                ->title('Status actualizat pentru ' . $records->count() . ' bilete')
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    \Filament\Actions\BulkAction::make('export_data')
                        ->label(__('Export date'))
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('info')
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records) {
                            $ids = $records->pluck('id')->implode(',');
                            return redirect(url('/marketplace/tickets-export-csv?ids=' . $ids));
                        })
                        ->deselectRecordsAfterCompletion(),
                    \Filament\Actions\BulkAction::make('bulk_delete')
                        ->label(__('Șterge'))
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading(__('Șterge biletele selectate'))
                        ->modalDescription(__('Biletele valide/utilizate care aparțin unei comenzi active nu pot fi șterse. Biletele orfane (comanda a fost ștearsă) se pot șterge indiferent de status.'))
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records) {
                            // Pre-load which order_ids still exist so we can detect orphans
                            // (tickets whose order was deleted leaving order_id NULL, or
                            // whose order_id no longer resolves to a row).
                            $orderIds = $records->pluck('order_id')->filter()->unique()->values();
                            $existingOrderIds = $orderIds->isEmpty()
                                ? collect()
                                : \App\Models\Order::whereIn('id', $orderIds)->pluck('id')->flip();

                            $protected = ['valid', 'used'];
                            $deletable = $records->filter(function ($r) use ($protected, $existingOrderIds) {
                                $hasActiveOrder = $r->order_id && $existingOrderIds->has($r->order_id);
                                // Orphan tickets (no active order) are always deletable
                                if (!$hasActiveOrder) return true;
                                return !in_array($r->status, $protected, true);
                            });

                            $skipped = $records->count() - $deletable->count();
                            $deletable->each(fn ($r) => $r->delete());

                            $msg = $deletable->count() . ' bilete șterse.';
                            if ($skipped > 0) $msg .= " {$skipped} bilete protejate (valide/utilizate din comenzi active) au fost ignorate.";
                            \Filament\Notifications\Notification::make()->title($msg)->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTickets::route('/'),
            'view' => Pages\ViewTicket::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
