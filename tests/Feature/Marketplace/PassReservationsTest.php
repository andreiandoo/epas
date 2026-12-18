<?php

namespace Tests\Feature\Marketplace;

use App\Models\MarketplaceClient;
use App\Models\MarketplaceCustomer;
use App\Models\MarketplacePass;
use App\Models\MarketplacePassProduct;
use App\Models\MarketplacePassRedemption;
use App\Models\Order;
use App\Models\TicketType;
use App\Models\Event;
use App\Services\Passes\PassReservations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Rezervarea din abonament pe SQLite în memorie, doar cu coloanele folosite.
 * Observatorii comenzii sunt opriți: aici se verifică regulile și scrierile.
 */
class PassReservationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'pass_res',
            'database.connections.pass_res' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('pass_res');

        (require database_path('migrations/2026_11_28_100000_create_marketplace_pass_tables.php'))->up();
        (require database_path('migrations/2026_11_28_120000_add_marketplace_pass_reservations.php'))->up();
        (require database_path('migrations/2026_12_18_100000_add_shared_limit_and_validity_months_to_marketplace_pass_products.php'))->up();
        (require database_path('migrations/2026_12_19_100000_add_validity_starts_on_to_marketplace_pass_products.php'))->up();
        (require database_path('migrations/2026_12_20_100000_add_excluded_titles_to_marketplace_pass_products.php'))->up();

        $this->table('events', ['marketplace_client_id', 'marketplace_organizer_id', 'tenant_id', 'title', 'slug', 'event_date',
            'start_time', 'end_time', 'is_cancelled', 'is_sold_out', 'is_published', 'general_quota', 'duration_mode',
            'is_postponed', 'postponed_date', 'postponed_start_time', 'postponed_end_time']);
        $this->table('ticket_types', ['event_id', 'name', 'meta', 'quota_total', 'quota_sold', 'is_independent_stock']);
        $this->table('orders', ['marketplace_client_id', 'marketplace_organizer_id', 'marketplace_customer_id', 'tenant_id', 'event_id',
            'order_number', 'status', 'payment_status', 'paid_at', 'subtotal', 'discount_amount', 'commission_rate', 'commission_amount',
            'total', 'currency', 'source', 'customer_email', 'customer_name', 'customer_phone', 'meta', 'cancelled_at']);
        $this->table('order_items', ['order_id', 'ticket_type_id', 'name', 'quantity', 'unit_price', 'total', 'meta']);
        $this->table('tickets', ['marketplace_client_id', 'tenant_id', 'order_id', 'order_item_id', 'event_id', 'ticket_type_id',
            'marketplace_customer_id', 'code', 'barcode', 'status', 'price', 'seat_label', 'seat_uid', 'meta', 'checked_in_at']);
        $this->table('seating_rows', ['section_id', 'label']);
        $this->table('seating_sections', ['name', 'layout_id', 'display_order', 'sort_order']);
        $this->table('ticket_type_seating_rows', ['ticket_type_id', 'seating_row_id']);
        $this->table('ticket_type_seating_sections', ['ticket_type_id', 'seating_section_id']);
    }

    public function test_category_names_are_matched_loosely_but_not_across_categories(): void
    {
        $key = fn (string $s) => PassReservations::categoryKey($s);

        $this->assertSame($key('Categoria I'), $key('categoria 1'));
        $this->assertSame($key('Categoria I'), $key('Cat. I'));
        $this->assertSame($key('Categoria II'), $key('CAT2'));
        $this->assertNotSame($key('Categoria I'), $key('Categoria II'));
        $this->assertNotSame($key('Categoria I'), $key('Categoria I copii'));
    }

    public function test_entry_value_splits_the_price_and_the_last_entry_takes_the_rest(): void
    {
        $pass = new MarketplacePass(['amount_paid' => 100, 'amount_remaining' => 100, 'entries_total' => 3, 'entries_used' => 0]);
        $this->assertSame(33.33, PassReservations::entriesValue($pass, 1));

        $pass->entries_used = 2;
        $pass->amount_remaining = 33.34;
        $this->assertSame(33.34, PassReservations::entriesValue($pass, 1));
    }

    public function test_excluded_series_by_title_is_refused_including_later_shows(): void
    {
        [$client, $customer, $pass, $event, $type] = $this->scenario();
        $pass->product->update(['excluded_titles' => ['Lumea Mea']]);

        DB::table('events')->insert(['id' => 2, 'marketplace_client_id' => 1, 'marketplace_organizer_id' => 2,
            'title' => json_encode(['ro' => 'LUMEA MEA – Obsi (ora 11)']), 'event_date' => '2027-04-01', 'start_time' => '11:00',
            'is_cancelled' => 0, 'is_sold_out' => 0, 'is_published' => 1]);
        $excluded = Event::find(2);
        $product = $pass->product->fresh();

        $this->assertFalse($product->acceptsEvent($excluded));
        $this->assertTrue($product->acceptsEvent($event));
        $this->assertRefused(fn () => $this->reserve($client, $customer, $pass->fresh(), $excluded, $this->type($excluded, 'Categoria 1', ['quota_total' => 50]), 1), '');
    }

    public function test_postponed_show_uses_the_new_date_and_can_be_cancelled_any_time(): void
    {
        [$client, $customer, $pass, $event, $type] = $this->scenario();
        $this->reserve($client, $customer, $pass, $event, $type, 1);
        $reservation = \App\Models\MarketplacePassRedemption::sole();

        // amânat pe 10 aprilie, ora 19
        DB::table('events')->where('id', $event->id)->update(['is_postponed' => 1, 'postponed_date' => '2027-04-10', 'postponed_start_time' => '19:00']);
        $moved = Event::find($event->id);
        $this->assertSame('2027-04-10 19:00', PassReservations::startsAt($moved)->format('Y-m-d H:i'));

        // cu 1 oră înainte de noua dată se poate încă anula (fără termenul de 24 h)
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2027-04-10 18:00', 'Europe/Bucharest'));
        $this->assertTrue(app(PassReservations::class)->canCancel($reservation->fresh(['event', 'pass.product'])));
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2027-04-10 19:30', 'Europe/Bucharest'));
        $this->assertFalse(app(PassReservations::class)->canCancel($reservation->fresh(['event', 'pass.product'])));
        \Carbon\Carbon::setTestNow();
    }

    public function test_postponed_show_without_a_new_date_is_not_bookable_nor_settled(): void
    {
        [$client, $customer, $pass, $event, $type] = $this->scenario();
        DB::table('events')->where('id', $event->id)->update(['is_postponed' => 1]);

        $this->assertRefused(fn () => $this->reserve($client, $customer, $pass, Event::find($event->id), $type, 1), 'noua dată');
        $this->assertNull(\App\Services\Passes\PassSettlements::eventEnd(Event::find($event->id)));
    }

    public function test_cancelled_show_cancels_the_reservations_and_returns_the_entries(): void
    {
        [$client, $customer, $pass, $event, $type] = $this->scenario();
        $order = $this->reserve($client, $customer, $pass, $event, $type, 2);
        $this->assertSame(2, $pass->fresh()->entries_used);

        DB::table('events')->where('id', $event->id)->update(['is_cancelled' => 1]);
        Model::withoutEvents(fn () => (new \App\Jobs\CancelPassReservationsForEventJob($event->id))->handle());

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(0, $pass->fresh()->entries_used);
        $this->assertSame('100.00', $pass->fresh()->amount_remaining);

        // a doua rulare nu mai întoarce nimic
        Model::withoutEvents(fn () => (new \App\Jobs\CancelPassReservationsForEventJob($event->id))->handle());
        $this->assertSame(0, $pass->fresh()->entries_used);
    }

    public function test_shows_before_the_validity_start_cannot_be_reserved(): void
    {
        [$client, $customer, $pass, $event, $type] = $this->scenario();
        MarketplacePassProduct::whereKey($pass->pass_product_id)->update(['validity_starts_on' => '2027-02-01']);
        $early = $this->event(2, '2027-01-20', '18:00');

        $this->assertRefused(fn () => $this->reserve($client, $customer, $pass, $early, $this->type($early, 'Categoria I'), 1), 'nu este valabil');
        // după „Valabil de la” merge
        $order = $this->reserve($client, $customer, $pass, $event, $type, 1);
        $this->assertNotNull($order->id);
    }

    public function test_reserving_issues_free_tickets_and_cancelling_returns_the_entries(): void
    {
        [$client, $customer, $pass, $event, $type] = $this->scenario();

        $order = $this->reserve($client, $customer, $pass, $event, $type, 2);

        $this->assertSame('pass_redemption', $order->source);
        $this->assertEquals(0, $order->total);
        $this->assertSame(2, DB::table('tickets')->where('order_id', $order->id)->where('price', 0)->count());
        $this->assertSame(2, (int) DB::table('ticket_types')->value('quota_sold'));
        $this->assertSame(2, $pass->fresh()->entries_used);
        $this->assertEquals(80.0, (float) $pass->fresh()->amount_remaining);

        PassReservations::returnEntries($order);
        PassReservations::returnEntries($order); // a doua oară nu mai adaugă nimic

        $this->assertSame(0, $pass->fresh()->entries_used);
        $this->assertEquals(100.0, (float) $pass->fresh()->amount_remaining);
        $this->assertNotNull(MarketplacePassRedemption::first()->cancelled_at);
    }

    public function test_limits_are_enforced(): void
    {
        [$client, $customer, $pass, $event, $type] = $this->scenario();

        $this->assertRefused(fn () => $this->reserve($client, $customer, $pass, $event, $type, 3), 'mai poți rezerva 2');

        $other = $this->event(2, '2027-03-01', '19:00');
        $this->reserve($client, $customer, $pass, $event, $type, 1);
        $this->assertRefused(fn () => $this->reserve($client, $customer, $pass, $other, $this->type($other, 'Categoria I'), 1), 'suprapune');

        $later = $this->event(3, '2027-04-01', '19:00');
        $this->assertRefused(fn () => $this->reserve($client, $customer, $pass, $later, $this->type($later, 'Categoria II'), 1), 'pentru „Categoria I”');

        $pass->product->update(['max_active_events' => 1]);
        $this->assertRefused(fn () => $this->reserve($client, $customer, $pass, $later, $this->type($later, 'Categoria I'), 1), 'spectacole rezervate');
    }

    public function test_full_category_stops_the_reservation_and_changes_nothing(): void
    {
        [$client, $customer, $pass, $event] = $this->scenario();
        $full = $this->type($event, 'Cat 1', ['quota_total' => 1, 'quota_sold' => 1]);

        $this->assertRefused(fn () => $this->reserve($client, $customer, $pass, $event, $full, 1), 'destule locuri');
        $this->assertSame(0, DB::table('orders')->count());
        $this->assertSame(0, $pass->fresh()->entries_used);
    }

    public function test_walk_in_needs_the_ticket_type_flag_and_skips_advance_booking_rules(): void
    {
        [$client, $customer, $pass, $event, $type] = $this->scenario();

        // fără bifă: nu se intră la ușă
        $this->assertStringContainsString('Rezervarea se face din cont', PassReservations::walkInTypes($pass, $event));

        DB::table('ticket_types')->where('id', $type->id)->update(['meta' => json_encode(['pass_walkin' => true])]);
        $this->assertSame([$type->id], PassReservations::walkInTypes($pass, $event)->pluck('id')->all());

        // nepublicat și deja început: rezervarea din cont refuză, la ușă se poate
        DB::table('events')->where('id', $event->id)->update(['is_published' => 0, 'event_date' => now()->toDateString(), 'start_time' => now()->subHour()->format('H:i')]);
        $event = Event::find($event->id);
        $reservations = app(PassReservations::class);
        $this->assertNotNull($reservations->refusal($pass, $event));
        $this->assertNull($reservations->walkInRefusal($pass, $event));

        $order = Model::withoutEvents(fn () => $reservations->reserve(
            $client, $customer, $pass->id, $event, [['ticket_type_id' => $type->id, 'quantity' => 2]], 'walkin', false, true
        ));
        $this->assertTrue($order->meta['walk_in']);
        $this->assertSame(2, $pass->fresh()->entries_used);

        // maximul pe spectacol rămâne valabil și la ușă
        $this->assertRefused(fn () => Model::withoutEvents(fn () => $reservations->reserve(
            $client, $customer, $pass->id, $event, [['ticket_type_id' => $type->id, 'quantity' => 1]], 'walkin', false, true
        )), 'toate intrările permise');
    }

    public function test_seated_walk_in_suggests_adjacent_seats_and_allows_another_category(): void
    {
        [$client, $customer, $pass, $event, $type] = $this->scenario();
        $this->table('event_seating_layouts', ['event_id']);
        $this->table('event_seats', ['event_seating_id', 'seat_uid', 'section_name', 'row_label', 'seat_label', 'status']);
        DB::table('event_seating_layouts')->insert(['id' => 7, 'event_id' => $event->id]);
        DB::table('seating_sections')->insert([['id' => 1, 'name' => 'Sala']]);
        DB::table('seating_rows')->insert([['id' => 1, 'section_id' => 1, 'label' => '1'], ['id' => 2, 'section_id' => 1, 'label' => '2']]);
        DB::table('ticket_type_seating_rows')->insert(['ticket_type_id' => $type->id, 'seating_row_id' => 1]);
        $cat2 = $this->type($event, 'Categoria II', ['quota_total' => 50]);
        DB::table('ticket_type_seating_rows')->insert(['ticket_type_id' => $cat2->id, 'seating_row_id' => 2]);
        DB::table('ticket_types')->where('id', $type->id)->update(['meta' => json_encode(['pass_walkin' => true])]);

        // rândul 1: locul 2 ocupat, deci 3-4 sunt primele două alăturate
        foreach ([1 => 'available', 2 => 'sold', 3 => 'available', 4 => 'available'] as $n => $status) {
            DB::table('event_seats')->insert(['event_seating_id' => 7, 'seat_uid' => "S1-$n", 'section_name' => 'Sala', 'row_label' => '1', 'seat_label' => (string) $n, 'status' => $status]);
        }
        DB::table('event_seats')->insert(['event_seating_id' => 7, 'seat_uid' => 'S2-1', 'section_name' => 'Sala', 'row_label' => '2', 'seat_label' => '1', 'status' => 'available']);

        $types = PassReservations::walkInTypes($pass, $event);
        $this->assertTrue(PassReservations::isSeated($types->first()));
        $suggested = PassReservations::suggestSeats($event, $types, 2);
        $this->assertSame(['S1-3', 'S1-4'], array_column($suggested['seats'], 'seat_uid'));

        // operatorul mută o persoană în Categoria II: se acceptă doar la ușă
        $lines = [
            ['ticket_type_id' => $type->id, 'quantity' => 1, 'seat_uids' => ['S1-3'], 'event_seating_id' => 7],
            ['ticket_type_id' => $cat2->id, 'quantity' => 1, 'seat_uids' => ['S2-1'], 'event_seating_id' => 7],
        ];
        $seats = \Mockery::mock(\App\Services\Seating\SeatHoldService::class);
        $seats->shouldReceive('confirmPurchase')->andReturn(['failed' => []]);
        $reservations = new PassReservations($seats);
        $this->assertRefused(fn () => Model::withoutEvents(fn () => $reservations->reserve($client, $customer, $pass->id, $event, $lines, 'walkin', false, true)), 'pentru „Categoria I”');

        $order = Model::withoutEvents(fn () => $reservations->reserve($client, $customer, $pass->id, $event, $lines, 'walkin', false, true, true));
        $metas = DB::table('tickets')->where('order_id', $order->id)->pluck('meta')->map(fn ($m) => json_decode($m, true));
        $this->assertSame(1, $metas->filter(fn ($m) => !empty($m['category_override']))->count());
        $this->assertSame(2, $pass->fresh()->entries_used);
    }

    // ----------------------------------------------------------------

    private function scenario(): array
    {
        $client = new MarketplaceClient();
        $client->id = 1;
        $customer = new MarketplaceCustomer();
        $customer->forceFill(['id' => 5, 'email' => 'a@example.com', 'first_name' => 'Ana', 'last_name' => 'Pop']);

        $product = MarketplacePassProduct::create([
            'marketplace_client_id' => 1, 'marketplace_organizer_id' => 2, 'name' => 'Pachet', 'slug' => 'pachet',
            'entries_paid' => 10, 'entries_bonus' => 0, 'max_entries_per_event' => 2, 'valid_until' => '2027-12-31',
            'eligibility' => 'all', 'status' => 'active', 'cancel_hours' => 24, 'max_active_events' => 3,
        ]);
        $pass = MarketplacePass::create([
            'marketplace_client_id' => 1, 'marketplace_organizer_id' => 2, 'pass_product_id' => $product->id,
            'marketplace_customer_id' => 5, 'order_id' => 99, 'name' => 'Pachet', 'category' => 'Categoria I',
            'entries_total' => 10, 'max_entries_per_event' => 2, 'amount_paid' => 100, 'amount_remaining' => 100,
            'valid_until' => '2027-12-31', 'status' => 'active',
        ]);
        $event = $this->event(1, '2027-03-01', '18:00');

        return [$client, $customer, $pass, $event, $this->type($event, 'Categoria 1', ['quota_total' => 50])];
    }

    private function reserve($client, $customer, MarketplacePass $pass, Event $event, TicketType $type, int $quantity): Order
    {
        return Model::withoutEvents(fn () => app(PassReservations::class)->reserve(
            $client, $customer, $pass->id, $event, [['ticket_type_id' => $type->id, 'quantity' => $quantity]], 'sesiune'
        ));
    }

    private function assertRefused(\Closure $attempt, string $message): void
    {
        try {
            $attempt();
            $this->fail('Rezervarea trebuia refuzată: ' . $message);
        } catch (\DomainException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    private function event(int $id, string $date, string $time): Event
    {
        DB::table('events')->insert([
            'id' => $id, 'marketplace_client_id' => 1, 'marketplace_organizer_id' => 2, 'event_date' => $date,
            'start_time' => $time, 'is_cancelled' => 0, 'is_sold_out' => 0, 'is_published' => 1,
        ]);

        return Event::find($id);
    }

    private function type(Event $event, string $name, array $extra = []): TicketType
    {
        $id = DB::table('ticket_types')->insertGetId(array_merge(['event_id' => $event->id, 'name' => $name, 'quota_sold' => 0], $extra));

        return TicketType::find($id);
    }

    /** Coloane text generice, cu excepția stocului (comparat numeric). */
    private function table(string $name, array $columns): void
    {
        Schema::create($name, function (Blueprint $t) use ($columns) {
            $t->id();
            foreach ($columns as $column) {
                str_starts_with($column, 'quota_') ? $t->integer($column)->nullable() : $t->string($column)->nullable();
            }
            $t->timestamps();
        });
    }
}
