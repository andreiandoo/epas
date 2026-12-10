<?php

namespace Tests\Feature\Marketplace;

use App\Jobs\NotifyWhitelabelSiteJob;
use App\Models\MarketplaceClient;
use App\Models\MarketplaceOrganizer;
use App\Models\MarketplacePass;
use App\Models\MarketplacePassProduct;
use App\Models\MarketplaceWhitelabelKey;
use App\Services\Whitelabel\WhitelabelPassFeed;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Abonamentele pe site-ul propriu al organizatorului: acces, abonamente vândute, notificări. */
class WhitelabelPassSyncTest extends TestCase
{
    private MarketplaceClient $client;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'wl_pass',
            'database.connections.wl_pass' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'cache.default' => 'array',
            'app.key' => 'base64:' . base64_encode(str_repeat('k', 32)),
        ]);
        DB::purge('wl_pass');
        Cache::flush();

        (require database_path('migrations/2026_11_28_100000_create_marketplace_pass_tables.php'))->up();
        (require database_path('migrations/2026_11_28_120000_add_marketplace_pass_reservations.php'))->up();

        foreach ([
            'marketplace_customers' => ['marketplace_client_id', 'email', 'first_name', 'last_name', 'phone', 'deleted_at'],
            'events' => ['marketplace_client_id', 'marketplace_organizer_id', 'event_date', 'start_time', 'is_published', 'title', 'slug',
                'is_postponed', 'postponed_date', 'postponed_start_time', 'is_cancelled'],
            'marketplace_organizers' => ['marketplace_client_id', 'name', 'slug', 'status', 'settings', 'deleted_at'],
            'orders' => ['marketplace_client_id', 'order_number', 'customer_phone', 'paid_at'],
            'tickets' => ['order_id', 'checked_in_at'],
            'marketplace_whitelabel_keys' => ['marketplace_client_id', 'marketplace_organizer_id', 'key_hash', 'secret'],
        ] as $name => $columns) {
            Schema::create($name, function (Blueprint $t) use ($columns) {
                $t->id();
                foreach ($columns as $c) {
                    $t->text($c)->nullable();
                }
                $t->timestamps();
            });
        }

        DB::table('marketplace_organizers')->insert([
            ['id' => 2, 'marketplace_client_id' => 1, 'name' => 'Qfeel', 'slug' => 'qfeel', 'status' => 'active',
                'settings' => json_encode(['widget_enabled' => true, 'site_sync_url' => 'https://site.test/events', 'site_sync_passes_url' => 'https://site.test/passes'])],
            ['id' => 3, 'marketplace_client_id' => 1, 'name' => 'Altul', 'slug' => 'altul', 'status' => 'active',
                'settings' => json_encode(['widget_enabled' => true, 'site_sync_url' => 'https://altul.test/events'])],
        ]);
        DB::table('marketplace_customers')->insert([
            ['id' => 5, 'marketplace_client_id' => 1, 'email' => 'ana@example.com', 'first_name' => 'Ana', 'last_name' => 'Pop', 'phone' => '0722000000'],
        ]);
        DB::table('events')->insert([
            ['id' => 40, 'marketplace_client_id' => 1, 'marketplace_organizer_id' => 2, 'event_date' => '2027-03-10', 'start_time' => '18:00',
                'is_published' => 1, 'title' => json_encode(['ro' => 'Spectacol']), 'slug' => 'spectacol', 'is_cancelled' => 0, 'is_postponed' => 0],
        ]);
        DB::table('orders')->insert([
            ['id' => 90, 'marketplace_client_id' => 1, 'order_number' => 'ABO-AAAA', 'paid_at' => '2026-12-01 10:00:00'],
            ['id' => 91, 'marketplace_client_id' => 1, 'order_number' => 'ABR-BBBB', 'paid_at' => null],
        ]);
        DB::table('tickets')->insert([
            ['order_id' => 91, 'checked_in_at' => '2027-03-10 17:50:00'],
            ['order_id' => 91, 'checked_in_at' => null],
        ]);

        $this->client = new MarketplaceClient();
        $this->client->forceFill(['id' => 1, 'status' => 'active', 'domain' => 'ambilet.ro', 'settings' => ['passes_mode' => 'on']]);
        $this->client->exists = true;
    }

    public function test_whitelabel_key_reaches_pass_endpoints_and_nothing_else(): void
    {
        $key = new MarketplaceWhitelabelKey();
        $key->forceFill(['marketplace_client_id' => 1, 'marketplace_organizer_id' => 2]);

        $check = fn (string $method, string $path) => $key->scopeViolation(Request::create('/api/marketplace-client/' . $path, $method));

        $this->assertNull($check('GET', 'whitelabel/sync/passes'));
        $this->assertNull($check('GET', 'whitelabel/sync/passes/12'));
        $this->assertNull($check('GET', 'whitelabel/sync/sold-passes'));
        $this->assertNull($check('GET', 'whitelabel/sync/sold-passes/AB-ANA0000001'));
        $this->assertNull($check('GET', 'passes'));
        $this->assertNull($check('POST', 'passes/checkout'));
        $this->assertNull($check('GET', 'passes/orders/ABO-12345678'));

        $this->assertSame('endpoint_not_allowed', $check('GET', 'passes/my'));
        $this->assertSame('endpoint_not_allowed', $check('POST', 'whitelabel/sync/passes'));
        $this->assertSame('endpoint_not_allowed', $check('GET', 'whitelabel/sync/sold-passes/AB-1/../x'));
    }

    public function test_sold_passes_are_the_organizers_own_with_buyer_and_reservations(): void
    {
        $own = $this->product(2, 'pachet');
        $other = $this->product(3, 'altul');

        $sold = $this->pass($own, 'AB-ANA0000001', 'active', 90);
        $this->pass($own, 'AB-PROBA00001', 'active', 90, ['test' => true]);
        $this->pass($own, 'AB-PLATA00001', 'pending', 90);
        $this->pass($other, 'AB-ALTUL00001', 'active', 90);

        DB::table('marketplace_pass_redemptions')->insert([
            'pass_id' => $sold->id, 'event_id' => 40, 'order_id' => 91, 'quantity' => 2, 'value' => 20, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $feed = new WhitelabelPassFeed($this->client);
        $list = $feed->soldPasses([2], null, 1, 50);

        $this->assertSame(['AB-ANA0000001'], array_column($list['sold_passes'], 'code'));
        $row = $list['sold_passes'][0];
        $this->assertSame('ana@example.com', $row['customer']['email']);
        $this->assertSame('0722000000', $row['customer']['phone']);
        $this->assertSame('ABO-AAAA', $row['order_number']);
        $this->assertSame(1, count($row['reservations']));
        $this->assertSame(2, $row['reservations'][0]['quantity']);
        $this->assertSame(1, $row['reservations'][0]['checked_in']);
        $this->assertSame('2027-03-10', $row['reservations'][0]['date']);

        // al altui organizator sau de probă: ca și cum n-ar exista
        $this->assertNull($feed->soldPass([2], 'AB-ALTUL00001'));
        $this->assertNull($feed->soldPass([2], 'AB-PROBA00001'));
        $this->assertSame('AB-ANA0000001', $feed->soldPass([2], 'ab-ana0000001')['code']);

        // un draft nu se arată, doar starea lui
        $draft = $this->product(2, 'ciorna', 'draft');
        $this->assertSame(['id' => $draft->id, 'status' => 'draft'], $feed->product([2], $draft->id));
        $this->assertSame('deleted', $feed->product([2], $other->id)['status']);
    }

    public function test_pass_changes_go_only_to_the_passes_address(): void
    {
        Queue::fake();

        $own = $this->product(2, 'pachet');
        $this->product(3, 'altul');

        Queue::assertPushed(NotifyWhitelabelSiteJob::class, fn ($job) => $job->organizerId === 2
            && $job->type === NotifyWhitelabelSiteJob::PASS_PRODUCT_CHANGED && $job->eventId === $own->id);
        // organizatorul 3 are doar adresa de evenimente
        Queue::assertNotPushed(NotifyWhitelabelSiteJob::class, fn ($job) => $job->organizerId === 3);

        $pass = $this->pass($own, 'AB-ANA0000001', 'active', 90);
        Queue::assertPushed(NotifyWhitelabelSiteJob::class, fn ($job) => $job->type === NotifyWhitelabelSiteJob::PASS_CHANGED && $job->code === 'AB-ANA0000001');

        // o probă nu anunță vânzarea
        $this->pass($own, 'AB-PROBA00001', 'active', 90, ['test' => true]);
        Queue::assertNotPushed(NotifyWhitelabelSiteJob::class, fn ($job) => $job->code === 'AB-PROBA00001');
    }

    public function test_pass_notification_is_posted_to_the_passes_url_signed(): void
    {
        Http::fake();
        MarketplaceWhitelabelKey::forceCreate(['marketplace_client_id' => 1, 'marketplace_organizer_id' => 2, 'key_hash' => 'x', 'secret' => 'wlk_secret']);

        (new NotifyWhitelabelSiteJob(2, 77, NotifyWhitelabelSiteJob::PASS_CHANGED, 'AB-ANA0000001'))->handle();
        (new NotifyWhitelabelSiteJob(2, 40))->handle();

        Http::assertSent(function ($request) {
            $body = json_decode($request->body(), true);
            $expected = 'sha256=' . hash_hmac('sha256', $request->header('X-Whitelabel-Timestamp')[0] . '.' . $request->body(), 'wlk_secret');

            return $request->url() === 'https://site.test/passes'
                && $body['event'] === 'pass.changed' && $body['id'] === 77 && $body['code'] === 'AB-ANA0000001'
                && $request->header('X-Whitelabel-Signature')[0] === $expected;
        });
        Http::assertSent(fn ($request) => $request->url() === 'https://site.test/events'
            && json_decode($request->body(), true)['event'] === 'event.changed');
        Http::assertSentCount(2);
    }

    private function product(int $organizerId, string $slug, string $status = 'active'): MarketplacePassProduct
    {
        return MarketplacePassProduct::create([
            'marketplace_client_id' => 1, 'marketplace_organizer_id' => $organizerId, 'name' => 'Pachet ' . $slug, 'slug' => $slug,
            'entries_paid' => 10, 'entries_bonus' => 0, 'max_entries_per_event' => 2, 'valid_until' => '2027-12-31',
            'eligibility' => 'all', 'status' => $status, 'cancel_hours' => 24, 'max_active_events' => 3, 'currency' => 'RON',
        ]);
    }

    private function pass(MarketplacePassProduct $product, string $code, string $status, int $orderId, array $meta = []): MarketplacePass
    {
        return MarketplacePass::create([
            'marketplace_client_id' => 1, 'marketplace_organizer_id' => $product->marketplace_organizer_id, 'pass_product_id' => $product->id,
            'marketplace_customer_id' => 5, 'order_id' => $orderId, 'code' => $code, 'name' => $product->name, 'category' => 'Categoria I',
            'entries_total' => 10, 'entries_used' => 2, 'max_entries_per_event' => 2, 'amount_paid' => 100, 'amount_remaining' => 80,
            'currency' => 'RON', 'valid_until' => '2027-12-31', 'status' => $status, 'meta' => $meta ?: null,
        ]);
    }
}
