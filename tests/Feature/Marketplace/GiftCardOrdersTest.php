<?php

namespace Tests\Feature\Marketplace;

use App\Jobs\SendGiftCardEmailJob;
use App\Models\MarketplaceGiftCard;
use App\Models\Order;
use App\Observers\GiftCardOrderObserver;
use App\Services\GiftCards\GiftCardOrders;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Cardurile cadou se activează doar din comanda plătită și se anulează odată cu ea. */
class GiftCardOrdersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'gift_test',
            'app.key' => 'base64:' . base64_encode(str_repeat('k', 32)),
            'database.connections.gift_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false],
        ]);
        DB::purge('gift_test');
        Queue::fake();

        foreach (['marketplace_clients', 'orders', 'marketplace_customers'] as $table) {
            \Illuminate\Support\Facades\Schema::create($table, fn (\Illuminate\Database\Schema\Blueprint $t) => $t->id());
        }
        (require database_path('migrations/2025_12_30_000001_create_marketplace_gift_cards_table.php'))->up();
    }

    public function test_card_is_activated_only_when_its_order_is_paid(): void
    {
        $card = $this->card(orderId: 10);
        $other = $this->card(orderId: 11);

        $this->fire(10, 'pending');
        $this->assertSame('pending', $card->fresh()->status);

        $this->fire(10, 'paid');
        $this->assertSame('active', $card->fresh()->status);
        $this->assertSame('pending', $other->fresh()->status);
        $this->assertSame(1, DB::table('marketplace_gift_card_transactions')->where('marketplace_gift_card_id', $card->id)->where('type', 'purchase')->count());
        Queue::assertPushed(SendGiftCardEmailJob::class, 1);

        // a doua confirmare (IPN repetat) nu dublează nimic
        $this->fire(10, 'completed');
        $this->assertSame(1, DB::table('marketplace_gift_card_transactions')->where('marketplace_gift_card_id', $card->id)->where('type', 'purchase')->count());
    }

    public function test_scheduled_card_waits_for_its_date(): void
    {
        $card = $this->card(orderId: 12, sendAt: now()->addDays(3));
        $this->fire(12, 'paid');

        $this->assertSame('active', $card->fresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_unused_card_is_cancelled_when_its_order_is_refunded(): void
    {
        $card = $this->card(orderId: 13);
        $this->fire(13, 'paid');
        $this->fire(13, 'refunded');

        $this->assertSame('cancelled', $card->fresh()->status);
    }

    public function test_balance_returned_to_an_expired_card_does_not_extend_it(): void
    {
        $card = $this->card(orderId: 14);
        $card->forceFill(['status' => 'used', 'balance' => 0, 'expires_at' => now()->subDay()])->save();

        $card->refund(40);

        $this->assertSame('expired', $card->fresh()->status);
        $this->assertEquals(40, (float) $card->fresh()->balance);
    }

    public function test_old_public_activation_route_is_closed(): void
    {
        $controller = app(\App\Http\Controllers\Api\MarketplaceClient\Customer\GiftCardController::class);
        $response = $controller->completePurchase(\Illuminate\Http\Request::create('/', 'POST', ['gift_card_ids' => [1]]));

        $this->assertSame(410, $response->getStatusCode());
    }

    // ----------------------------------------------------------------

    private function card(int $orderId, $sendAt = null): MarketplaceGiftCard
    {
        return MarketplaceGiftCard::create([
            'marketplace_client_id' => 1,
            'initial_amount'        => 100,
            'balance'               => 100,
            'currency'              => 'RON',
            'purchase_order_id'     => $orderId,
            'purchaser_email'       => 'mama@example.com',
            'recipient_email'       => 'ana@example.com',
            'delivery_method'       => 'email',
            'scheduled_delivery_at' => $sendAt,
            'status'                => 'pending',
            'expires_at'            => now()->addYear(),
        ]);
    }

    private function fire(int $orderId, string $status): void
    {
        $order = new Order();
        $order->setRawAttributes(['id' => $orderId, 'status' => 'pending'], true);
        $order->status = $status;
        $order->meta = ['order_type' => GiftCardOrders::ORDER_TYPE];

        (new GiftCardOrderObserver())->updated($order);
    }
}
