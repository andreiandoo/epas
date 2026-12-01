<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\MarketplaceClient;
use App\Models\MarketplaceOrganizer;
use App\Models\MarketplacePass;
use App\Models\MarketplacePassProduct;
use App\Models\MarketplacePassRedemption;
use App\Models\Seating\SeatingLayout;
use App\Models\TicketType;
use App\Models\Venue;
use App\Http\Controllers\Api\MarketplaceClient\BaseController;
use App\Support\MarketplaceTz;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Date demo pentru testarea abonamentelor pe live.
 *
 * Organizatorul e "pending" (nu apare pe site), evenimentele sunt nepublicate
 * (nu apar în liste, căutare sau sitemap) și se scriu fără observatori.
 *
 *   php artisan passes:demo setup
 *   php artisan passes:demo cleanup          arată ce ar șterge
 *   php artisan passes:demo cleanup --apply  șterge
 *   php artisan passes:demo seatmap          planuri de sală mici, de copiat
 *   php artisan passes:demo seatmap --from=ID  copiază planul pentru DEMO B
 */
class PassesDemoCommand extends Command
{
    protected $signature = 'passes:demo {action : setup, seatmap sau cleanup} {--client=1} {--apply : cleanup chiar șterge}
        {--from= : planul de sală copiat de seatmap}';

    protected $description = 'Creează sau șterge datele demo pentru abonamente';

    public const ORGANIZER_SLUG = 'demo-abonamente-test';
    public const EVENT_PREFIX = 'demo-abonamente-';
    public const PLAN_NAME = 'DEMO plan abonamente';

    public function handle(): int
    {
        $client = MarketplaceClient::find((int) $this->option('client'));
        if (!$client) {
            $this->error('Marketplace inexistent.');

            return self::FAILURE;
        }

        return match ($this->argument('action')) {
            'setup'   => $this->setup($client),
            'cleanup' => $this->cleanup($client, (bool) $this->option('apply')),
            'seatmap' => $this->seatmap($client, (int) $this->option('from')),
            default   => tap(self::FAILURE, fn () => $this->error('Acțiune necunoscută: setup, seatmap sau cleanup.')),
        };
    }

    private function organizer(MarketplaceClient $client): ?MarketplaceOrganizer
    {
        return MarketplaceOrganizer::where('marketplace_client_id', $client->id)->where('slug', self::ORGANIZER_SLUG)->first();
    }

