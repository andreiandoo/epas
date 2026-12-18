<?php

namespace Tests\Feature\Marketplace;

use App\Models\Event;
use App\Models\MarketplaceClient;
use App\Models\MarketplacePass;
use App\Models\MarketplacePassProduct;
use App\Models\Order;
use App\Observers\PassOrderObserver;
use App\Services\Passes\PassMode;
use App\Services\Passes\PassOrders;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Abonamente: preț, fereastră de vânzare, activare după starea comenzii. */
class PassOrdersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'pass_test',
            'database.connections.pass_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('pass_test');

        (require database_path('migrations/2026_11_28_100000_create_marketplace_pass_tables.php'))->up();
    }

    public function test_included_commission_does_not_change_what_the_buyer_pays(): void
    {
        $q = PassOrders::quote(500, 2, 2.0, 'included', 21);

        $this->assertSame(1000.0, $q['subtotal']);
        $this->assertSame(20.0, $q['commission']);
        $this->assertSame(1000.0, $q['total']);
    }

    public function test_commission_on_top_is_added_with_marketplace_vat(): void
    {
        $q = PassOrders::quote(500, 1, 6.0, 'added_on_top', 21);

        $this->assertSame(30.0, $q['commission']);
        $this->assertSame(6.3, $q['commission_vat']);
        $this->assertSame(536.3, $q['total']);
    }

    public function test_sales_window_is_read_in_romanian_time(): void
    {
        $product = new MarketplacePassProduct([
            'valid_until'    => '2027-12-31',
            'sales_start_at' => '2026-12-01 00:00:00',
            'sales_end_at'   => '2026-12-06 23:59:00',
        ]);

        // 30.11 23:30 UTC = 01.12 01:30 în România
        $this->assertTrue($product->isOnSale(Carbon::parse('2026-11-30 23:30', 'UTC')));
        $this->assertFalse($product->isOnSale(Carbon::parse('2026-11-30 20:00', 'UTC')));
        $this->assertFalse($product->isOnSale(Carbon::parse('2026-12-07 08:00', 'UTC')));
    }

    public function test_pass_follows_the_order_status(): void
    {
        $pass = $this->makePass(orderId: 10);
        $other = $this->makePass(orderId: 11);

        $this->fireStatus(10, 'completed');
        $this->assertSame('active', $pass->fresh()->status);
        $this->assertSame('pending', $other->fresh()->status);
        $this->assertStringStartsWith('AB-', $pass->code);

        $this->fireStatus(10, 'refunded');
        $this->assertSame('cancelled', $pass->fresh()->status);
    }

    public function test_validity_counts_from_the_validity_start_even_when_bookings_open_earlier(): void
    {
        $product = new \App\Models\MarketplacePassProduct([
            'valid_until' => '2027-12-31', 'validity_months' => 6, 'validity_starts_on' => '2027-01-01',
        ]);
        // cumpărat în decembrie, rezervări deschise: tot 6 luni din ianuarie
        $this->assertSame('2027-06-30', $product->validUntilFor(\Carbon\Carbon::parse('2026-12-20'))->format('Y-m-d'));
        $this->assertSame('2027-09-14', $product->validUntilFor(\Carbon\Carbon::parse('2027-03-15'))->format('Y-m-d'));
        // nu trece de data maximă
        $this->assertSame('2027-12-31', $product->validUntilFor(\Carbon\Carbon::parse('2027-10-01'))->format('Y-m-d'));
    }

    public function test_abandoned_or_refused_payment_frees_the_unpaid_pass(): void
    {
        $abandoned = $this->makePass(orderId: 20);
        $this->fireStatus(20, 'expired');
        $this->assertSame('cancelled', $abandoned->fresh()->status);

        // o plată întârziată îl reactivează
        $this->fireStatus(20, 'completed');
        $this->assertSame('active', $abandoned->fresh()->status);

        // un abonament deja plătit nu e atins de o stare „refuzată” venită târziu
        $this->fireStatus(20, 'failed');
        $this->assertSame('active', $abandoned->fresh()->status);
    }

    public function test_other_orders_are_ignored(): void
    {
        $pass = $this->makePass(orderId: 10);

        $order = $this->order(10, 'completed');
        $order->meta = ['order_type' => 'activity'];
        (new PassOrderObserver())->updated($order);

        $this->assertSame('pending', $pass->fresh()->status);
    }

    public function test_sale_switch_hides_everything_unless_on_or_tester(): void
    {
        $client = new MarketplaceClient();
        $client->id = 7;
        $key = PassMode::testKey($client);

        $this->assertFalse(PassMode::isOpenFor($client, $key)); // implicit oprit

        $client->settings = ['passes_mode' => 'test'];
        $this->assertFalse(PassMode::isOpenFor($client, null));
        $this->assertFalse(PassMode::isOpenFor($client, 'altceva'));
        $this->assertTrue(PassMode::isTester($client, $key));

        $client->settings = ['passes_mode' => 'on'];
        $this->assertTrue(PassMode::isOpenFor($client, null));
        $this->assertFalse(PassMode::isTester($client, $key)); // fără plată simulată pe public
    }

    public function test_pass_is_offered_only_on_events_it_can_be_used_at(): void
    {
        $now = Carbon::parse('2026-12-01 12:00', 'UTC');
        $product = new MarketplacePassProduct([
            'marketplace_organizer_id' => 2, 'valid_until' => '2027-12-31', 'eligibility' => 'all',
        ]);
        $event = function (int $id, int $organizer, string $date, bool $cancelled = false): Event {
            $e = new Event();
            $e->setRawAttributes([
                'id' => $id, 'marketplace_organizer_id' => $organizer, 'event_date' => $date, 'is_cancelled' => $cancelled,
            ], true);

            return $e;
        };

        $this->assertTrue($product->acceptsEvent($event(1, 2, '2027-03-01'), $now));
        $this->assertFalse($product->acceptsEvent($event(1, 9, '2027-03-01'), $now));       // alt organizator
        $this->assertFalse($product->acceptsEvent($event(1, 2, '2026-11-01'), $now));       // trecut
        $this->assertFalse($product->acceptsEvent($event(1, 2, '2028-01-10'), $now));       // după valabilitate
        $this->assertFalse($product->acceptsEvent($event(1, 2, '2027-03-01', true), $now)); // anulat

        $product->eligibility = 'selected';
        $product->setRelation('events', collect([$event(5, 2, '2027-03-01')]));
        $this->assertTrue($product->acceptsEvent($event(5, 2, '2027-03-01'), $now));
        $this->assertFalse($product->acceptsEvent($event(6, 2, '2027-03-01'), $now));
    }

    private function makePass(int $orderId): MarketplacePass
    {
        return MarketplacePass::create([
            'marketplace_client_id' => 1, 'marketplace_organizer_id' => 2, 'pass_product_id' => 3,
            'order_id' => $orderId, 'name' => 'Pachet 10 + 3', 'category' => 'Categoria I',
            'entries_total' => 13, 'amount_paid' => 500, 'amount_remaining' => 500,
            'valid_until' => '2027-12-31', 'status' => 'pending',
        ]);
    }

    private function order(int $id, string $status): Order
    {
        $order = new Order();
        $order->id = $id;
        $order->setRawAttributes(['id' => $id, 'status' => 'pending'], true);
        $order->status = $status;
        $order->meta = ['order_type' => PassOrders::ORDER_TYPE];

        return $order;
    }

    private function fireStatus(int $orderId, string $status): void
    {
        (new PassOrderObserver())->updated($this->order($orderId, $status));
    }
}
