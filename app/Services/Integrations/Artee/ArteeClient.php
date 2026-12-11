<?php

namespace App\Services\Integrations\Artee;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Citește din Artee (platforma de merch) produsele oferite la un eveniment EPAS.
 * Rezultatul se ține în cache; Artee golește cache-ul prin webhook când schimbă oferta.
 * Nu atinge comenzile sau plățile EPAS: fanul cumpără merch-ul pe Artee.
 */
class ArteeClient
{
    public static function configured(): bool
    {
        return filled(config('services.artee.url')) && filled(config('services.artee.token'));
    }

    public static function cacheKey(int|string $eventId): string
    {
        return 'artee:event-merch:'.$eventId;
    }

    /** @return array{enabled: bool}|array<string, mixed> */
    public static function eventMerch(int $eventId): array
    {
        if (! self::configured()) {
            return ['enabled' => false];
        }

        $cached = Cache::get(self::cacheKey($eventId));
        if (is_array($cached)) {
            return $cached;
        }

        $url = rtrim((string) config('services.artee.url'), '/')
            .'/api/v1/events/'.rawurlencode((string) config('services.artee.source', 'ambilet')).'/'.$eventId.'/products';

        try {
            $res = Http::withToken((string) config('services.artee.token'))
                ->acceptJson()->timeout(4)->connectTimeout(2)
                ->get($url, ['inline' => 1]);
        } catch (\Throwable $e) {
            Log::warning('Artee indisponibil: '.$e->getMessage(), ['event_id' => $eventId]);
            Cache::put(self::cacheKey($eventId), ['enabled' => false], now()->addMinute());

            return ['enabled' => false];
        }

        if ($res->status() === 404) {
            $data = ['enabled' => false];
        } elseif (! $res->successful()) {
            Log::warning('Artee a răspuns '.$res->status(), ['event_id' => $eventId]);
            Cache::put(self::cacheKey($eventId), ['enabled' => false], now()->addMinute());

            return ['enabled' => false];
        } else {
            $data = self::shape((array) $res->json('data', []));
        }

        Cache::put(self::cacheKey($eventId), $data, now()->addMinutes(max(1, (int) config('services.artee.cache_minutes', 10))));

        return $data;
    }

    /** Păstrăm doar ce afișează site-ul. */
    protected static function shape(array $d): array
    {
        $products = array_values(array_filter((array) ($d['products'] ?? []), 'is_array'));
        $garments = array_values(array_filter((array) ($d['garments'] ?? []), 'is_array'));
        $enabled = (bool) ($d['merch_enabled'] ?? false) && count($products) > 0;

        return [
            'enabled' => $enabled,
            'presale_open' => (bool) ($d['presale_open'] ?? false),
            'presale_closes_at' => $d['presale_closes_at'] ?? null,
            'pickup_enabled' => (bool) ($d['pickup_enabled'] ?? false),
            'shop_url' => $d['shop_url'] ?? null,
            'artist' => $d['artist']['name'] ?? null,
            'fonts_css' => $d['fonts_css'] ?? null,
            'price_from' => $garments ? min(array_map(fn ($g) => (float) ($g['price'] ?? 0), $garments)) : null,
            'garments' => array_map(fn ($g) => [
                'name' => (string) ($g['name'] ?? ''),
                'price' => (float) ($g['price'] ?? 0),
            ], $garments),
            'products' => array_map(fn ($p) => [
                'text' => (string) ($p['text'] ?? ''),
                'song' => $p['song'] ?? null,
                'url' => $p['url'] ?? null,
                'mockup_svg' => isset($p['mockup_svg']) && str_starts_with((string) $p['mockup_svg'], '<svg') ? $p['mockup_svg'] : null,
            ], array_slice($products, 0, 8)),
        ];
    }
}