    private function setup(MarketplaceClient $client): int
    {
        $password = null;

        DB::transaction(function () use ($client, &$password) {
            $organizer = $this->organizer($client) ?? new MarketplaceOrganizer();
            if (!$organizer->exists) {
                $password = Str::password(14, symbols: false);
                $organizer->password = $password;
            }
            $organizer->forceFill([
                'marketplace_client_id' => $client->id,
                'email'                 => 'demo-abonamente@ambilet.ro',
                'name'                  => 'DEMO Abonamente (test)',
                'slug'                  => self::ORGANIZER_SLUG,
                'contact_name'          => 'Test',
                'status'                => 'pending',
                'verified_at'           => null,
                'commission_rate'       => 6,
                'default_commission_mode' => 'included',
            ])->saveQuietly();

            $venue = Venue::where('slug', 'sala-demo-abonamente')->first() ?? new Venue();
            $venue->forceFill([
                // fără marketplace, ca sala să nu apară în căutarea de locații
                'slug' => 'sala-demo-abonamente', 'tenant_id' => null, 'marketplace_client_id' => null,
                'name' => ['ro' => 'Sala DEMO Abonamente'], 'address' => 'Test 1', 'city' => 'București',
                'state' => 'București', 'country' => 'RO', 'capacity' => 300, 'capacity_total' => 300,
            ])->saveQuietly();

            $now = now()->setTimezone(MarketplaceTz::DEFAULT_TIMEZONE);
            $day = fn (int $days) => $now->copy()->addDays($days)->toDateString();
            $soon = $now->copy()->addHours(10);
            $today = $now->copy()->addHour();

            // cod => [titlu, data, ora, sfârșit]
            $events = [
                'a' => ['A - fara harta', $day(10), '18:00', '20:00'],
                'b' => ['B - cu harta (de atasat planul salii)', $day(12), '18:00', '20:00'],
                'c' => ['C - aceeasi ora ca A', $day(10), '19:00', '21:00'],
                'd' => ['D - sub 24 de ore', $soon->toDateString(), $soon->format('H:00'), null],
                'e' => ['E - azi, pentru scanare', $today->toDateString(), $today->format('H:i'), null],
                'f' => ['F - dupa valabilitate', $day(90), '18:00', '20:00'],
                'g' => ['G - Petrecerea (cadou)', $day(20), '17:00', '20:00'],
                'h' => ['H - plafon 2 locuri de abonati', $day(14), '18:00', '20:00'],
                'i' => ['I - al patrulea spectacol', $day(16), '18:00', '20:00'],
            ];

            foreach ($events as $code => [$title, $date, $start, $end]) {
                $slug = self::EVENT_PREFIX . $code;
                $event = Event::where('marketplace_client_id', $client->id)->where('slug', $slug)->first() ?? new Event();
                $event->forceFill([
                    'marketplace_client_id'    => $client->id,
                    'marketplace_organizer_id' => $organizer->id,
                    'venue_id'                 => $venue->id,
                    'slug'                     => $slug,
                    'title'                    => ['ro' => 'DEMO ' . $title],
                    'short_description'        => ['ro' => 'Eveniment de test. Nu este real.'],
                    'duration_mode'            => 'single_day',
                    'event_date'               => $date,
                    'start_time'               => $start,
                    'end_time'                 => $end,
                    'is_published'             => false,
                ])->saveQuietly();
                if (!$event->event_series) {
                    $event->forceFill(['event_series' => 'DEMO-' . $event->id])->saveQuietly();
                }

                foreach ([['Categoria I', 40, 50], ['Categoria II', 30, 50], ['Categoria III', 20, 5]] as $sort => [$name, $price, $quota]) {
                    $type = TicketType::where('event_id', $event->id)->where('name', $name)->first() ?? new TicketType();
                    $type->forceFill([
                        'event_id' => $event->id, 'name' => $name, 'price_cents' => $price * 100, 'sale_price_cents' => null,
                        'currency' => 'RON', 'quota_total' => $quota, 'quota_sold' => $type->quota_sold ?? 0,
                        'status' => 'active', 'min_per_order' => 1, 'max_per_order' => 10, 'is_declarable' => false,
                        'sort_order' => $sort,
                        'meta' => array_merge((array) ($type->meta ?? []), ['pass_demo' => true],
                            $code === 'h' && $sort === 0 ? ['pass_quota' => 2] : []),
                    ])->save();
                }
            }

            foreach ([
                // nume, slug, plătite, cadou, maximum pe eveniment, prețuri, tip
                ['DEMO 5 intrari', 'demo-5-intrari', 5, 0, 2, ['Categoria I' => 5, 'Categoria II' => 4], 'teatru'],
                ['DEMO 3 + 1 cadou', 'demo-3-plus-1', 3, 1, 4, ['Categoria I' => 6], 'copii'],
            ] as [$name, $slug, $paid, $bonus, $max, $prices, $kind]) {
                $product = MarketplacePassProduct::firstOrNew(['marketplace_client_id' => $client->id, 'slug' => $slug]);
                $product->fill([
                    'marketplace_organizer_id' => $organizer->id, 'name' => $name, 'description' => 'Abonament de test.',
                    'terms' => 'Abonament de test. Nu are valoare.', 'entries_paid' => $paid, 'entries_bonus' => $bonus,
                    'max_entries_per_event' => $max, 'valid_until' => $day(60), 'eligibility' => 'all', 'status' => 'active',
                    'currency' => 'RON', 'cancel_hours' => 24, 'max_active_events' => 3, 'kind' => $kind,
                ])->save();

                if (!$product->variants()->exists()) {
                    foreach (array_keys($prices) as $i => $category) {
                        $product->variants()->create(['category' => $category, 'price' => $prices[$category], 'sort_order' => $i]);
                    }
                }
            }
        });

        $organizer = $this->organizer($client);
        $this->info('Date demo gata.');
        $this->line('Organizator #' . $organizer->id . ': demo-abonamente@ambilet.ro / ' . ($password ?? '(parola neschimbată)'));
        $this->line('Linkuri de previzualizare (valabile 72 h):');
        $domain = rtrim((string) $client->domain, '/');
        $domain = str_starts_with($domain, 'http') ? $domain : 'https://' . $domain;
        foreach ($this->demoEvents($client, $organizer) as $event) {
            $this->line('  ' . strtoupper(Str::afterLast($event->slug, '-')) . ' #' . $event->id . '  ' . $domain . '/bilete/' . $event->slug
                . '?preview=1&preview_token=' . urlencode(BaseController::generatePreviewToken($event->id, 0, 72)));
        }

        return self::SUCCESS;
    }

