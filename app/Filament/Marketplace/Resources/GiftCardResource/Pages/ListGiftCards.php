<?php

namespace App\Filament\Marketplace\Resources\GiftCardResource\Pages;

use App\Filament\Marketplace\Resources\GiftCardResource;
use App\Models\MarketplaceGiftCard;
use App\Services\GiftCards\GiftCardOrders;
use App\Services\Passes\PassMode;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ListGiftCards extends ListRecords
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;
    use \App\Filament\Marketplace\Concerns\HasListChrome;

    protected static string $resource = GiftCardResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string|Htmlable
    {
        return $this->listHeading(__('Carduri cadou'));
    }

    /** Soldul datorat clienților și mișcările lunii (cardurile plătite). */
    public function getSubheading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        $client = GiftCardResource::getMarketplaceClient();
        if (!$client) {
            return null;
        }
        $money = fn ($v) => number_format((float) $v, 2, ',', '.') . ' lei';
        $active = MarketplaceGiftCard::where('marketplace_client_id', $client->id)
            ->where('status', MarketplaceGiftCard::STATUS_ACTIVE)
            ->where('expires_at', '>', now());
        $month = \App\Models\MarketplaceGiftCardTransaction::where('marketplace_client_id', $client->id)
            ->where('created_at', '>=', now()->startOfMonth());
        $sum = fn (string $type) => abs((float) (clone $month)->where('type', $type)->sum('amount'));

        $text = __('Sold datorat clienților') . ': ' . $money((clone $active)->sum('balance')) . ' (' . (clone $active)->count() . ' ' . __('carduri active') . ')'
            . ' · ' . __('Luna aceasta') . ': ' . __('vândute') . ' ' . $money($sum('purchase'))
            . ', ' . __('folosite') . ' ' . $money($sum('redemption') - $sum('refund'))
            . ', ' . __('expirate') . ' ' . $money($sum('expiry'));

        return new \Illuminate\Support\HtmlString('<span style="display:block;font-size:14px;line-height:20px">' . e($text) . '</span>');
    }

    protected function getHeaderActions(): array
    {
        $client = fn () => GiftCardResource::getMarketplaceClient();
        $mode = fn () => $client() ? PassMode::get($client(), GiftCardOrders::SETTING) : PassMode::OFF;

        return [
            Actions\Action::make('giftCardMode')
                ->label(fn () => __('Vânzare') . ': ' . PassMode::LABELS[$mode()])
                ->icon('heroicon-o-power')
                ->color('gray')
                ->modalHeading(__('Vânzarea cardurilor cadou pe site'))
                ->modalDescription(__('Cardurile deja cumpărate rămân valabile oricum. În test, doar cine are linkul de test vede formularul, iar plata poate fi simulată.'))
                ->fillForm(fn () => ['mode' => $mode()])
                ->schema([
                    Forms\Components\Radio::make('mode')->label(__('Vânzarea'))->options(PassMode::LABELS)->required(),
                ])
                ->action(function (array $data) use ($client) {
                    if ($client()) {
                        PassMode::set($client(), $data['mode'], GiftCardOrders::SETTING);
                        Notification::make()->success()->title(__('Setarea a fost salvată'))->send();
                    }
                }),
            Actions\Action::make('giftCardTestLink')
                ->label(__('Deschide linkul de test'))
                ->icon('heroicon-o-beaker')
                ->color('warning')
                ->visible(fn () => $mode() === PassMode::TEST)
                ->url(function () use ($client) {
                    $domain = rtrim((string) $client()?->domain, '/');
                    if ($domain !== '' && !str_starts_with($domain, 'http')) {
                        $domain = 'https://' . $domain;
                    }

                    return $domain . '/card-cadou?test=' . PassMode::testKey($client());
                }, shouldOpenInNewTab: true),
            Actions\Action::make('salesBySource')
                ->label(__('Vânzări pe surse'))
                ->icon('heroicon-o-chart-bar')
                ->color('gray')
                ->modalHeading(__('De unde vin cumpărătorii'))
                ->modalDescription(__('Cardurile plătite, după secțiunea de pe site din care a venit cumpărătorul.'))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel(__('Închide'))
                ->modalContent(function () use ($client) {
                    $labels = [
                        'acasa' => 'Acasă, banner', 'acasa-banda' => 'Acasă, banda de sezon', 'listare-banda' => 'Listări, banda de sezon',
                        'meniu' => 'Meniul de sus', 'eveniment' => 'Pagina evenimentului', 'soldout' => 'Eveniment sold-out',
                        'artist' => 'Pagina artistului', 'locatie' => 'Pagina locației', 'organizator' => 'Pagina organizatorului',
                        'multumim' => 'Mulțumim (după plată)', 'comanda' => 'Biletele comenzii', 'cont' => 'Contul clientului',
                        'cont-gol' => 'Cont, fără bilete', 'cont-carduri' => 'Cont, Carduri cadou', 'blog' => 'Articol de blog',
                        'blog-lista' => 'Lista de articole', 'cautare' => 'Căutare fără rezultate', '404' => 'Pagina 404', 'calendar' => 'Calendar',
                    ];
                    $orders = \App\Models\Order::where('marketplace_client_id', $client()?->id)
                        ->where('source', GiftCardOrders::SOURCE)
                        ->whereIn('status', ['paid', 'confirmed', 'completed', 'partially_refunded'])
                        ->get(['id', 'total', 'meta']);
                    $rows = $orders->groupBy(fn ($o) => (string) ($o->meta['gift_card_src'] ?? ''))
                        ->map(fn ($g, $src) => [
                            'label' => $src === '' ? __('Direct / necunoscut') : ($labels[$src] ?? (str_starts_with($src, 'artist-') ? __('Pagina artistului') . ': ' . substr($src, 7) : (str_starts_with($src, 'grila-') ? __('Grilă') . ': ' . substr($src, 6) : (str_contains($src, 'banda-') ? __('Banda de sezon') . ': ' . $src : $src)))),
                            'count' => $g->count(),
                            'total' => (float) $g->sum('total'),
                        ])
                        ->sortByDesc('total')->values();
                    $h = fn ($v) => e((string) $v);
                    $html = '<table style="width:100%;border-collapse:collapse;font-size:14px"><thead><tr style="text-align:left;color:#64748b;font-size:12px">'
                        . '<th style="padding:8px 6px">' . __('Sursa') . '</th><th style="padding:8px 6px;text-align:right">' . __('Carduri') . '</th><th style="padding:8px 6px;text-align:right">' . __('Valoare') . '</th></tr></thead><tbody>';
                    foreach ($rows as $r) {
                        $html .= '<tr style="border-top:1px solid #e2e8f0"><td style="padding:8px 6px">' . $h($r['label']) . '</td><td style="padding:8px 6px;text-align:right">' . $r['count'] . '</td><td style="padding:8px 6px;text-align:right;font-weight:700">' . number_format($r['total'], 2, ',', '.') . ' lei</td></tr>';
                    }
                    if ($rows->isEmpty()) {
                        $html .= '<tr><td colspan="3" style="padding:12px 6px;color:#64748b">' . __('Încă nu sunt carduri plătite.') . '</td></tr>';
                    }
                    $html .= '</tbody></table>';

                    return new \Illuminate\Support\HtmlString($html);
                }),
            Actions\Action::make('exportLedger')
                ->label(__('Export registru'))
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->modalHeading(__('Registrul cardurilor cadou'))
                ->modalDescription(__('Toate mișcările din perioadă: vânzări, folosiri (cu organizatorul evenimentului), întoarceri, ajustări, expirări.'))
                ->fillForm(fn () => ['from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()])
                ->schema([
                    Forms\Components\DatePicker::make('from')->label(__('De la'))->required(),
                    Forms\Components\DatePicker::make('to')->label(__('Până la'))->required(),
                ])
                ->action(function (array $data) use ($client) {
                    $clientId = $client()?->id;
                    $from = \Illuminate\Support\Carbon::parse($data['from'], 'Europe/Bucharest')->startOfDay()->utc();
                    $to = \Illuminate\Support\Carbon::parse($data['to'], 'Europe/Bucharest')->endOfDay()->utc();
                    $labels = ['purchase' => 'vânzare', 'redemption' => 'folosire', 'refund' => 'întoarcere pe card', 'adjustment' => 'ajustare', 'expiry' => 'expirare', 'activation' => 'activare', 'cancellation' => 'anulare', 'revocation' => 'revocare'];

                    return response()->streamDownload(function () use ($clientId, $from, $to, $labels) {
                        $out = fopen('php://output', 'w');
                        fwrite($out, "\xEF\xBB\xBF");
                        fputcsv($out, ['Data', 'Card', 'Tip', 'Suma (lei)', 'Sold după', 'Comanda', 'Organizator', 'Descriere']);
                        \App\Models\MarketplaceGiftCardTransaction::where('marketplace_client_id', $clientId)
                            ->whereBetween('created_at', [$from, $to])
                            ->where('type', '!=', 'activation')
                            ->with(['giftCard:id,code', 'order:id,order_number,marketplace_organizer_id', 'order.marketplaceOrganizer:id,name'])
                            ->orderBy('id')
                            ->chunk(500, function ($rows) use ($out, $labels) {
                                foreach ($rows as $t) {
                                    fputcsv($out, [
                                        $t->created_at?->timezone('Europe/Bucharest')->format('d.m.Y H:i'),
                                        $t->giftCard?->masked_code ?? $t->giftCard?->code,
                                        $labels[$t->type] ?? $t->type,
                                        number_format((float) $t->amount, 2, ',', ''),
                                        number_format((float) $t->balance_after, 2, ',', ''),
                                        $t->order?->order_number,
                                        $t->type === 'redemption' ? $t->order?->marketplaceOrganizer?->name : null,
                                        $t->description,
                                    ]);
                                }
                            });
                        fclose($out);
                    }, 'registru-carduri-cadou-' . now()->format('Ymd') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
                }),
            Actions\CreateAction::make()->visible(fn () => GiftCardResource::canManage()),
        ];
    }

    public function getTabs(): array
    {
        // Cards past expires_at still marked "active" count as expired, like isExpired() in the model.
        $scope = fn (?string $status) => function (Builder $query) use ($status): Builder {
            return match ($status) {
                null => $query,
                MarketplaceGiftCard::STATUS_ACTIVE => $query->where('status', $status)
                    ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now())),
                MarketplaceGiftCard::STATUS_EXPIRED => $query->where(fn ($q) => $q->where('status', $status)
                    ->orWhere(fn ($q) => $q->where('status', MarketplaceGiftCard::STATUS_ACTIVE)->where('expires_at', '<=', now()))),
                default => $query->where('status', $status),
            };
        };

        $count = fn (?string $status = null) => fn () => number_format(
            $scope($status)(static::getResource()::getEloquentQuery())->count(), 0, ',', '.'
        );

        $tab = fn (string $label, string $status) => Tab::make($label)
            ->modifyQueryUsing(fn (Builder $query) => $scope($status)($query))
            ->badge($count($status));

        return [
            'all' => Tab::make(__('Toate'))->badge($count()),
            'pending' => $tab('În așteptare', MarketplaceGiftCard::STATUS_PENDING),
            'active' => $tab('Active (listă)', MarketplaceGiftCard::STATUS_ACTIVE),
            'used' => $tab('Epuizate', MarketplaceGiftCard::STATUS_USED),
            'expired' => $tab('Expirate', MarketplaceGiftCard::STATUS_EXPIRED),
            'closed' => Tab::make('Anulate / revocate')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [
                    MarketplaceGiftCard::STATUS_CANCELLED,
                    MarketplaceGiftCard::STATUS_REVOKED,
                ]))
                ->badge(function () {
                    return number_format(static::getResource()::getEloquentQuery()
                        ->whereIn('status', [MarketplaceGiftCard::STATUS_CANCELLED, MarketplaceGiftCard::STATUS_REVOKED])
                        ->count(), 0, ',', '.');
                }),
        ];
    }
}
