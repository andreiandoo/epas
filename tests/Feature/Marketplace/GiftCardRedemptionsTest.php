<?php

namespace Tests\Feature\Marketplace;

use App\Models\MarketplaceGiftCard;
use App\Models\Order;
use App\Observers\GiftCardRedemptionObserver;
use App\Services\GiftCards\GiftCardRedemptions;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Folosirea cardului cadou la checkout și întoarcerea sumei. */
class GiftCardRedemptionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'gift_red',
            'app.key' => 'base64:' . base64_encode(str_repeat('k', 32)),
            'database.connections.gift_red' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false],
        ]);
        DB::purge('gift_red');

        Schema::create('marketplace_clients', fn (Blueprint $t) => $t->id());
        Schema::create('marketplace_customers', fn (Blueprint $t) => $t->id());
        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('marketplace_client_id')->nullable();
            $t->unsignedBigInteger('marketplace_customer_id')->nullable();
            $t->string('order_number')->nullable();
            $t->string('status')->nullable();
            $t->decimal('total', 10, 2)->default(0);
            $t->text('meta')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        (require database_path('migrations/2025_12_30_000001_create_marketplace_gift_cards_table.php'))->up();
    }

    public function test_wrong_pin_expired_or_unpaid_cards_are_refused(): void
    {
        $this->card('GC-AAAA-BBBB-CCCC', '123456');
        $this->card('GC-EXPI-RED0-0000', '111111', ['expires_at' => now()->subDay()]);
        $this->card('GC-PEND-ING0-0000', '222222', ['status' => 'pending']);

        $this->refused(fn () => GiftCardRedemptions::lockUsable(1, 'GC-AAAA-BBBB-CCCC', '000000'), 'nu e corect');
        $this->refused(fn () => GiftCardRedemptions::lockUsable(1, 'GC-EXPI-RED0-0000', '111111'), 'a expirat');
        $this->refused(fn () => GiftCardRedemptions::lockUsable(1, 'GC-PEND-ING0-0000', '222222'), 'nu e încă activ');
        $this->refused(fn () => GiftCardRedemptions::lockUsable(2, 'GC-AAAA-BBBB-CCCC', '123456'), 'nu e corect');

        $this->assertSame('GC-AAAA-BBBB-CCCC', GiftCardRedemptions::lockUsable(1, ' gc-aaaa-bbbb-cccc ', '123456')->code);
    }

    public function test_simulated_cards_only_pay_test_orders(): void
    {
        $this->card('GC-REAL-0000-0001', '123456');
        $this->card('GC-TEST-0000-0001', '654321', ['metadata' => ['test' => true]]);

        $this->refused(fn () => GiftCardRedemptions::lockUsable(1, 'GC-TEST-0000-0001', '654321'), 'doar la comenzile de test');
        $this->refused(fn () => GiftCardRedemptions::lockUsable(1, 'GC-REAL-0000-0001', '123456', true), 'doar un card de test');

        $this->assertSame('GC-TEST-0000-0001', GiftCardRedemptions::lockUsable(1, 'GC-TEST-0000-0001', '654321', true)->code);
        $this->assertSame('GC-REAL-0000-0001', GiftCardRedemptions::lockUsable(1, 'GC-REAL-0000-0001', '123456')->code);
    }

    public function test_use_and_return_happen_once(): void
    {
        $card = $this->card('GC-USE0-0000-0001', '123456');
        $order = $this->order(['gift_card_amount' => 60, 'gift_card_codes' => [$card->code]]);

        GiftCardRedemptions::consume($card, 60, $order);
        $this->assertEquals(40, (float) $card->fresh()->balance);

        // nu se poate cheltui mai mult decât e pe card
        $this->refused(fn () => GiftCardRedemptions::consume($card->fresh(), 50, $order), 's-a schimbat');

        // comanda neplătită: suma se întoarce o singură dată
        $this->fire($order, 'expired');
        $this->fire($order, 'cancelled');
        $this->assertEquals(100, (float) $card->fresh()->balance);
        $this->assertSame('active', $card->fresh()->status);
    }

    public function test_card_spent_entirely_becomes_used_and_comes_back_after_refund(): void
    {
        $card = $this->card('GC-FULL-0000-0001', '123456', ['initial_amount' => 50, 'balance' => 50]);
        $order = $this->order(['gift_card_amount' => 50, 'gift_card_codes' => [$card->code]]);

        GiftCardRedemptions::consume($card, 50, $order);
        $this->assertSame('used', $card->fresh()->status);

        $this->fire($order, 'refunded');
        $this->assertEquals(50, (float) $card->fresh()->balance);
        $this->assertSame('active', $card->fresh()->status);
    }

    public function test_admin_adjustment_stays_within_zero_and_the_issued_value(): void
    {
        $card = $this->card('GC-ADJU-0000-0001', '123456');

        GiftCardRedemptions::adjust($card, -30, 'corecție', 7);
        $this->assertEquals(70, (float) $card->fresh()->balance);

        $this->refused(fn () => GiftCardRedemptions::adjust($card, -80, 'prea mult'), 'doar');
        $this->refused(fn () => GiftCardRedemptions::adjust($card, 40, 'peste valoare'), 'nu poate depăși');
        $this->refused(fn () => GiftCardRedemptions::adjust($card, 10, ''), 'motivul');

        $this->assertSame(1, DB::table('marketplace_gift_card_transactions')->where('type', 'adjustment')->count());
    }

    // ----------------------------------------------------------------

    private function card(string $code, string $pin, array $extra = []): MarketplaceGiftCard
    {
        return MarketplaceGiftCard::create(array_merge([
            'marketplace_client_id' => 1, 'code' => $code, 'pin' => $pin,
            'initial_amount' => 100, 'balance' => 100, 'currency' => 'RON',
            'purchaser_email' => 'mama@example.com', 'recipient_email' => 'ana@example.com',
            'delivery_method' => 'email', 'status' => 'active', 'expires_at' => now()->addYear(),
        ], $extra));
    }

    private function order(array $extra): Order
    {
        $id = DB::table('orders')->insertGetId(['marketplace_client_id' => 1, 'order_number' => 'MKT-T' . random_int(1000, 9999), 'status' => 'pending']);
        $order = Order::find($id);
        $order->forceFill($extra)->saveQuietly();

        return $order->fresh();
    }

    private function fire(Order $order, string $status): void
    {
        DB::table('orders')->where('id', $order->id)->update(['status' => $status]);
        $o = Order::find($order->id);
        $o->setRawAttributes(array_merge($o->getAttributes(), ['status' => 'pending']), true);
        $o->status = $status;
        (new GiftCardRedemptionObserver())->updated($o);
    }

    private function refused(\Closure $call, string $message): void
    {
        try {
            $call();
            $this->fail('Trebuia refuzat: ' . $message);
        } catch (\DomainException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }
}