    private function demoEvents(MarketplaceClient $client, MarketplaceOrganizer $organizer)
    {
        return Event::where('marketplace_client_id', $client->id)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('slug', 'like', self::EVENT_PREFIX . '%')
            ->orderBy('slug')
            ->get();
    }

    /** Doar copiile făcute de seatmap, din sala demo. */
    private function deleteDemoPlan(): void
    {
        if (!Schema::hasTable((new SeatingLayout())->getTable())) {
            return;
        }
        $venueId = DB::table('venues')->where('slug', 'sala-demo-abonamente')->value('id');
        if (!$venueId) {
            return;
        }

        $plans = SeatingLayout::withoutGlobalScopes()
            ->where('venue_id', $venueId)->where('name', self::PLAN_NAME)->get();
        foreach ($plans as $plan) {
            foreach ($plan->sections()->get() as $section) {
                foreach ($section->rows()->get() as $row) {
                    $row->seats()->delete();
                    $row->delete();
                }
                $section->delete();
            }
            $plan->delete();
        }
    }

    private function seatIds(SeatingLayout $layout)
    {
        return $layout->sections()->with('rows.seats')->get()->flatMap(fn ($s) => $s->rows);
    }

    /**
     * Fără --from listează planuri mici. Cu --from face o copie în sala demo
     * (originalul e doar citit) și împarte rândurile pe cele trei categorii.
     */
    private function seatmap(MarketplaceClient $client, int $from): int
    {
        $layouts = SeatingLayout::withoutGlobalScopes()->where('marketplace_client_id', $client->id)->where('status', 'published');

        if (!$from) {
            $list = (clone $layouts)->orderByDesc('id')->limit(150)->get()
                ->map(function (SeatingLayout $l) {
                    $rows = $this->seatIds($l);

                    return [$l->id, $l->name, $rows->count(), $rows->sum(fn ($r) => $r->seats->count())];
                })
                ->filter(fn ($r) => $r[2] >= 3 && $r[3] >= 12 && $r[3] <= 250)
                ->sortBy(fn ($r) => $r[3])->take(8)->values();
            $this->table(['ID', 'Plan', 'Rânduri', 'Locuri'], $list->all());
            $this->line('Apoi: php artisan passes:demo seatmap --from=ID');

            return self::SUCCESS;
        }

        $organizer = $this->organizer($client);
        $venue = Venue::where('slug', 'sala-demo-abonamente')->first();
        $event = $organizer
            ? $this->demoEvents($client, $organizer)->firstWhere('slug', self::EVENT_PREFIX . 'b')
            : null;
        $source = (clone $layouts)->find($from);
        if (!$venue || !$event || !$source) {
            $this->error('Lipsește planul sursă sau datele demo (rulează întâi setup).');

            return self::FAILURE;
        }
        if (SeatingLayout::withoutGlobalScopes()->where('venue_id', $venue->id)->exists()) {
            $this->error('Sala demo are deja un plan.');

            return self::FAILURE;
        }

        $copy = DB::transaction(function () use ($source, $venue, $client, $event) {
            $copy = $source->cloneLayout(self::PLAN_NAME);
            $copy->forceFill([
                'venue_id' => $venue->id, 'marketplace_client_id' => $client->id,
                'is_partner' => false, 'status' => 'published',
            ])->saveQuietly();

            $rows = $copy->sections()->orderBy('id')->get()
                ->flatMap(fn ($section) => $section->rows()->orderBy('id')->get())
                ->values();
            $types = TicketType::where('event_id', $event->id)->orderBy('sort_order')->get()->values();
            $size = max(1, (int) ceil($rows->count() / max(1, $types->count())));
            foreach ($types as $i => $type) {
                $type->seatingRows()->sync($rows->slice($i * $size, $size)->pluck('id')->all());
                $this->line($type->name . ': ' . $rows->slice($i * $size, $size)->count() . ' rânduri');
            }

            return $copy;
        });

        $this->info('Plan copiat: #' . $copy->id . ' „' . self::PLAN_NAME . '” în sala demo.');
        $this->line('În panou, la DEMO B, alege-l la „Harta de locuri” și salvează.');

        return self::SUCCESS;
    }

