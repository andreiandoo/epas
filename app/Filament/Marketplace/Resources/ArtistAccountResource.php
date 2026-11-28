<?php

namespace App\Filament\Marketplace\Resources;

use App\Filament\Marketplace\Concerns\HasMarketplaceContext;
use App\Filament\Marketplace\Resources\ArtistAccountResource\Pages;
use App\Models\Artist;
use App\Models\MarketplaceArtistAccount;
use App\Models\MarketplaceArtistAccountMicroservice;
use App\Services\ArtistAccount\ArtistAccountApprovalService;
use App\Services\ExtendedArtist\ExtendedArtistAccess;
use App\Support\SearchHelper;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components as SC;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ArtistAccountResource extends Resource
{
    use \App\Filament\Marketplace\Concerns\TranslatesResourceLabels;

    use HasMarketplaceContext;

    protected static ?string $model = MarketplaceArtistAccount::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-identification';
    protected static ?string $navigationLabel = 'Conturi Artist';
    protected static ?string $modelLabel = 'Cont Artist';
    protected static ?string $pluralModelLabel = 'Conturi Artist';

    // Nest under the existing "Artiști" menu item so artist content + artist
    // accounts live next to each other in the sidebar.
    protected static ?string $navigationParentItem = 'Artiști';
    protected static ?int $navigationSort = 5;

    /** Show pending count as a sidebar badge (warning color) so admins see
     *  inbound requests without having to open the page. */
    public static function getNavigationBadge(): ?string
    {
        $marketplace = static::getMarketplaceClient();
        if (!$marketplace) {
            return null;
        }

        $count = static::getEloquentQuery()->where('status', 'pending')->count();
        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getEloquentQuery(): Builder
    {
        $marketplace = static::getMarketplaceClient();
        return parent::getEloquentQuery()
            ->where('marketplace_client_id', $marketplace?->id);
    }

    /**
     * True dacă microserviciul Extended Artist este activat la nivel
     * marketplace_client. Doar atunci sectiunea apare in pagina de view.
     */
    public static function isExtendedArtistMicroserviceActive(?int $marketplaceClientId): bool
    {
        return app(ExtendedArtistAccess::class)
            ->isAvailableForMarketplace($marketplaceClientId);
    }

    /**
     * The form is intentionally read-only-ish — admins shouldn't edit account
     * fields directly. Lifecycle changes go through Filament actions
     * (Approve/Reject/Suspend/Reactivate/LinkArtist) which delegate to the
     * approval service. Form is used only by the View page.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            SC\View::make('filament.marketplace.artists.account-styles')->columnSpanFull(),
            SC\Grid::make(['default' => 1, 'lg' => 4])->schema([
                SC\Group::make()->columnSpan(['default' => 'full', 'lg' => 3])->schema([
                    SC\Section::make(__('Mesaj de revendicare'))
                        ->icon('heroicon-o-chat-bubble-left-ellipsis')
                        ->extraAttributes(['class' => 'ep-aa-claim'])
                        ->visible(fn (?MarketplaceArtistAccount $record) => (!empty($record?->claim_message) || !empty($record?->claim_proof)) && ($record?->status === 'pending') === true)
                        ->schema([
                            Forms\Components\Textarea::make('claim_message')
                                ->label(__('Mesaj de la aplicant'))
                                ->disabled()
                                ->rows(4),
                            Forms\Components\Placeholder::make('claim_proof_links')
                                ->label(__('Linkuri de dovadă'))
                                ->visible(fn (?MarketplaceArtistAccount $record) => !empty($record?->claim_proof))
                                ->content(function (?MarketplaceArtistAccount $record) {
                                    $proofs = $record?->claim_proof ?? [];
                                    if (empty($proofs)) {
                                        return '—';
                                    }
                                    $items = array_map(
                                        fn ($url) => '<li><a href="' . htmlspecialchars($url) . '" target="_blank" rel="noopener noreferrer" class="ep-aa-link">' . htmlspecialchars($url) . '</a></li>',
                                        $proofs
                                    );
                                    return new \Illuminate\Support\HtmlString('<ul style="margin:0;padding-left:18px">' . implode('', $items) . '</ul>');
                                }),
                        ]),

                    SC\Section::make(__('Aplicant'))
                        ->icon('heroicon-o-user')
                        ->schema([
                            Forms\Components\TextInput::make('first_name')
                                ->label(__('Prenume'))
                                ->disabled(),
                            Forms\Components\TextInput::make('last_name')
                                ->label(__('Nume'))
                                ->disabled(),
                            Forms\Components\TextInput::make('locale')
                                ->label(__('Limbă'))
                                ->disabled(),
                            Forms\Components\TextInput::make('email')
                                ->label(__('Email'))
                                ->disabled(),
                            Forms\Components\TextInput::make('phone')
                                ->label(__('Telefon'))
                                ->disabled(),
                            Forms\Components\Placeholder::make('email_verified_state')
                                ->label(__('Email verificat'))
                                ->content(fn (?MarketplaceArtistAccount $record) => $record?->isEmailVerified()
                                    ? new \Illuminate\Support\HtmlString('<span class="ep-rec-pill ep-rec-pill--ok ep-aa-pill">' . e(__('Da')) . ', ' . e($record->email_verified_at->translatedFormat('d M Y, H:i')) . '</span>')
                                    : new \Illuminate\Support\HtmlString('<span class="ep-rec-pill ep-rec-pill--bad ep-aa-pill">' . e(__('Nu')) . '</span>')),
                            Forms\Components\Placeholder::make('verification_email_status')
                                ->label(__('Email de verificare trimis'))
                                ->columnSpanFull()
                                ->content(function (?MarketplaceArtistAccount $record) {
                                    if (!$record) {
                                        return '—';
                                    }
                                    $log = DB::table('marketplace_email_logs')
                                        ->where('marketplace_client_id', $record->marketplace_client_id)
                                        ->where('to_email', $record->email)
                                        ->where('template_slug', 'artist_email_verification')
                                        ->orderByDesc('id')
                                        ->first();
                                    if (!$log) {
                                        return new \Illuminate\Support\HtmlString('<span class="ep-aa-mute">' . e(__('Niciun email de verificare găsit în loguri')) . '</span>');
                                    }
                                    [$bg, $lbl] = match ($log->status) {
                                        'sent' => ['info', __('Trimis')],
                                        'delivered' => ['ok', __('Livrat')],
                                        'opened' => ['ok', __('Deschis')],
                                        'clicked' => ['ok', __('Click')],
                                        'bounced' => ['bad', __('Bounced')],
                                        'failed' => ['bad', __('Eșuat')],
                                        'pending' => ['warn', __('În așteptare')],
                                        default => ['mute', $log->status ?? '—'],
                                    };
                                    $when = $log->sent_at ?? $log->created_at;
                                    $whenStr = $when ? \Illuminate\Support\Carbon::parse($when)->translatedFormat('d M Y, H:i') : '';
                                    $url = EmailLogResource::getUrl('view', ['record' => $log->id]);
                                    $err = !empty($log->error_message)
                                        ? '<div class="ep-aa-bad" style="margin-top:4px;font-size:12px">' . htmlspecialchars($log->error_message) . '</div>'
                                        : '';
                                    return new \Illuminate\Support\HtmlString(
                                        '<a href="' . htmlspecialchars($url) . '" target="_blank" rel="noopener noreferrer" style="text-decoration:none">'
                                        . '<span class="ep-rec-pill ep-rec-pill--' . $bg . ' ep-aa-pill">' . htmlspecialchars($lbl) . '</span>'
                                        . '</a>'
                                        . ($whenStr ? ' <span class="ep-aa-mute" style="font-size:13px">' . $whenStr . '</span>' : '')
                                        . ' <span class="ep-aa-link" style="font-size:12px">(#' . $log->id . ' — ' . e(__('vezi logul')) . ')</span>'
                                        . $err
                                    );
                                }),
                        ])->columns(['default' => 1, 'md' => 3]),

                    SC\Section::make(__('Profil revendicat'))
                        ->icon('heroicon-o-musical-note')
                        ->schema([
                            Forms\Components\Placeholder::make('artist_link')
                                ->label(__('Artist asociat'))
                                ->content(function (?MarketplaceArtistAccount $record) {
                                    if (!$record || !$record->artist_id) {
                                        return new \Illuminate\Support\HtmlString('<span class="ep-aa-mute">— ' . e(__('niciun artist asociat')) . ' —</span>');
                                    }
                                    $artist = $record->artist;
                                    if (!$artist) {
                                        return new \Illuminate\Support\HtmlString('<span class="ep-aa-bad">' . e(__('Artist ID')) . ' ' . $record->artist_id . ' (' . e(__('înregistrare lipsă')) . ')</span>');
                                    }
                                    $url = ArtistResource::getUrl('edit', ['record' => $artist->id]);
                                    return new \Illuminate\Support\HtmlString(
                                        '<a href="' . htmlspecialchars($url) . '" class="ep-aa-link" style="font-weight:600">' . htmlspecialchars($artist->name) . '</a>'
                                        . ' <span class="ep-aa-mute" style="font-size:13px">(/' . htmlspecialchars($artist->slug) . ')</span>'
                                    );
                                }),
                        ]),

                    SC\Section::make(__('Mesaj de revendicare'))
                        ->icon('heroicon-o-chat-bubble-left-ellipsis')
                        ->extraAttributes(['class' => 'ep-aa-claim'])
                        ->visible(fn (?MarketplaceArtistAccount $record) => (!empty($record?->claim_message) || !empty($record?->claim_proof)) && ($record?->status === 'pending') === false)
                        ->schema([
                            Forms\Components\Textarea::make('claim_message')
                                ->label(__('Mesaj de la aplicant'))
                                ->disabled()
                                ->rows(4),
                            Forms\Components\Placeholder::make('claim_proof_links')
                                ->label(__('Linkuri de dovadă'))
                                ->visible(fn (?MarketplaceArtistAccount $record) => !empty($record?->claim_proof))
                                ->content(function (?MarketplaceArtistAccount $record) {
                                    $proofs = $record?->claim_proof ?? [];
                                    if (empty($proofs)) {
                                        return '—';
                                    }
                                    $items = array_map(
                                        fn ($url) => '<li><a href="' . htmlspecialchars($url) . '" target="_blank" rel="noopener noreferrer" class="ep-aa-link">' . htmlspecialchars($url) . '</a></li>',
                                        $proofs
                                    );
                                    return new \Illuminate\Support\HtmlString('<ul style="margin:0;padding-left:18px">' . implode('', $items) . '</ul>');
                                }),
                        ]),

                    SC\Section::make(__('Extended Artist'))
                        ->icon('heroicon-o-sparkles')
                        ->visible(fn (?MarketplaceArtistAccount $record) => $record
                            && self::isExtendedArtistMicroserviceActive($record->marketplace_client_id))
                        ->schema([
                            Forms\Components\Placeholder::make('extended_artist_status')
                                ->label(__('Status'))
                                ->content(function (?MarketplaceArtistAccount $record) {
                                    if (!$record) {
                                        return '—';
                                    }

                                    $access = app(ExtendedArtistAccess::class);
                                    $row = $record->extendedArtistActivation();

                                    if (!$row) {
                                        return new \Illuminate\Support\HtmlString(
                                            '<span class="ep-rec-pill ep-rec-pill--mute ep-aa-pill">' . e(__('Inactiv')) . '</span>'
                                        );
                                    }

                                    [$bg, $label] = match ($row->status) {
                                        MarketplaceArtistAccountMicroservice::STATUS_ACTIVE => ['ok', __('Activ')],
                                        MarketplaceArtistAccountMicroservice::STATUS_TRIAL => ['info', __('În trial')],
                                        MarketplaceArtistAccountMicroservice::STATUS_CANCELLED => ['warn', __('Cancelat (acces până la expirare)')],
                                        MarketplaceArtistAccountMicroservice::STATUS_EXPIRED => ['bad', __('Expirat')],
                                        MarketplaceArtistAccountMicroservice::STATUS_SUSPENDED => ['mute', __('Suspendat')],
                                        default => ['mute', $row->status ?? '—'],
                                    };

                                    $details = [];
                                    if ($row->granted_by) {
                                        $sourceLabel = match ($row->granted_by) {
                                            MarketplaceArtistAccountMicroservice::GRANTED_ADMIN_OVERRIDE => __('Activat manual de admin'),
                                            MarketplaceArtistAccountMicroservice::GRANTED_SELF_PURCHASE => __('Plătit de artist'),
                                            MarketplaceArtistAccountMicroservice::GRANTED_TRIAL => __('Trial gratuit'),
                                            default => $row->granted_by,
                                        };
                                        $details[] = e($sourceLabel);
                                    }
                                    if ($row->granted_by === MarketplaceArtistAccountMicroservice::GRANTED_ADMIN_OVERRIDE && $row->grantedByUser) {
                                        $details[] = e(__('de')) . ' ' . htmlspecialchars($row->grantedByUser->name);
                                    }
                                    if ($row->trial_ends_at) {
                                        $details[] = e(__('Trial până')) . ': ' . $row->trial_ends_at->translatedFormat('d M Y');
                                    }
                                    if ($row->expires_at) {
                                        $details[] = e(__('Următoarea facturare')) . ': ' . $row->expires_at->translatedFormat('d M Y');
                                    }
                                    if ($row->cancelled_at) {
                                        $details[] = e(__('Cancelat la')) . ': ' . $row->cancelled_at->translatedFormat('d M Y, H:i');
                                    }

                                    $detailsHtml = !empty($details)
                                        ? '<div class="ep-aa-soft" style="margin-top:8px;font-size:13px">' . implode(' • ', $details) . '</div>'
                                        : '';

                                    return new \Illuminate\Support\HtmlString(
                                        '<span class="ep-rec-pill ep-rec-pill--' . $bg . ' ep-aa-pill">' . htmlspecialchars($label) . '</span>'
                                        . $detailsHtml
                                    );
                                }),
                            Forms\Components\Placeholder::make('extended_artist_help')
                                ->hiddenLabel()
                                ->content(new \Illuminate\Support\HtmlString(
                                    '<p class="ep-aa-soft" style="margin:0;font-size:13px;line-height:1.5">'
                                    . e(__('Extended Artist oferă artistului acces la 4 module integrate: Fan CRM, Booking Marketplace, Smart EPK, Tour Optimizer.')) . ' '
                                    . e(__('Activarea manuală de aici nu se facturează și nu expiră.')) . ' '
                                    . e(__('Pentru abonamente plătite de artist, dezactivarea se face din portalul artistului.'))
                                    . '</p>'
                                )),

                            SC\Actions::make([
                                Action::make('extended_artist_activate_inline')
                                    ->label(__('Activează Extended Artist'))
                                    ->icon('heroicon-o-sparkles')
                                    ->color('primary')
                                    ->requiresConfirmation()
                                    ->modalDescription(__('Acordă manual acces la Extended Artist (Fan CRM, Booking, EPK, Tour Optimizer). Fără facturare, fără expirare.'))
                                    ->visible(function (?MarketplaceArtistAccount $record) {
                                        if (!$record) {
                                            return false;
                                        }
                                        $row = $record->extendedArtistActivation();
                                        return !$row || !$row->isAccessGranted();
                                    })
                                    ->action(function (MarketplaceArtistAccount $record) {
                                        $access = app(ExtendedArtistAccess::class);
                                        $microservice = $access->microservice();
                                        if (!$microservice) {
                                            Notification::make()->title(__('Microserviciul Extended Artist nu este definit.'))->danger()->send();
                                            return;
                                        }

                                        $admin = Auth::guard('marketplace_admin')->user() ?? Auth::user();

                                        $pivot = MarketplaceArtistAccountMicroservice::firstOrNew([
                                            'marketplace_artist_account_id' => $record->id,
                                            'microservice_id' => $microservice->id,
                                        ]);
                                        $pivot->fill([
                                            'status' => MarketplaceArtistAccountMicroservice::STATUS_ACTIVE,
                                            'granted_by' => MarketplaceArtistAccountMicroservice::GRANTED_ADMIN_OVERRIDE,
                                            'granted_by_user_id' => $admin?->getAuthIdentifier(),
                                            'service_order_id' => null,
                                            'activated_at' => $pivot->activated_at ?? now(),
                                            'expires_at' => null,
                                            'cancelled_at' => null,
                                        ]);
                                        $pivot->save();

                                        Notification::make()
                                            ->title(__('Extended Artist activat'))
                                            ->body(__('Artistul are acum acces nelimitat la cele 4 module.'))
                                            ->success()
                                            ->send();
                                    }),

                                Action::make('extended_artist_deactivate_inline')
                                    ->label(__('Dezactivează acces manual'))
                                    ->icon('heroicon-o-no-symbol')
                                    ->color('danger')
                                    ->outlined()
                                    ->requiresConfirmation()
                                    ->modalHeading(__('Dezactivează acces manual?'))
                                    ->modalDescription(__('Aceasta dezactivează doar accesele acordate de admin. Abonamentele plătite de artist NU pot fi oprite din UI — artistul trebuie să le anuleze din portalul lui.'))
                                    ->visible(function (?MarketplaceArtistAccount $record) {
                                        if (!$record) {
                                            return false;
                                        }
                                        $row = $record->extendedArtistActivation();
                                        return $row
                                            && $row->granted_by === MarketplaceArtistAccountMicroservice::GRANTED_ADMIN_OVERRIDE
                                            && $row->isAccessGranted();
                                    })
                                    ->action(function (MarketplaceArtistAccount $record) {
                                        $row = $record->extendedArtistActivation();
                                        if (!$row || $row->granted_by !== MarketplaceArtistAccountMicroservice::GRANTED_ADMIN_OVERRIDE) {
                                            Notification::make()->title(__('Nu se poate dezactiva (nu e admin override).'))->danger()->send();
                                            return;
                                        }
                                        $row->update([
                                            'status' => MarketplaceArtistAccountMicroservice::STATUS_CANCELLED,
                                            'cancelled_at' => now(),
                                        ]);
                                        Notification::make()->title(__('Extended Artist dezactivat'))->success()->send();
                                    }),
                            ]),
                        ]),

                    SC\Section::make(__('Decizie'))
                        ->icon('heroicon-o-clipboard-document-check')
                        ->visible(fn (?MarketplaceArtistAccount $record) => $record && in_array($record->status, ['active', 'rejected', 'suspended']))
                        ->schema([
                            Forms\Components\Placeholder::make('approved_summary')
                                ->label(__('Aprobat'))
                                ->visible(fn (?MarketplaceArtistAccount $record) => $record?->approved_at !== null)
                                ->content(function (?MarketplaceArtistAccount $record) {
                                    if (!$record?->approved_at) {
                                        return '—';
                                    }
                                    $approver = $record->approver?->name ?? 'admin necunoscut';
                                    return $record->approved_at->translatedFormat('d M Y, H:i') . ' • de ' . $approver;
                                }),
                            Forms\Components\Textarea::make('rejection_reason')
                                ->label(__('Motiv respingere'))
                                ->disabled()
                                ->visible(fn (?MarketplaceArtistAccount $record) => !empty($record?->rejection_reason))
                                ->rows(3),
                        ]),
                ]),

                SC\Group::make()->columnSpan(['default' => 'full', 'lg' => 1])->schema([
                    SC\Section::make(__('Cronologie'))
                        ->icon('heroicon-o-clock')
                        ->schema([
                            Forms\Components\Placeholder::make('claim_submitted_at_formatted')
                                ->label(__('Aplicat la'))
                                ->content(fn (?MarketplaceArtistAccount $record) => $record?->claim_submitted_at?->translatedFormat('d M Y, H:i') ?? '—'),
                            Forms\Components\Placeholder::make('last_login_at_formatted')
                                ->label(__('Ultima conectare'))
                                ->content(fn (?MarketplaceArtistAccount $record) => $record?->last_login_at?->translatedFormat('d M Y, H:i') ?? '—'),
                        ]),

                    SC\Section::make(__('Detalii tehnice (claim)'))
                        ->icon('heroicon-o-computer-desktop')
                        ->collapsible()
                        ->collapsed()
                        ->schema([
                            Forms\Components\Placeholder::make('claim_context')
                                ->hiddenLabel()
                                ->content(function (?MarketplaceArtistAccount $record) {
                                    $ctx = is_array($record?->settings) ? ($record->settings['claim_context'] ?? null) : null;
                                    if (empty($ctx)) {
                                        return new \Illuminate\Support\HtmlString('<span class="ep-aa-mute" style="font-size:13px">' . e(__('Nu s-au capturat detalii tehnice (cont creat înainte de această funcție).')) . '</span>');
                                    }
                                    $ua = $ctx['user_agent'] ?? '';
                                    $device = ($ua && preg_match('/mobile|android|iphone|ipad/i', $ua)) ? __('Mobil / Tabletă') : __('Desktop');
                                    $browser = __('necunoscut');
                                    foreach (['Edg' => 'Edge', 'OPR' => 'Opera', 'Chrome' => 'Chrome', 'Firefox' => 'Firefox', 'Safari' => 'Safari'] as $needle => $name) {
                                        if ($ua && stripos($ua, $needle) !== false) {
                                            $browser = $name;
                                            break;
                                        }
                                    }
                                    $os = __('necunoscut');
                                    foreach (['Windows' => 'Windows', 'Android' => 'Android', 'iPhone' => 'iOS', 'iPad' => 'iPadOS', 'Mac OS' => 'macOS', 'Linux' => 'Linux'] as $needle => $name) {
                                        if ($ua && stripos($ua, $needle) !== false) {
                                            $os = $name;
                                            break;
                                        }
                                    }
                                    $ip = $ctx['ip'] ?? '—';
                                    $rows = [
                                        'IP' => is_string($ip) && $ip !== '—'
                                            ? '<a href="https://ipinfo.io/' . htmlspecialchars($ip) . '" target="_blank" rel="noopener noreferrer" class="ep-aa-link">' . htmlspecialchars($ip) . '</a> <span class="ep-aa-mute" style="font-size:12px">(' . e(__('vezi localizare')) . ')</span>'
                                            : '—',
                                        __('Dispozitiv') => htmlspecialchars($device),
                                        __('Sistem') => htmlspecialchars($os),
                                        'Browser' => htmlspecialchars($browser),
                                        __('Limbă browser') => htmlspecialchars((string) ($ctx['accept_language'] ?? '—')),
                                        __('Sursă (referrer)') => htmlspecialchars((string) ($ctx['referrer'] ?? '—')),
                                        'User agent' => '<span style="word-break:break-all">' . htmlspecialchars((string) ($ua ?: '—')) . '</span>',
                                    ];
                                    $html = '<div style="font-size:13px;line-height:1.8">';
                                    foreach ($rows as $k => $v) {
                                        $html .= '<div><span class="ep-aa-mute">' . e($k) . ':</span> <span class="ep-aa-soft">' . $v . '</span></div>';
                                    }
                                    $html .= '</div>';
                                    return new \Illuminate\Support\HtmlString($html);
                                }),
                        ]),
                ]),
            ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('claim_submitted_at', 'desc')
            ->columns([
                // Avatar (artist logo or initials) + name, email and the unconfirmed-email flag underneath.
                Tables\Columns\TextColumn::make('full_name')
                    ->label(__('Aplicant'))
                    ->searchable(['first_name', 'last_name', 'email'])
                    ->sortable(query: fn (Builder $q, string $direction) => $q->orderBy('last_name', $direction))
                    ->html()
                    ->formatStateUsing(function ($state, MarketplaceArtistAccount $record) {
                        $name = trim((string) $record->full_name);
                        $initials = collect(preg_split('/\s+/u', $name))
                            ->filter()
                            ->take(2)
                            ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))
                            ->implode('');
                        $logo = $record->artist?->logo_url;
                        if (filled($logo)) {
                            $src = preg_match('#^https?://#i', (string) $logo) ? $logo : \Illuminate\Support\Facades\Storage::disk('public')->url($logo);
                            $avatar = '<span class="ep-av ep-av--round"><img src="' . e($src) . '" alt="" loading="lazy"></span>';
                        } else {
                            $avatar = '<span class="ep-av ep-av--round" aria-hidden="true">' . e($initials !== '' ? $initials : '·') . '</span>';
                        }

                        $sub = [];
                        if (filled($record->email)) {
                            $sub[] = e($record->email);
                        }
                        if (! $record->isEmailVerified()) {
                            $sub[] = '<span style="color:#d97706">' . e(__('email neconfirmat')) . '</span>';
                        }

                        return '<div class="ep-venue">' . $avatar . '<div style="min-width:0"><div class="ep-venue-name">' . e($name !== '' ? $name : '—') . '</div>'
                            . ($sub ? '<div class="ep-sub">' . implode(' · ', $sub) . '</div>' : '')
                            . '</div></div>';
                    }),
                Tables\Columns\TextColumn::make('email')
                    ->label(__('Email'))
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->icon(fn (MarketplaceArtistAccount $record) => $record->isEmailVerified() ? 'heroicon-m-check-badge' : 'heroicon-m-exclamation-circle')
                    ->iconColor(fn (MarketplaceArtistAccount $record) => $record->isEmailVerified() ? 'success' : 'warning')
                    ->copyable(),
                Tables\Columns\TextColumn::make('artist.name')
                    ->label(__('Profil revendicat'))
                    ->placeholder(__('niciun profil'))
                    ->url(fn (MarketplaceArtistAccount $record) => $record->artist_id
                        ? ArtistResource::getUrl('edit', ['record' => $record->artist_id])
                        : null)
                    ->openUrlInNewTab()
                    ->limit(35),
                Tables\Columns\TextColumn::make('status')
                    ->label(__('Stare'))
                    ->badge()
                    ->colors([
                        'warning' => 'pending',
                        'success' => 'active',
                        'danger' => 'rejected',
                        'gray' => 'suspended',
                    ])
                    ->formatStateUsing(fn (string $state) => [
                        'pending' => 'În review',
                        'active' => 'Activ',
                        'rejected' => 'Respins',
                        'suspended' => 'Suspendat',
                    ][$state] ?? $state),
                Tables\Columns\TextColumn::make('claim_submitted_at')
                    ->label(__('Aplicat'))
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->since()
                    ->tooltip(fn (MarketplaceArtistAccount $record) => $record->claim_submitted_at?->translatedFormat('d M Y, H:i')),
                Tables\Columns\TextColumn::make('approver.name')
                    ->label(__('Aprobat de'))
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('last_login_at')
                    ->label(__('Ultim login'))
                    ->dateTime('d M Y, H:i')
                    ->placeholder(__('niciodată'))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options([
                        'pending' => __('În review'),
                        'active' => __('Activ'),
                        'rejected' => __('Respins'),
                        'suspended' => __('Suspendat'),
                    ]),
                Tables\Filters\TernaryFilter::make('email_verified')
                    ->label(__('Email verificat'))
                    ->nullable()
                    ->queries(
                        true: fn (Builder $q) => $q->whereNotNull('email_verified_at'),
                        false: fn (Builder $q) => $q->whereNull('email_verified_at'),
                    ),
                Tables\Filters\TernaryFilter::make('has_artist')
                    ->label(__('Cu profil linkat'))
                    ->nullable()
                    ->queries(
                        true: fn (Builder $q) => $q->whereNotNull('artist_id'),
                        false: fn (Builder $q) => $q->whereNull('artist_id'),
                    ),
            ])
            ->recordUrl(fn (MarketplaceArtistAccount $record) => Pages\ViewArtistAccount::getUrl(['record' => $record]))
            ->modifyQueryUsing(fn (Builder $query) => $query->with('artist'))
            ->recordActions(static::buildRowActions())
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve_selected')
                        ->label(__('Aprobă selectate'))
                        ->icon('heroicon-o-check')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalDescription(__('Conturile în așteptare selectate vor fi aprobate, chiar dacă emailul nu este verificat. Celelalte vor fi sărite.'))
                        ->action(function ($records): void {
                            $service = app(ArtistAccountApprovalService::class);
                            $admin = Auth::guard('marketplace_admin')->user() ?? Auth::user();

                            $approved = 0;
                            $skipped = 0;
                            foreach ($records as $record) {
                                if ($record->status !== 'pending') {
                                    $skipped++;
                                    continue;
                                }
                                if ($service->approve($record, $admin)) {
                                    $approved++;
                                } else {
                                    $skipped++;
                                }
                            }

                            Notification::make()
                                ->title(__('Aprobate') . ": {$approved}")
                                ->body($skipped > 0 ? __('Sărite (status diferit de în așteptare)') . ": {$skipped}" : null)
                                ->success()
                                ->send();
                        }),
                ]),
            ]);
    }

    /**
     * The lifecycle action stack. Visibility on each action is gated to the
     * states where it makes sense, so the row UI never shows a button that
     * would error out.
     */
    /**
     * Public wrapper exposed so the View page (and any future bulk
     * lifecycle UI) can render the same approve/reject/suspend stack
     * defined here. Internal callers still use buildRecordActions().
     */
    public static function getRecordActionsForPage(): array
    {
        return static::buildRecordActions();
    }

    /**
     * Row layout for the list: approve / reject as icon buttons (only visible while
     * pending), everything else in the "Mai multe" menu. Same action objects as the
     * View page, just arranged differently.
     */
    protected static function buildRowActions(): array
    {
        $icons = [];
        $menu = [];
        foreach (static::buildRecordActions() as $action) {
            if (in_array($action->getName(), ['approve', 'reject'], true)) {
                $icons[] = $action->iconButton()->tooltip($action->getLabel());
            } else {
                $menu[] = $action;
            }
        }

        return [
            ...$icons,
            \Filament\Actions\ActionGroup::make($menu)
                ->label(__('Mai multe'))
                ->icon('heroicon-m-ellipsis-horizontal')
                ->color('gray')
                ->iconButton(),
        ];
    }

    protected static function buildRecordActions(): array
    {
        return [
            Action::make('verifyEmail')
                ->label(__('Confirmă email manual'))
                ->icon('heroicon-o-envelope')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading(__('Confirmă emailul manual'))
                ->modalDescription(__('Marchează emailul ca verificat fără ca aplicantul să dea click pe link. Folosește doar când emailul de verificare nu poate ajunge (ex. căsuță plină / soft bounce) și ai confirmat identitatea altfel. Acțiunea e înregistrată pe cont.'))
                ->visible(fn (MarketplaceArtistAccount $record) => !$record->isEmailVerified())
                ->action(function (MarketplaceArtistAccount $record) {
                    $admin = Auth::guard('marketplace_admin')->user() ?? Auth::user();
                    app(ArtistAccountApprovalService::class)->markEmailVerifiedByAdmin($record, $admin);

                    Notification::make()
                        ->title(__('Email confirmat manual'))
                        ->body(__('Emailul a fost marcat ca verificat. Acum poți aproba contul.'))
                        ->success()
                        ->send();
                }),

            Action::make('approve')
                ->label(__('Aprobă'))
                ->icon('heroicon-o-check')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading(__('Aprobă cererea'))
                ->modalDescription(fn (MarketplaceArtistAccount $record) => $record->isEmailVerified()
                    ? __('Contul va fi marcat activ și aplicantul va primi un email de confirmare.')
                    : __('Emailul nu este încă verificat. Contul va fi aprobat, dar aplicantul se va putea conecta abia după ce își verifică emailul.'))
                ->visible(fn (MarketplaceArtistAccount $record) => $record->status === 'pending')
                ->action(function (MarketplaceArtistAccount $record) {
                    $admin = Auth::guard('marketplace_admin')->user() ?? Auth::user();
                    $service = app(ArtistAccountApprovalService::class);

                    if (!$service->approve($record, $admin)) {
                        Notification::make()
                            ->title(__('Nu s-a putut aproba contul'))
                            ->danger()
                            ->send();
                        return;
                    }

                    Notification::make()
                        ->title(__('Cont aprobat'))
                        ->body(__('Aplicantul a primit emailul de confirmare.'))
                        ->success()
                        ->send();
                }),

            Action::make('reject')
                ->label(__('Respinge'))
                ->icon('heroicon-o-x-mark')
                ->color('danger')
                ->visible(fn (MarketplaceArtistAccount $record) => $record->status === 'pending')
                ->schema([
                    Forms\Components\Textarea::make('reason')
                        ->label(__('Motiv (vizibil aplicantului)'))
                        ->required()
                        ->rows(4)
                        ->maxLength(2000),
                ])
                ->action(function (MarketplaceArtistAccount $record, array $data) {
                    app(ArtistAccountApprovalService::class)->reject($record, $data['reason']);

                    Notification::make()
                        ->title(__('Cerere respinsă'))
                        ->body(__('Aplicantul a fost notificat prin email cu motivul.'))
                        ->success()
                        ->send();
                }),

            Action::make('suspend')
                ->label(__('Suspendă'))
                ->icon('heroicon-o-no-symbol')
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription(__('Suspendarea revocă toate token-urile active. Artistul va trebui să se reconecteze după reactivare.'))
                ->visible(fn (MarketplaceArtistAccount $record) => $record->status === 'active')
                ->action(function (MarketplaceArtistAccount $record) {
                    app(ArtistAccountApprovalService::class)->suspend($record);
                    Notification::make()->title(__('Cont suspendat'))->success()->send();
                }),

            Action::make('reactivate')
                ->label(__('Reactivează'))
                ->icon('heroicon-o-arrow-path')
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (MarketplaceArtistAccount $record) => $record->status === 'suspended')
                ->action(function (MarketplaceArtistAccount $record) {
                    app(ArtistAccountApprovalService::class)->reactivate($record);
                    Notification::make()->title(__('Cont reactivat'))->success()->send();
                }),

            Action::make('link_artist')
                ->label(fn (MarketplaceArtistAccount $record) => $record->artist_id ? __('Schimbă profil') : __('Asociază profil'))
                ->icon('heroicon-o-link')
                ->color('info')
                ->schema([
                    Forms\Components\Select::make('artist_id')
                        ->label(__('Profil de artist'))
                        ->searchable()
                        ->options(fn () => Artist::query()
                            ->orderBy('name')
                            ->limit(50)
                            ->pluck('name', 'id')
                            ->toArray())
                        ->getSearchResultsUsing(fn (string $search) => Artist::query()
                            ->where(function ($q) use ($search) {
                                $q->where(function ($qq) use ($search) {
                                        SearchHelper::search($qq, 'name', $search);
                                    })
                                    ->orWhere(function ($qq) use ($search) {
                                        SearchHelper::search($qq, 'slug', $search);
                                    });
                            })
                            ->orderBy('name')
                            ->limit(20)
                            ->pluck('name', 'id')
                            ->toArray())
                        ->getOptionLabelUsing(fn ($value) => Artist::find($value)?->name)
                        ->helperText(__('Caută cu sau fără diacritice (ă/â/î/ș/ț).'))
                        ->required(),
                ])
                ->action(function (MarketplaceArtistAccount $record, array $data) {
                    app(ArtistAccountApprovalService::class)->linkArtist($record, (int) $data['artist_id']);
                    Notification::make()->title(__('Profil asociat'))->success()->send();
                }),

            Action::make('unlink_artist')
                ->label(__('Dezasociază profil'))
                ->icon('heroicon-o-link-slash')
                ->color('gray')
                ->requiresConfirmation()
                ->visible(fn (MarketplaceArtistAccount $record) => $record->artist_id !== null)
                ->action(function (MarketplaceArtistAccount $record) {
                    app(ArtistAccountApprovalService::class)->linkArtist($record, null);
                    Notification::make()->title(__('Profil dezasociat'))->success()->send();
                }),

            Action::make('send_password_reset')
                ->label(__('Trimite reset parolă'))
                ->icon('heroicon-o-key')
                ->color('warning')
                ->requiresConfirmation()
                ->visible(fn (MarketplaceArtistAccount $record) => $record->status === 'active')
                ->action(function (MarketplaceArtistAccount $record) {
                    $client = $record->marketplaceClient;
                    if (!$client) {
                        Notification::make()->title(__('Marketplace lipsă'))->danger()->send();
                        return;
                    }

                    DB::table('marketplace_password_resets')
                        ->where('email', $record->email)
                        ->where('type', 'artist')
                        ->where('marketplace_client_id', $client->id)
                        ->delete();

                    $token = Str::random(64);
                    DB::table('marketplace_password_resets')->insert([
                        'email' => $record->email,
                        'type' => 'artist',
                        'marketplace_client_id' => $client->id,
                        'token' => Hash::make($token),
                        'created_at' => now(),
                    ]);

                    // Re-use the controller's reset email helper via reflection-free
                    // dispatch: instantiate the controller and call the protected
                    // helper through a tiny anonymous proxy. Simpler: just send a
                    // generic message here pointing to /artist/resetare-parola.
                    $domain = rtrim($client->domain, '/');
                    if ($domain && !str_starts_with($domain, 'http')) {
                        $domain = 'https://' . $domain;
                    }
                    $resetUrl = $domain . '/artist/resetare-parola?' . http_build_query([
                        'token' => $token,
                        'email' => $record->email,
                    ]);

                    $html = '<p>Salut ' . htmlspecialchars($record->first_name) . ',</p>'
                        . '<p>Un administrator a inițiat o resetare a parolei pentru contul tău de artist.</p>'
                        . '<p><a href="' . htmlspecialchars($resetUrl) . '" style="display:inline-block;background:#A51C30;color:#fff;padding:12px 24px;border-radius:8px;text-decoration:none;font-weight:600">Resetează parola</a></p>'
                        . '<p style="color:#94a3b8;font-size:12px">Linkul expiră în 60 de minute.</p>';

                    \App\Http\Controllers\Api\MarketplaceClient\BaseController::sendViaMarketplace(
                        $client,
                        $record->email,
                        $record->first_name ?: 'Artist',
                        'Resetare parolă — cont artist',
                        $html,
                        ['template_slug' => 'artist_password_reset']
                    );

                    Notification::make()
                        ->title(__('Email trimis'))
                        ->body(__('Linkul de resetare a fost trimis la') . ' ' . $record->email)
                        ->success()
                        ->send();
                }),

            // Login As: mint a 30-min Sanctum token for this artist account and
            // open the marketplace's artist portal as them (new tab). Mirrors the
            // organizer "Login as Organizer" flow.
            Action::make('loginAs')
                ->label(__('Login As'))
                ->icon('heroicon-o-arrow-right-end-on-rectangle')
                ->color('info')
                ->url(fn (MarketplaceArtistAccount $record) => url('/marketplace/artist-accounts/' . $record->id . '/login-as'))
                ->openUrlInNewTab(),

            // Opens the PUBLIC artist page the claim was made on, in a new tab.
            // Replaces the old ViewAction which (on the View page header) just
            // reopened the same account-detail page.
            Action::make('viewArtistPage')
                ->label(__('Vezi pagina artistului'))
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->visible(fn (MarketplaceArtistAccount $record) => (bool) ($record->artist?->slug))
                ->url(function (MarketplaceArtistAccount $record) {
                    $domain = rtrim((string) ($record->marketplaceClient?->domain ?? ''), '/');
                    if ($domain && !str_starts_with($domain, 'http')) {
                        $domain = 'https://' . $domain;
                    }
                    return ($domain && $record->artist?->slug)
                        ? $domain . '/artist/' . $record->artist->slug
                        : null;
                })
                ->openUrlInNewTab(),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListArtistAccounts::route('/'),
            'create' => Pages\CreateArtistAccount::route('/create'),
            'view' => Pages\ViewArtistAccount::route('/{record}'),
        ];
    }
}
