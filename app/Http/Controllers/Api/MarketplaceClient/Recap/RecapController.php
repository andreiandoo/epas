<?php

namespace App\Http\Controllers\Api\MarketplaceClient\Recap;

use App\Http\Controllers\Api\MarketplaceClient\BaseController;
use App\Models\MarketplaceCustomer;
use App\Models\RecapShare;
use App\Models\RecapSnapshot;
use App\Services\Recap\CustomerRecap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Recap-ul anului pe AmBilet.
 *  GET  customer/recap          datele clientului logat (se calculează din bilete, cache 30 min)
 *  POST customer/recap/share    copie fixă pentru linkul public, cu ce ascunde omul
 *  GET  recap/{token}           linkul public (WhatsApp), fără cont
 */
class RecapController extends BaseController
{
    public function __construct(private readonly CustomerRecap $recap) {}

    public function show(Request $request): JsonResponse
    {
        $customer = $this->customer($request);
        $year = $this->year($request);

        $data = Cache::remember("recap:{$customer->id}:{$year}", now()->addMinutes(30), fn () => $this->recap->build($customer, $year));

        return $this->success($data);
    }

    public function share(Request $request): JsonResponse
    {
        $customer = $this->customer($request);
        $client = $this->requireClient($request);
        $year = $this->year($request);
        $v = $request->validate([
            'model' => 'required|in:A,B,C,D',
            'hide_name' => 'sometimes|boolean',
            'hide_places' => 'sometimes|boolean',
        ]);

        $data = Cache::remember("recap:{$customer->id}:{$year}", now()->addMinutes(30), fn () => $this->recap->build($customer, $year));
        if (! empty($data['empty'])) {
            return $this->error('Nu ai încă seri în ' . $year . '.', 422);
        }
        $options = ['hide_name' => (bool) ($v['hide_name'] ?? false), 'hide_places' => (bool) ($v['hide_places'] ?? false)];

        $share = RecapShare::firstOrNew(['marketplace_customer_id' => $customer->id, 'year' => $year, 'model' => $v['model']]);
        $share->fill([
            'marketplace_client_id' => $client->id,
            'token' => $share->token ?: Str::lower(Str::random(12)),
            'options' => $options,
            'payload' => $this->private($data, $options),
        ])->save();

        return $this->success(['token' => $share->token, 'model' => $share->model]);
    }

    public function public(Request $request, string $token): JsonResponse
    {
        $client = $this->requireClient($request);
        $share = RecapShare::where('token', $token)->where('marketplace_client_id', $client->id)->first();
        if (! $share) {
            return $this->error('Recap-ul nu există.', 404);
        }
        $share->increment('views');

        return $this->success(['model' => $share->model, 'recap' => $share->payload]);
    }

    /** Linkul privat din emailul de final de an: recap-ul calculat dinainte, fără cont. */
    public function privateShow(Request $request, string $token): JsonResponse
    {
        $snap = $this->snapshot($request, $token);
        $snap->forceFill(['opened_at' => $snap->opened_at ?? now(), 'open_count' => $snap->open_count + 1])->save();

        return $this->success(['recap' => $snap->payload, 'unsubscribed' => (bool) $snap->unsubscribed_at]);
    }

    /** Din linkul privat: omul alege modelul și ce ascunde, apoi primește linkul public. */
    public function privateShare(Request $request, string $token): JsonResponse
    {
        $snap = $this->snapshot($request, $token);
        $v = $request->validate([
            'model' => 'required|in:A,B,C,D',
            'hide_name' => 'sometimes|boolean',
            'hide_places' => 'sometimes|boolean',
        ]);
        $options = ['hide_name' => (bool) ($v['hide_name'] ?? false), 'hide_places' => (bool) ($v['hide_places'] ?? false)];
        $share = RecapShare::firstOrNew(['marketplace_customer_id' => $snap->marketplace_customer_id, 'year' => $snap->year, 'model' => $v['model']]);
        $share->fill([
            'marketplace_client_id' => $snap->marketplace_client_id,
            'token' => $share->token ?: Str::lower(Str::random(12)),
            'options' => $options,
            'payload' => $this->private($snap->payload, $options),
        ])->save();

        return $this->success(['token' => $share->token, 'model' => $share->model]);
    }

    /** „Nu mai vreau emailuri de felul ăsta”: scoate acordul de marketing al clientului. */
    public function privateUnsubscribe(Request $request, string $token): JsonResponse
    {
        $snap = $this->snapshot($request, $token);
        $snap->forceFill(['unsubscribed_at' => $snap->unsubscribed_at ?? now()])->save();
        $snap->customer?->forceFill(['accepts_marketing' => false])->save();

        return $this->success(['unsubscribed' => true]);
    }

    private function snapshot(Request $request, string $token): RecapSnapshot
    {
        $client = $this->requireClient($request);
        $snap = RecapSnapshot::where('token', $token)->where('marketplace_client_id', $client->id)->first();
        if (! $snap) {
            abort(404, 'Recap-ul nu există.');
        }

        return $snap;
    }

    /** Ce vede lumea pe linkul public: fără nume sau fără săli și orașe, dacă așa a ales omul. */
    private function private(array $d, array $o): array
    {
        if ($o['hide_name']) {
            $d['name'] = '';
            $d['initials'] = '★';
        }
        if ($o['hide_places']) {
            foreach (['stops', 'places', 'cities', 'venues'] as $k) {
                $d[$k] = [];
            }
            $d['km'] = 0;
            $d['city'] = '';
            $d['seat'] = null;
            $d['first']['venue'] = '';
            $d['last']['venue'] = '';
            $d['receipt'] = array_map(fn ($r) => [$r[0], $r[1], ''], $d['receipt'] ?? []);
            $d['stubs'] = array_map(fn ($r) => [$r[0], preg_replace('/,.*$/', '', $r[1])], $d['stubs'] ?? []);
        }

        return $d;
    }

    private function year(Request $request): int
    {
        $y = (int) $request->query('year', now('Europe/Bucharest')->year);

        return max(2020, min((int) now()->year, $y));
    }

    private function customer(Request $request): MarketplaceCustomer
    {
        $c = $request->user();
        if (! $c instanceof MarketplaceCustomer) {
            abort(401, 'Unauthorized');
        }

        return $c;
    }
}
