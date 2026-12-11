<?php

namespace Tests\Unit\Integrations;

use App\Services\Integrations\Artee\ArteeClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ArteeClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.artee.url' => 'https://artee.test',
            'services.artee.token' => 'art_x',
            'services.artee.webhook_secret' => 'sec',
            'services.artee.source' => 'ambilet',
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
        ]);
        Cache::flush();
    }

    public function test_not_configured_is_disabled(): void
    {
        config(['services.artee.token' => null]);
        $this->assertSame(['enabled' => false], ArteeClient::eventMerch(5));
    }

    public function test_reads_and_caches_event_merch(): void
    {
        Http::fake(['artee.test/api/v1/events/ambilet/5/products*' => Http::response(['data' => [
            'merch_enabled' => true, 'presale_open' => true, 'pickup_enabled' => true, 'shop_url' => 'https://artee.test/eveniment/1',
            'artist' => ['name' => 'Subcarpați'], 'fonts_css' => 'https://fonts.test/css',
            'garments' => [['name' => 'Tricou', 'price' => 129], ['name' => 'Hanorac', 'price' => 249]],
            'products' => [['text' => 'Vers', 'song' => 'Piesă', 'url' => 'https://artee.test/model/x', 'mockup_svg' => '<svg></svg>']],
        ]])]);

        $d = ArteeClient::eventMerch(5);
        $this->assertTrue($d['enabled']);
        $this->assertSame(129.0, $d['price_from']);
        $this->assertSame('<svg></svg>', $d['products'][0]['mockup_svg']);

        ArteeClient::eventMerch(5);
        Http::assertSentCount(1); // al doilea apel vine din cache
    }

    public function test_unknown_event_and_errors_are_disabled(): void
    {
        Http::fake(['*' => Http::response(['message' => 'not found'], 404)]);
        $this->assertFalse(ArteeClient::eventMerch(7)['enabled']);
    }

    public function test_webhook_clears_cache_only_with_valid_signature(): void
    {
        Cache::put(ArteeClient::cacheKey(5), ['enabled' => true], 600);
        $body = json_encode(['type' => 'event.products_updated', 'data' => ['source' => 'ambilet', 'external_id' => '5']]);

        $this->call('POST', '/api/webhooks/artee', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ARTEE_SIGNATURE' => 'gresit'], $body)->assertStatus(401);
        $this->assertNotNull(Cache::get(ArteeClient::cacheKey(5)));

        $this->call('POST', '/api/webhooks/artee', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ARTEE_SIGNATURE' => hash_hmac('sha256', $body, 'sec')], $body)->assertOk();
        $this->assertNull(Cache::get(ArteeClient::cacheKey(5)));
    }
}
