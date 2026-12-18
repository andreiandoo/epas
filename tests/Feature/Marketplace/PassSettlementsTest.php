<?php

namespace Tests\Feature\Marketplace;

use App\Models\MarketplacePass;
use App\Models\MarketplacePassProduct;
use App\Models\MarketplacePassRedemption;
use App\Models\MarketplacePassSettlement;
use App\Services\Passes\PassSettlements;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Decontarea abonamentelor pe SQLite în memorie. */
class PassSettlementsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'pass_set',
            'database.connections.pass_set' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('pass_set');

        (require database_path('migrations/2026_11_28_100000_create_marketplace_pass_tables.php'))->up();
        (require database_path('migrations/2026_11_28_120000_add_marketplace_pass_reservations.php'))->up();
        (require database_path('migrations/2026_12_18_120000_create_marketplace_pass_settlements.php'))->up();
        (require database_path('migrations/2026_12_19_110000_add_payout_id_to_marketplace_pass_settlements.php'))->up();

        $this->table('events', ['marketplace_client_id', 'marketplace_organizer_id', 'tenant_id', 'title', 'slug', 'event_date',
            'start_time', 'is_cancelled', 'is_postponed', 'postponed_date', 'range_start_date', 'range_end_date', 'is_published']);
        $this->table('orders', ['marketplace_client_id', 'status', 'meta', 'customer_email', 'customer_name', 'marketplace_customer_id']);
    }

    public function test_consumption_waits_for_the_show_and_goes_to_the_show_company(): void
    {
        $pass = $this->pass(commission: 6, mode: 'added_on_top');
        $this->event(10, '2027-01-10', organizer: 651);
        $this->redeem($pass, 10, 3, 30);

        // ziua spectacolului: încă nu
        $this->assertSame([], PassSettlements::run(Carbon::parse('2027-01-10'), true)['consumption']);

        PassSettlements::run(Carbon::parse('2027-01-11'), true);
        $row = MarketplacePassSettlement::sole();
        $this->assertSame(651, (int) $row->marketplace_organizer_id);
        $this->assertSame('30.00', $row->gross);
        $this->assertSame('1.80', $row->commission);
        // comision plătit de client peste preț: organizatorul primește tot
        $this->assertSame('30.00', $row->net);

        // a doua rulare nu dublează
        PassSettlements::run(Carbon::parse('2027-01-12'), true);
        $this->assertSame(1, MarketplacePassSettlement::count());
    }

    public function test_included_commission_is_taken_from_the_entry_value(): void
    {
        $pass = $this->pass(commission: 10, mode: 'included');
        $this->event(10, '2027-01-10');
        $this->redeem($pass, 10, 2, 20);

        PassSettlements::run(Carbon::parse('2027-01-11'), true);
        $row = MarketplacePassSettlement::sole();
        $this->assertSame('2.00', $row->commission);
        $this->assertSame('18.00', $row->net);
    }

    public function test_cancelled_reservations_and_cancelled_shows_are_not_settled(): void
    {
        $pass = $this->pass();
        $this->event(10, '2027-01-10');
        $this->event(11, '2027-01-12', cancelled: true);
        $this->redeem($pass, 10, 1, 10, cancelled: true);
        $this->redeem($pass, 11, 1, 10);

        $res = PassSettlements::run(Carbon::parse('2027-02-01'), true);
        $this->assertSame(0, MarketplacePassSettlement::count());
        $this->assertCount(1, $res['skipped']);
    }

    public function test_postponed_show_is_settled_after_the_new_date(): void
    {
        $pass = $this->pass();
        $this->event(10, '2027-01-10', postponedTo: '2027-03-01');
        $this->redeem($pass, 10, 1, 10);

        PassSettlements::run(Carbon::parse('2027-02-01'), true);
        $this->assertSame(0, MarketplacePassSettlement::count());
        PassSettlements::run(Carbon::parse('2027-03-02'), true);
        $this->assertSame(1, MarketplacePassSettlement::count());
    }

    public function test_expiry_settles_the_rest_to_the_seller_and_commission_adds_up(): void
    {
        // 100 lei, 3 intrări folosite (33,33 + 33,33), restul expiră; comision 7 lei
        $pass = $this->pass(paid: 100, remaining: 33.34, commission: 7, mode: 'included', validUntil: '2027-06-30');
        $this->event(10, '2027-01-10', organizer: 651);
        $this->event(11, '2027-02-10', organizer: 384);
        $this->redeem($pass, 10, 1, 33.33);
        $this->redeem($pass, 11, 1, 33.33);

        PassSettlements::run(Carbon::parse('2027-07-01'), true);

        $rows = MarketplacePassSettlement::orderBy('id')->get();
        $this->assertSame(['consumption', 'consumption', 'expiry'], $rows->pluck('type')->all());
        $this->assertSame([651, 384, 586], $rows->pluck('marketplace_organizer_id')->map(fn ($v) => (int) $v)->all());
        $this->assertEqualsWithDelta(100.0, (float) $rows->sum('gross'), 0.001);
        $this->assertEqualsWithDelta(7.0, (float) $rows->sum('commission'), 0.001);
        $this->assertSame('expired', $pass->fresh()->status);
    }

    public function test_decont_rows_follow_the_ticket_convention_and_are_used_once(): void
    {
        $pass = $this->pass(commission: 6, mode: 'added_on_top');
        $this->event(10, '2027-01-10', organizer: 651);
        $this->redeem($pass, 10, 3, 30);
        $this->redeem($pass, 10, 2, 20);
        PassSettlements::run(Carbon::parse('2027-01-11'), true);

        $pending = PassSettlements::pendingForEvent(10, 651);
        $this->assertCount(2, $pending);
        $this->assertCount(0, PassSettlements::pendingForEvent(10, 586));

        $rows = PassSettlements::payoutRows($pending);
        $this->assertCount(1, $rows);
        $this->assertSame(5, $rows[0]['qty']);
        // peste preț: brutul cuprinde comisionul, netul e valoarea intrărilor
        $this->assertSame(53.0, $rows[0]['gross']);
        $this->assertSame(3.0, $rows[0]['commission_amount']);
        $this->assertSame(50.0, $rows[0]['net']);
        $this->assertStringStartsWith('Abonament: ', $rows[0]['ticket_type_name']);

        PassSettlements::link(77, $pending);
        $this->assertCount(0, PassSettlements::pendingForEvent(10, 651));

        PassSettlements::unlinkPayout(77);
        $this->assertCount(2, PassSettlements::pendingForEvent(10, 651));
    }

    public function test_expired_rest_rides_on_the_sellers_next_decont(): void
    {
        $pass = $this->pass(paid: 100, remaining: 40, commission: 10, mode: 'included', validUntil: '2027-06-30');
        $this->event(10, '2027-01-10', organizer: 651);
        $this->event(20, '2027-08-01', organizer: 586);
        $this->redeem($pass, 10, 6, 60);
        PassSettlements::run(Carbon::parse('2027-07-01'), true);

        // restul expirat merge la vânzător, nu la firma spectacolului
        $this->assertCount(1, PassSettlements::pendingForEvent(10, 651));
        $pending = PassSettlements::pendingForEvent(20, 586);
        $this->assertCount(1, $pending);

        $rows = PassSettlements::payoutRows($pending);
        $this->assertStringStartsWith('Abonamente expirate: ', $rows[0]['ticket_type_name']);
        $this->assertSame(4, $rows[0]['qty']);
        $this->assertSame(40.0, $rows[0]['gross']);
        $this->assertSame(4.0, $rows[0]['commission_amount']);
        $this->assertSame(36.0, $rows[0]['net']);

        // folosit o singură dată
        PassSettlements::link(88, $pending);
        $this->assertCount(0, PassSettlements::pendingForEvent(21, 586));
    }

    public function test_expiry_reminders_go_at_30_and_7_days_once_each(): void
    {
        $pass = $this->pass(validUntil: '2027-06-30');
        $this->pass(validUntil: '2027-06-30', meta: ['test' => true]);
        $used = $this->pass(validUntil: '2027-06-30');
        $used->update(['entries_used' => 10]);

        $this->assertSame([], \App\Services\Passes\PassExpiryReminders::run(Carbon::parse('2027-05-30'), false));
        $rows = \App\Services\Passes\PassExpiryReminders::run(Carbon::parse('2027-05-31'), false);
        $this->assertSame([[ 'pass_id' => $pass->id, 'days' => 30, 'email' => 'ana@example.com' ]], $rows);

        $this->assertSame(30, \App\Services\Passes\PassExpiryReminders::due($pass, 30));
        $pass->update(['meta' => ['reminders' => [30]]]);
        $this->assertNull(\App\Services\Passes\PassExpiryReminders::due($pass->fresh(), 20));
        $this->assertSame(7, \App\Services\Passes\PassExpiryReminders::due($pass->fresh(), 7));
        // cumpărat cu 5 zile înainte de expirare: un singur email, cel de 7 zile
        $pass->update(['meta' => null]);
        $this->assertSame(7, \App\Services\Passes\PassExpiryReminders::due($pass->fresh(), 5));
        $pass->update(['meta' => ['reminders' => [30, 7]]]);
        $this->assertNull(\App\Services\Passes\PassExpiryReminders::due($pass->fresh(), 2));
    }

    public function test_test_passes_and_preview_write_nothing(): void
    {
        $test = $this->pass(meta: ['test' => true]);
        $real = $this->pass();
        $this->event(10, '2027-01-10');
        $this->redeem($test, 10, 1, 10);
        $this->redeem($real, 10, 1, 10);

        $res = PassSettlements::run(Carbon::parse('2027-01-11'), false);
        $this->assertCount(1, $res['consumption']);
        $this->assertSame(0, MarketplacePassSettlement::count());
    }

    private function pass(float $paid = 100, ?float $remaining = null, float $commission = 0, string $mode = 'included',
        string $validUntil = '2027-12-31', array $meta = []): MarketplacePass
    {
        static $order = 100;
        $order++;
        DB::table('orders')->insert(['id' => $order, 'marketplace_client_id' => 1, 'status' => 'completed',
            'meta' => json_encode(['commission_mode' => $mode]), 'customer_email' => 'ana@example.com']);
        $product = MarketplacePassProduct::firstOrCreate(['slug' => 'pachet'], [
            'marketplace_client_id' => 1, 'marketplace_organizer_id' => 586, 'name' => 'Pachet',
            'entries_paid' => 10, 'entries_bonus' => 0, 'max_entries_per_event' => 4, 'valid_until' => '2027-12-31',
            'eligibility' => 'all', 'status' => 'active',
        ]);

        return MarketplacePass::create([
            'marketplace_client_id' => 1, 'marketplace_organizer_id' => 586, 'pass_product_id' => $product->id,
            'marketplace_customer_id' => 5, 'order_id' => $order, 'name' => 'Pachet', 'category' => 'Categoria I',
            'entries_total' => 10, 'max_entries_per_event' => 4, 'amount_paid' => $paid,
            'amount_remaining' => $remaining ?? $paid, 'commission_amount' => $commission,
            'valid_until' => $validUntil, 'status' => 'active', 'meta' => $meta ?: null,
        ]);
    }

    private function redeem(MarketplacePass $pass, int $eventId, int $quantity, float $value, bool $cancelled = false): void
    {
        MarketplacePassRedemption::create([
            'pass_id' => $pass->id, 'event_id' => $eventId, 'order_id' => 1, 'quantity' => $quantity, 'value' => $value,
            'cancelled_at' => $cancelled ? now() : null,
        ]);
        $pass->increment('entries_used', $quantity);
    }

    private function event(int $id, string $date, int $organizer = 586, bool $cancelled = false, ?string $postponedTo = null): void
    {
        DB::table('events')->insert([
            'id' => $id, 'marketplace_client_id' => 1, 'marketplace_organizer_id' => $organizer, 'event_date' => $date,
            'start_time' => '11:00', 'is_cancelled' => $cancelled ? 1 : 0, 'is_postponed' => $postponedTo ? 1 : 0,
            'postponed_date' => $postponedTo, 'is_published' => 1,
        ]);
    }

    private function table(string $name, array $columns): void
    {
        Schema::create($name, function (Blueprint $table) use ($columns) {
            $table->id();
            foreach ($columns as $column) {
                $table->text($column)->nullable();
            }
            $table->timestamps();
        });
    }
}
