<?php

namespace App\Http\Controllers\Api\MarketplaceClient;

use App\Models\MarketplaceCustomer;
use App\Models\MarketplaceOrganizer;
use App\Models\MarketplacePass;
use App\Services\Passes\PassMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Abonament fără cont (ex. site-ul whitelabel al organizatorului): clientul
 * dă codul abonamentului și emailul cu care l-a cumpărat. Totul se face ca
 * în „Abonamentele mele”, dar doar pentru acel abonament, iar biletele pleacă
 * mereu pe emailul abonamentului.
 */
class PassCodeController extends PassAccountController
{
    private const MAX_FAILS_IP = 20;
    private const MAX_FAILS_CODE = 5;

    public function show(Request $request): JsonResponse
    {
        if ($denied = $this->resolve($request)) {
            return $denied;
        }
        $response = $this->index($request);
        $data = $response->getData(true);
        $data['data']['sent_to'] = $this->maskEmail((string) $this->onlyPass->customer->email);

        return $response->setData($data);
    }

    public function forEvent(Request $request): JsonResponse
    {
        if ($denied = $this->resolve($request)) {
            return $denied;
        }

        return $this->event($request, (string) $request->input('event', ''));
    }

    public function reserveByCode(Request $request): JsonResponse
    {
        if ($denied = $this->resolve($request)) {
            return $denied;
        }
        $response = $this->reserve($request);
        if ($response->getStatusCode() < 300) {
            $data = $response->getData(true);
            $data['data']['sent_to'] = $this->maskEmail((string) $this->onlyPass->customer->email);
            $response->setData($data);
        }

        return $response;
    }

    public function cancelByCode(Request $request, int $reservationId): JsonResponse
    {
        if ($denied = $this->resolve($request)) {
            return $denied;
        }

        return $this->cancel($request, $reservationId);
    }

    // ----------------------------------------------------------------

    /** Găsește abonamentul după cod + email; null = în regulă, altfel răspunsul de refuz. */
    protected function resolve(Request $request): ?JsonResponse
    {
        $client = $this->requireClient($request);
        $code = strtoupper(trim((string) $request->input('code', '')));
        $email = mb_strtolower(trim((string) $request->input('email', '')));
        $ipKey = 'pass-code-fail:ip:' . \App\Support\VisitorIp::from($request);
        $codeKey = 'pass-code-fail:code:' . $code;

        if ((int) Cache::get($ipKey, 0) >= self::MAX_FAILS_IP || (int) Cache::get($codeKey, 0) >= self::MAX_FAILS_CODE) {
            return $this->error('Prea multe încercări. Încearcă din nou peste o oră.', 429);
        }

        $pass = preg_match('/^AB-[A-Z0-9]{6,20}$/', $code) && filter_var($email, FILTER_VALIDATE_EMAIL)
            ? MarketplacePass::where('marketplace_client_id', $client->id)->where('code', $code)->with('customer')->first()
            : null;

        $ok = $pass && $pass->customer && mb_strtolower(trim((string) $pass->customer->email)) === $email
            && $this->organizerAllowed($request, (int) $pass->marketplace_organizer_id);

        if (!$ok) {
            foreach ([$ipKey, $codeKey] as $key) {
                Cache::add($key, 0, now()->addHour());
                Cache::increment($key);
            }

            return $this->error('Codul și emailul nu se potrivesc cu niciun abonament.', 404);
        }

        $this->onlyPass = $pass;

        return null;
    }

    /** Pe cheia whitelabel: doar abonamentele organizatorului (și ale celor asociați). */
    protected function organizerAllowed(Request $request, int $organizerId): bool
    {
        $whitelabelId = $request->attributes->get('whitelabel_organizer_id');
        if (!$whitelabelId) {
            return true;
        }
        $organizer = MarketplaceOrganizer::find($whitelabelId);

        return $organizer && in_array($organizerId, $organizer->whitelabelOrganizerIds(), true);
    }

    /** @return array{0: \App\Models\MarketplaceClient, 1: MarketplaceCustomer} */
    protected function who(Request $request): array
    {
        abort_unless($this->onlyPass && $this->onlyPass->customer, 404);

        return [$this->requireClient($request), $this->onlyPass->customer];
    }

    /** Fără link de test aici: în modul test merg doar abonamentele de probă. */
    protected function isTester(Request $request, $client): bool
    {
        return PassMode::get($client, PassMode::RESERVATIONS) === PassMode::TEST && !empty($this->onlyPass?->meta['test']);
    }

    protected function isOpen(Request $request, $client): bool
    {
        $mode = PassMode::get($client, PassMode::RESERVATIONS);

        return $mode === PassMode::ON || ($mode === PassMode::TEST && $this->isTester($request, $client));
    }

    protected function maskEmail(string $email): string
    {
        [$user, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($user, 0, 2) . str_repeat('•', max(1, mb_strlen($user) - 2)) . '@' . $domain;
    }
}
