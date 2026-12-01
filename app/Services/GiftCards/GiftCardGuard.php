<?php

namespace App\Services\GiftCards;

use App\Support\VisitorIp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Oprește ghicirea PIN-ului: după 5 încercări greșite pe un cod sau 30 de pe
 * același vizitator într-o oră, verificarea se refuză. Contorul e pe cod și pe
 * IP-ul vizitatorului (trimis de proxy), nu pe IP-ul serverului site-ului.
 */
class GiftCardGuard
{
    private const MAX_PER_CODE = 5;
    private const MAX_PER_VISITOR = 30;

    public static function blocked(Request $request, string $code): bool
    {
        return (int) Cache::get(self::codeKey($code), 0) >= self::MAX_PER_CODE
            || (int) Cache::get(self::visitorKey($request), 0) >= self::MAX_PER_VISITOR;
    }

    public static function fail(Request $request, string $code): void
    {
        foreach ([self::codeKey($code), self::visitorKey($request)] as $key) {
            Cache::add($key, 0, now()->addHour());
            Cache::increment($key);
        }
    }

    protected static function codeKey(string $code): string
    {
        return 'gc-fail:code:' . strtoupper(trim($code));
    }

    protected static function visitorKey(Request $request): string
    {
        return 'gc-fail:ip:' . VisitorIp::from($request);
    }
}
