<?php

namespace App\Filament\Marketplace\Resources\ContactListResource\Pages;

use App\Filament\Marketplace\Resources\ContactListResource;
use App\Filament\Marketplace\Resources\MarketplaceCustomerResource;
use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Models\MarketplaceCustomer;
use App\Support\MarketplaceTz;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms;
use Filament\Resources\Pages\Page;
use Filament\Support\Facades\FilamentView;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Filament\Tables\View\TablesRenderHook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

class ManageSubscribers extends Page implements HasTable
{
    // Fara TranslatesPageLabels: ambele trait-uri definesc getTitle().
    use \App\Filament\Marketplace\Concerns\HasRecordChrome;

    use InteractsWithTable;
    use HasMarketplaceContext;

    protected static string $resource = ContactListResource::class;
    protected string $view = 'filament.marketplace.pages.manage-subscribers';

    public $record;

    /** Quick view: all | active | out. */
    #[Url]
    public string $scope = 'all';

    /** Ids on the current page who unsubscribed through an email link. */
    protected ?array $linkUnsubscribed = null;

    public function mount($record): void
    {
        $this->record = static::getResource()::resolveRecordRouteBinding($record);
        abort_unless((bool) $this->record, 404);
    }

    public function boot(): void
    {
        FilamentView::registerRenderHook(
            TablesRenderHook::TOOLBAR_START,
            fn (): string => view('filament.marketplace.comms.subscriber-views', [
                'counts' => $this->scopeCounts(),
                'active' => $this->scope,
            ])->render(),
            scopes: static::class,
        );
    }

    public function setScope(string $scope): void
    {
        $this->scope = in_array($scope, ['active', 'out'], true) ? $scope : 'all';
        $this->deselectAllTableRecords();
        $this->resetPage();
    }

    protected function recordChromeTitle(): string
    {
        return (string) $this->record->name;
    }

    protected function recordChromePills(): array
    {
        return [
            $this->record->isDynamic() ? [__('Dinamică'), 'info'] : [__('Manuală'), 'mute'],
            $this->record->is_active ? [__('Activă'), 'ok'] : [__('Inactivă'), 'mute'],
        ];
    }

    protected function recordChromeMeta(): array
    {
        return [
            __('Membrii listei'),
            $this->record->isDynamic()
                ? __('Ultima sincronizare') . ': ' . ($this->record->last_synced_at ? $this->record->last_synced_at->diffForHumans() : __('niciodată'))
                : null,
        ];
    }