    /**
     * Șterge doar ce e al organizatorului demo. Comenzile cu bani încasați
     * rămân (și, cu ele, evenimentul și organizatorul).
     */
    private function cleanup(MarketplaceClient $client, bool $apply): int
    {
        $organizer = $this->organizer($client);
        if (!$organizer) {
            $this->info('Nu există date demo.');

            return self::SUCCESS;
        }

        $events = $this->demoEvents($client, $organizer);
        $passes = MarketplacePass::where('marketplace_organizer_id', $organizer->id)->get();
        $products = MarketplacePassProduct::where('marketplace_organizer_id', $organizer->id)->get();

        $orderIds = DB::table('orders')->where('marketplace_client_id', $client->id)
            ->where(fn ($q) => $q
                ->whereIn('event_id', $events->pluck('id'))
                ->orWhereIn('id', $passes->pluck('order_id')))
            ->pluck('id');
        // Bani reali: plată cu cardul pentru un abonament sau orice comandă cu valoare care nu e de test
        $kept = DB::table('orders')->whereIn('id', $orderIds)
            ->where('total', '>', 0)
            ->whereNotIn('source', ['test_order', 'pos_test'])
            ->whereNotIn('status', ['pending', 'cancelled', 'expired', 'failed'])
            ->get(['id', 'order_number', 'total', 'status']);
        $deletable = $orderIds->diff($kept->pluck('id'))->values();

        $this->line('Organizator demo: #' . $organizer->id);
        $this->line('Evenimente: ' . $events->count() . ' · abonamente definite: ' . $products->count() . ' · cumpărate: ' . $passes->count());
        $this->line('Comenzi de șters: ' . $deletable->count() . ' · comenzi cu bani, păstrate: ' . $kept->count());
        foreach ($kept as $order) {
            $this->warn('  păstrată: ' . $order->order_number . ' (' . $order->total . ', ' . $order->status . ')');
        }

        if (!$apply) {
            $this->comment('Nimic șters. Pentru ștergere: php artisan passes:demo cleanup --apply');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($organizer, $events, $passes, $products, $deletable, $kept) {
            $eventIds = $events->pluck('id');

            MarketplacePassRedemption::whereIn('pass_id', $passes->pluck('id'))->delete();
            MarketplacePass::whereIn('id', $passes->pluck('id'))->delete();
            DB::table('marketplace_pass_variants')->whereIn('pass_product_id', $products->pluck('id'))->delete();
            DB::table('marketplace_pass_product_events')->whereIn('pass_product_id', $products->pluck('id'))->delete();
            MarketplacePassProduct::whereIn('id', $products->pluck('id'))->delete();

            DB::table('tickets')->whereIn('order_id', $deletable)->delete();
            DB::table('order_items')->whereIn('order_id', $deletable)->delete();
            DB::table('orders')->whereIn('id', $deletable)->delete();

            // Cu comenzi păstrate, evenimentele rămân (ascunse), ca istoricul să nu se rupă
            if ($kept->isEmpty()) {
                if (Schema::hasTable('event_seating_layouts')) {
                    DB::table('event_seating_layouts')->whereIn('event_id', $eventIds)->delete();
                }
                $this->deleteDemoPlan();
                DB::table('ticket_types')->whereIn('event_id', $eventIds)->delete();
                DB::table('events')->whereIn('id', $eventIds)->delete();
                DB::table('venues')->where('slug', 'sala-demo-abonamente')->delete();
                DB::table('marketplace_organizers')->where('id', $organizer->id)->delete();
            }
        });

        $this->info('Șters.' . ($kept->isEmpty() ? '' : ' Evenimentele și organizatorul au rămas, ascunse, din cauza comenzilor păstrate.'));

        return self::SUCCESS;
    }
}
