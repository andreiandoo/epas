<?php

namespace App\Filament\Marketplace\Resources\MarketplaceCustomerResource\Pages;

use App\Filament\Marketplace\Concerns\HasRecordChrome;
use App\Filament\Marketplace\Resources\MarketplaceCustomerResource;
use App\Filament\Marketplace\Resources\MarketplaceCustomerResource\Concerns\HasCustomerChrome;
use App\Models\MarketplaceCustomer;
use App\Services\CustomerInsightsService;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

class ViewMarketplaceCustomer extends ViewRecord
{
    use HasRecordChrome;
    use HasCustomerChrome;

    protected static string $resource = MarketplaceCustomerResource::class;

    protected string $view = 'filament.marketplace.customers.view-customer';

    // ─── Data exposed to blade ────────────────────────────────────
    public array $lifetimeStats = [];
    public array $priceRange = [];
    public array $orderStatusBreakdown = [];
    public array $venueTypes = [];
    public array $artistGenres = [];
    public array $eventTypes = [];
    public array $eventGenres = [];
    public array $eventTags = [];
    public array $preferredDays = [];
    public array $preferredCities = [];
    public array $preferredStartTimes = [];
    public array $preferredMonths = [];
    public array $preferredMonthPeriods = [];
    public array $ordersList = [];
    public array $ticketsList = [];
    public array $attendees = [];
    public array $emailLogs = [];
    public array $monthlyOrders = [];
    public array $monthlyChart = [];
    public array $recentEvents = [];
    public array $topArtists = [];
    public array $tenantsList = [];
    public array $gamification = [];
    public string $profileNarrative = '';
    public array $weightedProfileData = [];
    public array $favoritesProfile = [];
    public array $notificationPreferences = [];
    public ?string $emailVerifiedDisplay = null;
    public bool $acceptsMarketingDisplay = false;

    public function mount($record): void
    {
        parent::mount($record);

        /** @var MarketplaceCustomer $customer */
        $customer = $this->record;

        // Bug fix: capture raw values before Filament form state hydration
        $this->emailVerifiedDisplay = $customer->email_verified_at
            ? 'Da (' . $customer->email_verified_at->format('d.m.Y') . ')' : 'Nu';
        $this->acceptsMarketingDisplay = (bool) $customer->accepts_marketing;

        // Notification preferences
        $prefs = $customer->settings['notification_preferences'] ?? [];
        $this->notificationPreferences = [
            // Same defaults as the customer-facing notification settings API.
            'Event Reminders' => $prefs['reminders'] ?? true,
            'Newsletter & Offers' => $prefs['newsletter'] ?? true,
            'Favorite Updates' => $prefs['favorites'] ?? true,
            'Browsing History' => $prefs['history'] ?? true,
            'Marketing Cookies' => $prefs['marketing'] ?? (bool) $customer->accepts_marketing,
        ];

        $service = CustomerInsightsService::forMarketplaceCustomer($customer);

        // Profile narrative
        $this->profileNarrative = $service->generateProfileNarrative();

        // Lifetime stats
        $this->lifetimeStats = $service->lifetimeStats();
        $this->priceRange = $service->priceRange();
        $this->orderStatusBreakdown = $service->orderStatusBreakdown();

        // Insights
        $this->venueTypes = $service->venueTypes();
        $this->artistGenres = $service->artistGenres();
        $this->eventTypes = $service->eventTypes();
        $this->eventGenres = $service->eventGenres();
        $this->eventTags = $service->eventTags();
        $this->preferredDays = $service->preferredDays();
        $this->preferredCities = $service->preferredCities();
        $this->preferredStartTimes = $service->preferredStartTimes();
        $this->preferredMonths = $service->preferredMonths();
        $this->preferredMonthPeriods = $service->preferredMonthPeriods();

        // Favorites + weighted profile
        $this->favoritesProfile = $service->favoritesProfile();
        $this->weightedProfileData = $service->weightedProfile();

        // History
        $this->ordersList = $service->ordersList();
        $this->ticketsList = $service->ticketsList();
        $this->attendees = $service->attendees();
        $this->emailLogs = $service->emailLogs();

        // Gamification
        $this->gamification = $service->gamificationData();

        // Chart + existing stats
        $this->monthlyChart = $service->monthlyOrdersCurrentYear();
        $this->monthlyOrders = $service->monthlyOrders();
        $this->recentEvents = $service->recentEvents();
        $this->topArtists = $service->topArtists();
        $this->tenantsList = $service->tenantsList();
    }

    protected function recordChromeTitle(): string
    {
        return $this->customerDisplayName();
    }

    protected function recordChromePills(): array
    {
        $pills = [$this->customerStatusPill(str_starts_with((string) $this->emailVerifiedDisplay, 'Da'))];
        $pills[] = $this->record->isGuest() ? [__('Guest'), 'mute'] : [__('Înregistrat'), 'mute'];

        $tier = data_get($this->gamification, 'points.current_tier');
        $level = data_get($this->gamification, 'experience.current_level');
        $gami = array_filter([$tier, $level !== null ? __('nivel') . ' ' . $level : null]);
        if ($gami) {
            $pills[] = [implode(' · ', $gami), 'info'];
        }

        return $pills;
    }

    protected function recordChromeMeta(): array
    {
        $r = $this->record;
        $since = $this->lifetimeStats['customer_since'] ?? null;

        return [
            $r->email,
            $r->phone,
            $r->city,
            $since ? __('client din') . ' ' . $since . ' (' . number_format($this->lifetimeStats['lifetime_days'] ?? 0) . ' ' . __('zile') . ')' : null,
            $r->last_login_at ? __('ultimul login') . ' ' . $r->last_login_at->diffForHumans() : null,
        ];
    }

    /** Avatar with initials in front of the name, then the status pills. */
    public function getHeading(): string|Htmlable
    {
        $initials = mb_strtoupper(mb_substr((string) $this->record->first_name, 0, 1) . mb_substr((string) $this->record->last_name, 0, 1));
        if ($initials === '') {
            $initials = mb_strtoupper(mb_substr((string) $this->record->email, 0, 1));
        }

        $html = '<span class="ep-cu-av">' . e($initials) . '</span>' . e($this->recordChromeTitle());
        foreach ($this->recordChromePills() as [$label, $tone]) {
            $html .= ' <span class="ep-rec-pill ep-rec-pill--' . e($tone) . '"><i></i>' . e($label) . '</span>';
        }

        return new HtmlString($html);
    }

    protected function getHeaderActions(): array
    {
        return [
            ...$this->customerListActions(),
            Actions\Action::make('edit')
                ->label(__('Editează'))
                ->icon('heroicon-o-pencil-square')
                ->url(fn () => MarketplaceCustomerResource::getUrl('edit', ['record' => $this->record])),
            $this->customerMoreGroup('view'),
        ];
    }
}
