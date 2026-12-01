<?php

namespace Tests\Feature\Marketplace;

use App\Http\Controllers\Api\MarketplaceClient\PassCodeController;
use App\Models\MarketplaceClient;
use App\Models\MarketplacePass;
use App\Models\MarketplacePassProduct;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Abonamentul fără cont: codul și emailul trebuie să se potrivească, iar încercările sunt limitate. */
class PassCodeTest extends TestCase
{
    private MarketplaceClient $client;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'pass_code',
            'database.connections.pass_code' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'cache.default' => 'array',
            'app.key' => 'base64:' . base64_encode(str_repeat('k', 32)),
        ]);
        DB::purge('pass_code');
        Cache::flush();

        (require database_path('migrations/2026_11_28_100000_create_marketplace_pass_tables.php'))->up();
        (require database_path('migrations/2026_11_28_120000_add_marketplace_pass_reservations.php'))->up();

        foreach (['marketplace_customers' => ['marketplace_client_id', 'email', 'first_name', 'last_name', 'deleted_at'],
            'events' => ['marketplace_client_id', 'marketplace_organizer_id', 'event_date', 'start_time', 'is_published', 'title', 'slug'],
            'marketplace_organizers' => ['marketplace_client_id', 'name', 'deleted_at']] as $name => $columns) {
            Schema::create($name, function (Blueprint $t) use ($columns) {
                $t->id();
                foreach ($columns as $c) {
                    $t->string($c)->nullable();
                }
                $t->timestamps();
            });
        }

        DB::table('marketplace_customers')->insert([
            ['id' => 5, 'marketplace_client_id' => 1, 'email' => 'Ana.Pop@Example.com', 'first_name' => 'Ana'],
            ['id' => 6, 'marketplace_client_id' => 1, 'email' => 'altcineva@example.com', 'first_name' => 'Ion'],
        ]);
        $product = MarketplacePassProduct::create([
            'marketplace_client_id' => 1, 'marketplace_organizer_id' => 2, 'name' => 'Pachet', 'slug' => 'pachet',
            'entries_paid' => 10, 'entries_bonus' => 0, 'max_entries_per_event' => 2, 'valid_until' => '2027-12-31',
            'eligibility' => 'all', 'status' => 'active', 'cancel_hours' => 24, 'max_active_events' => 3,
        ]);
        foreach ([[5, 'AB-ANA0000001'], [5, 'AB-ANA0000002'], [6, 'AB-ION0000001']] as $i => [$customer, $code]) {
            $pass = MarketplacePass::create([
                'marketplace_client_id' => 1, 'marketplace_organizer_id' => 2, 'pass_product_id' => $product->id,
                'marketplace_customer_id' => $customer, 'order_id' => 90 + $i, 'name' => 'Pachet', 'category' => 'Categoria I',
                'entries_total' => 10, 'max_entries_per_event' => 2, 'amount_paid' => 100, 'amount_remaining' => 100,
                'valid_until' => '2027-12-31', 'status' => 'active',
            ]);
            $pass->forceFill(['code' => $code])->saveQuietly();
        }

        $this->client = new MarketplaceClient();
        $this->client->forceFill(['id' => 1, 'status' => 'active', 'settings' => ['passes_reservations' => 'on']]);
        $this->client->exists = true;
    }

    public function test_code_and_email_must_match_and_only_that_pass_is_returned(): void
    {
        $wrong = $this->lookup('AB-ANA0000001', 'altcineva@example.com');
        $this->assertSame(404, $wrong->getStatusCode());

        $ok = $this->lookup('ab-ana0000001', '  ana.pop@example.com ');
        $this->assertSame(200, $ok->getStatusCode());
        $data = $ok->getData(true)['data'];
        $this->assertSame(['AB-ANA0000001'], array_column($data['passes'], 'code'));
        $this->assertSame('An•••••@Example.com', $data['sent_to']);
    }

    public function test_repeated_wrong_attempts_lock_the_code(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->assertSame(404, $this->lookup('AB-ION0000001', 'ghicit' . $i . '@example.com')->getStatusCode());
        }
        // după 5 greșeli, nici combinația bună nu mai trece o oră
        $this->assertSame(429, $this->lookup('AB-ION0000001', 'altcineva@example.com')->getStatusCode());
    }

    private function lookup(string $code, string $email)
    {
        $request = Request::create('/api/marketplace-client/passes/code', 'POST', ['code' => $code, 'email' => $email]);
        $request->attributes->set('marketplace_client', $this->client);

        return app(PassCodeController::class)->show($request);
    }
}
