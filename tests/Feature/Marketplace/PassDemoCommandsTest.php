<?php

namespace Tests\Feature\Marketplace;

use App\Models\MarketplacePass;
use App\Models\MarketplacePassRedemption;
use App\Services\Passes\PassMode;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Curățarea datelor demo nu atinge nimic real și nu pierde comenzile cu bani. */
class PassDemoCommandsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'pass_demo',
            'app.key' => 'base64:' . base64_encode(str_repeat('k', 32)),
            'database.connections.pass_demo' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('pass_demo');

        (require database_path('migrations/2026_11_28_100000_create_marketplace_pass_tables.php'))->up();
        (require database_path('migrations/2026_11_28_120000_add_marketplace_pass_reservations.php'))->up();

        $this->table('marketplace_clients', ['domain', 'settings', 'name', 'deleted_at']);
        $this->table('marketplace_organizers', ['marketplace_client_id', 'slug', 'name', 'status', 'deleted_at']);
        $this->table('events', ['marketplace_client_id', 'marketplace_organizer_id', 'slug', 'title', 'deleted_at']);
        $this->table('ticket_types', ['event_id', 'quota_total', 'quota_sold', 'deleted_at']);
        $this->table('venues', ['slug', 'deleted_at']);
        $this->table('orders', ['marketplace_client_id', 'event_id', 'order_number', 'total', 'source', 'status', 'deleted_at']);
        $this->table('order_items', ['order_id']);
        $this->table('tickets', ['order_id', 'ticket_type_id', 'status', 'deleted_at']);

        DB::table('marketplace_clients')->insert(['id' => 1, 'domain' => 'example.test']);
        DB::table('marketplace_organizers')->insert([
            ['id' => 10, 'marketplace_client_id' => 1, 'slug' => 'demo-abonamente-test', 'status' => 'pending'],
            ['id' => 20, 'marketplace_client_id' => 1, 'slug' => 'organizator-real', 'status' => 'active'],
        ]);
        DB::table('events')->insert([
            ['id' => 100, 'marketplace_client_id' => 1, 'marketplace_organizer_id' => 10, 'slug' => 'demo-abonamente-a'],
            ['id' => 200, 'marketplace_client_id' => 1, 'marketplace_organizer_id' => 20, 'slug' => 'concert-real'],
        ]);
        DB::table('orders')->insert([
            ['id' => 1, 'marketplace_client_id' => 1, 'event_id' => 100, 'order_number' => 'REZ-1', 'total' => 0, 'source' => 'pass_redemption', 'status' => 'completed'],
            ['id' => 2, 'marketplace_client_id' => 1, 'event_id' => 200, 'order_number' => 'REAL-1', 'total' => 100, 'source' => 'marketplace', 'status' => 'completed'],
        ]);
    }

    public function test_without_apply_nothing_is_deleted(): void
    {
        $this->artisan('passes:demo cleanup')->assertSuccessful();

        $this->assertSame(2, DB::table('orders')->count());
        $this->assertSame(2, DB::table('events')->count());
    }

    public function test_apply_removes_only_demo_data(): void
    {
        $this->artisan('passes:demo cleanup --apply')->assertSuccessful();

        $this->assertSame(['REAL-1'], DB::table('orders')->pluck('order_number')->all());
        $this->assertSame(['concert-real'], DB::table('events')->pluck('slug')->all());
        $this->assertSame(['organizator-real'], DB::table('marketplace_organizers')->pluck('slug')->all());
    }

    public function test_a_paid_demo_order_is_kept_together_with_its_event(): void
    {
        DB::table('orders')->insert([
            'id' => 3, 'marketplace_client_id' => 1, 'event_id' => 100, 'order_number' => 'ABO-PAID',
            'total' => 5, 'source' => 'marketplace_pass', 'status' => 'completed',
        ]);

        $this->artisan('passes:demo cleanup --apply')->assertSuccessful();

        $this->assertEqualsCanonicalizing(['REAL-1', 'ABO-PAID'], DB::table('orders')->pluck('order_number')->all());
        $this->assertSame(2, DB::table('events')->count());
    }

    public function test_verify_reports_a_balance_that_does_not_add_up(): void
    {
        $pass = MarketplacePass::create([
            'marketplace_client_id' => 1, 'marketplace_organizer_id' => 10, 'pass_product_id' => 1, 'order_id' => 1,
            'name' => 'X', 'category' => 'Categoria I', 'entries_total' => 5, 'entries_used' => 1,
            'amount_paid' => 50, 'amount_remaining' => 40, 'valid_until' => '2027-12-31', 'status' => 'active',
        ]);
        MarketplacePassRedemption::create(['pass_id' => $pass->id, 'event_id' => 100, 'order_id' => 1, 'quantity' => 1, 'value' => 10]);
        DB::table('tickets')->insert(['order_id' => 1, 'status' => 'valid']);

        $this->artisan('passes:verify')->assertSuccessful();

        $pass->update(['entries_used' => 3]);
        $this->artisan('passes:verify')->assertFailed();
    }

    public function test_verify_ignores_preview_test_orders_in_stock_count(): void
    {
        DB::table('ticket_types')->insert(['id' => 5, 'event_id' => 100, 'quota_total' => 10, 'quota_sold' => 1]);
        DB::table('orders')->insert(['id' => 4, 'marketplace_client_id' => 1, 'event_id' => 100, 'order_number' => 'TEST-1', 'total' => 0, 'source' => 'test_order', 'status' => 'completed']);
        $pass = MarketplacePass::create([
            'marketplace_client_id' => 1, 'marketplace_organizer_id' => 10, 'pass_product_id' => 1, 'order_id' => 1,
            'name' => 'X', 'category' => 'Categoria I', 'entries_total' => 5, 'entries_used' => 1,
            'amount_paid' => 50, 'amount_remaining' => 40, 'valid_until' => '2027-12-31', 'status' => 'active',
        ]);
        MarketplacePassRedemption::create(['pass_id' => $pass->id, 'event_id' => 100, 'order_id' => 1, 'quantity' => 1, 'value' => 10]);
        DB::table('tickets')->insert([
            ['order_id' => 1, 'ticket_type_id' => 5, 'status' => 'valid'],
            ['order_id' => 4, 'ticket_type_id' => 5, 'status' => 'valid'],
        ]);

        $this->artisan('passes:verify')->assertSuccessful();
    }

    public function test_seat_plan_is_copied_and_only_the_copy_is_removed(): void
    {
        $this->table('seating_layouts', ['created_by', 'updated_by', 'deleted_at', 'tenant_id', 'marketplace_client_id', 'venue_id', 'name', 'status', 'version', 'is_partner']);
        $this->table('seating_sections', ['layout_id', 'tenant_id', 'name', 'display_order', 'sort_order', 'section_type']);
        $this->table('seating_rows', ['section_id', 'label', 'y', 'seat_count']);
        $this->table('seating_seats', ['row_id', 'label', 'seat_uid', 'display_name', 'status', 'x', 'y']);
        $this->table('ticket_type_seating_rows', ['ticket_type_id', 'seating_row_id']);
        Schema::table('ticket_types', function (Blueprint $t) {
            $t->integer('sort_order')->nullable();
        });

        DB::table('events')->insert(['id' => 101, 'marketplace_client_id' => 1, 'marketplace_organizer_id' => 10, 'slug' => 'demo-abonamente-b']);
        DB::table('venues')->insert(['id' => 7, 'slug' => 'sala-demo-abonamente']);
        foreach ([1, 2, 3] as $i) {
            DB::table('ticket_types')->insert(['id' => $i, 'event_id' => 101, 'sort_order' => $i]);
        }
        DB::table('seating_layouts')->insert(['id' => 50, 'marketplace_client_id' => 1, 'venue_id' => 3, 'name' => 'Real', 'status' => 'published']);
        DB::table('seating_sections')->insert(['id' => 60, 'layout_id' => 50, 'name' => 'Parter']);
        foreach (range(1, 6) as $r) {
            DB::table('seating_rows')->insert(['id' => $r, 'section_id' => 60, 'label' => (string) $r]);
            DB::table('seating_seats')->insert(['row_id' => $r, 'label' => '1', 'seat_uid' => "S-$r-1"]);
        }

        $this->artisan('passes:demo seatmap --from=50')->assertSuccessful();

        $this->assertSame(2, DB::table('seating_layouts')->count());
        $this->assertEquals(7, DB::table('seating_layouts')->where('id', '!=', 50)->value('venue_id'));
        $this->assertEquals(3, DB::table('seating_layouts')->where('id', 50)->value('venue_id'));
        $this->assertSame(12, DB::table('seating_seats')->count());
        $this->assertSame(6, DB::table('ticket_type_seating_rows')->count());
        $this->assertSame(0, DB::table('ticket_type_seating_rows')->whereIn('seating_row_id', range(1, 6))->count());

        $this->artisan('passes:demo cleanup --apply')->assertSuccessful();

        $this->assertSame(['Real'], DB::table('seating_layouts')->pluck('name')->all());
        $this->assertSame(6, DB::table('seating_rows')->count());
        $this->assertSame(6, DB::table('seating_seats')->count());
    }

    public function test_hidden_demo_organizer_is_only_for_the_tester(): void
    {
        $this->assertFalse(PassMode::organizerAllowed('pending', false));
        $this->assertTrue(PassMode::organizerAllowed('pending', true));
        $this->assertTrue(PassMode::organizerAllowed('active', false));
        $this->assertFalse(PassMode::organizerAllowed('suspended', true));
    }

    private function table(string $name, array $columns): void
    {
        Schema::create($name, function (Blueprint $t) use ($columns) {
            $t->id();
            foreach ($columns as $column) {
                in_array($column, ['total', 'quota_total', 'quota_sold'], true)
                    ? $t->decimal($column, 10, 2)->nullable()
                    : $t->string($column)->nullable();
            }
            $t->timestamps();
        });
    }
}