    public function getBreadcrumbs(): array
    {
        return [
            ContactListResource::getUrl('index') => __('Liste de contacte'),
            ContactListResource::getUrl('edit', ['record' => $this->record]) => (string) $this->record->name,
            __('Membri'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('add_subscriber')
                ->label(__('Add Subscriber'))
                ->icon('heroicon-o-plus')
                ->form([
                    Forms\Components\Select::make('customer_id')
                        ->label(__('Customer'))
                        ->searchable()
                        ->getSearchResultsUsing(function (string $search) {
                            $marketplace = static::getMarketplaceClient();

                            return ContactListResource::searchCustomers(
                                MarketplaceCustomer::where('marketplace_client_id', $marketplace?->id)
                                    ->whereDoesntHave('contactLists', function ($q) {
                                        $q->where('marketplace_contact_lists.id', $this->record->id);
                                    }),
                                $search
                            )
                                ->limit(20)
                                ->get()
                                ->mapWithKeys(fn ($c) => [$c->id => "{$c->full_name} <{$c->email}>"])
                                ->toArray();
                        })
                        ->getOptionLabelUsing(function ($value) {
                            $c = MarketplaceCustomer::where('marketplace_client_id', static::getMarketplaceClient()?->id)->find($value);

                            return $c ? "{$c->full_name} <{$c->email}>" : null;
                        })
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $this->record->addSubscriber($data['customer_id']);
                }),

            Action::make('edit_list')
                ->label(__('Editează lista'))
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->url(fn () => ContactListResource::getUrl('edit', ['record' => $this->record])),
        ];
    }

    /** Members of this list, optionally only the subscribed or the other ones. */
    protected function membersQuery(string $scope = 'all'): Builder
    {
        return MarketplaceCustomer::query()
            ->whereHas('contactLists', function ($q) use ($scope) {
                $q->where('marketplace_contact_lists.id', $this->record->id);
                if ($scope === 'active') {
                    $q->where('marketplace_contact_list_members.status', 'subscribed');
                } elseif ($scope === 'out') {
                    $q->where('marketplace_contact_list_members.status', '!=', 'subscribed');
                }
            });
    }

    protected function scopeCounts(): array
    {
        $all = $this->membersQuery()->count();
        $active = $this->membersQuery('active')->count();

        return ['all' => $all, 'active' => $active, 'out' => $all - $active];
    }

    protected function pivot(MarketplaceCustomer $customer): ?object
    {
        return $customer->contactLists->firstWhere('id', $this->record->id)?->pivot;
    }

    /** Lists built on "actively unsubscribed" are the one audience that still gets emails. */
    protected function targetsUnsubscribers(): bool
    {
        return collect($this->record->getRules())->pluck('type')->contains('has_actively_unsubscribed');
    }

    /** Did this customer use the unsubscribe link? Same match as the send-time filter. */
    protected function unsubscribedByLink(MarketplaceCustomer $customer): bool
    {
        if ($this->linkUnsubscribed === null) {
            $records = $this->getTableRecords();
            $this->linkUnsubscribed = $this->findLinkUnsubscribed(
                collect($records instanceof \Illuminate\Support\Collection ? $records->all() : $records->items())
            );
        }

        return isset($this->linkUnsubscribed[$customer->id]);
    }

    protected function findLinkUnsubscribed(\Illuminate\Support\Collection $customers): array
    {
        if ($customers->isEmpty()) {
            return [];
        }

        $emails = $customers->mapWithKeys(fn ($c) => [$c->id => mb_strtolower(trim((string) $c->email))]);
        $rows = DB::table('marketplace_newsletter_recipients as r')
            ->join('marketplace_newsletters as n', 'n.id', '=', 'r.newsletter_id')
            ->where('n.marketplace_client_id', $this->record->marketplace_client_id)
            ->where(fn ($w) => $w->whereNotNull('r.unsubscribed_at')->orWhere('r.status', 'unsubscribed'))
            ->where(function ($w) use ($emails) {
                $w->whereIn('r.marketplace_customer_id', $emails->keys()->all())
                    ->orWhereIn(DB::raw('LOWER(TRIM(r.email))'), $emails->filter()->values()->all());
            })
            ->get(['r.marketplace_customer_id', 'r.email']);

        $ids = $rows->pluck('marketplace_customer_id')->filter()->flip();
        $mails = $rows->map(fn ($r) => mb_strtolower(trim((string) $r->email)))->filter()->flip();

        return $emails->filter(fn ($email, $id) => isset($ids[$id]) || isset($mails[$email]))
            ->map(fn () => true)
            ->all();
    }

    protected function statusCell(MarketplaceCustomer $customer): string
    {
        $pivot = $this->pivot($customer);
        $status = (string) ($pivot?->status ?? '');
        $byLink = $this->unsubscribedByLink($customer);
        $date = $pivot?->unsubscribed_at ? Carbon::parse($pivot->unsubscribed_at)->setTimezone(MarketplaceTz::tz())->format('d.m.Y') : null;

        [$label, $tone, $note] = match ($status) {
            'subscribed' => [__('Abonat'), 'ep-pill--ok', $byLink && ! $this->targetsUnsubscribers() ? __('nu primește: s-a dezabonat din email') : null],
            'unsubscribed' => $byLink
                ? [__('Dezabonat'), 'ep-pill--bad', __('din linkul din email')]
                : [__('Dezabonat'), 'ep-pill--mute', __('scos manual sau din preferințe')],
            'removed' => [__('Scos'), 'ep-pill--mute', __('nu mai corespunde regulilor')],
            'bounced' => [__('Respins'), 'ep-pill--warn', null],
            default => [$status ?: '—', 'ep-pill--mute', null],
        };

        $sub = implode(' · ', array_filter([$status === 'subscribed' ? null : $date, $note]));

        return '<span class="ep-pill ' . $tone . '">' . e($label) . '</span>'
            . ($sub !== '' ? '<div class="ep-sub">' . e($sub) . '</div>' : '');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->membersQuery($this->scope)
                ->with(['contactLists' => fn ($q) => $q->where('marketplace_contact_lists.id', $this->record->id)]))
            ->columns([
                Tables\Columns\TextColumn::make('full_name')
                    ->label(__('Membru'))
                    ->state(fn (MarketplaceCustomer $record): string => $record->full_name ?: (string) $record->email)
                    ->description(fn (MarketplaceCustomer $record) => $record->email)
                    ->weight('medium')
                    ->url(fn (MarketplaceCustomer $record) => MarketplaceCustomerResource::getUrl('view', ['record' => $record]))
                    ->searchable(['first_name', 'last_name', 'email']),

                Tables\Columns\TextColumn::make('member_status')
                    ->label(__('Stare'))
                    ->html()
                    ->state(fn (MarketplaceCustomer $record): string => $this->statusCell($record)),

                Tables\Columns\TextColumn::make('subscribed_at')
                    ->label(__('Adăugat în listă'))
                    ->state(fn (MarketplaceCustomer $record) => $this->pivot($record)?->subscribed_at)
                    ->dateTime('d.m.Y H:i', timezone: MarketplaceTz::tz())
                    ->extraAttributes(['class' => 'ep-nowrap']),
            ])
            ->recordActions([
                Action::make('resubscribe')
                    ->label(__('Reabonează'))
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription(fn (MarketplaceCustomer $record) => ! $this->targetsUnsubscribers() && isset($this->findLinkUnsubscribed(collect([$record]))[$record->id])
                        ? __('Revine în listă, dar tot nu va primi newslettere: s-a dezabonat din linkul dintr-un email.')
                        : __('Revine în listă ca abonat.'))
                    ->visible(fn (MarketplaceCustomer $record) => ($this->pivot($record)?->status ?? 'subscribed') !== 'subscribed')
                    ->action(function (MarketplaceCustomer $record): void {
                        $this->record->addSubscriber($record->id);
                    }),
                Action::make('unsubscribe')
                    ->label(__('Dezabonează'))
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (MarketplaceCustomer $record) => $this->pivot($record)?->status === 'subscribed')
                    ->action(function (MarketplaceCustomer $record): void {
                        $this->record->removeSubscriber($record->id);
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('unsubscribe_selected')
                    ->label(__('Unsubscribe Selected'))
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->deselectRecordsAfterCompletion()
                    ->action(function ($records): void {
                        foreach ($records as $record) {
                            // Cei deja scosi isi pastreaza data si motivul.
                            if ($this->record->activeSubscribers()->whereKey($record->id)->exists()) {
                                $this->record->removeSubscriber($record->id);
                            }
                        }
                    }),
            ]);
    }
}
