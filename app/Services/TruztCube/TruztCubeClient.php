<?php

declare(strict_types=1);

namespace App\Services\TruztCube;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Thin wrapper over TruztCube's NIMC NIN lookup — the only thing in the app
 * that talks to them, same arrangement as PaystackClient.
 *
 * Two things about this provider are worth knowing before changing anything
 * here, both confirmed against the live sandbox rather than the docs:
 *
 * 1. A `sk_test_` key answers EVERY NIN with the same fixture — "JOHN JAMES
 *    DOE", requestId "MOCKABC12345". It is not a pass-through to NIMC. That
 *    is why NinIdentity carries an `isMock` flag and why the integration
 *    ships disabled (see config/services.php).
 * 2. Lookups are billed. The response reports `charged`, which came back as
 *    60 on a first lookup of a NIN and 0 on immediate repeats, so they
 *    de-duplicate their side too — but an Idempotency-Key is still sent so a
 *    double-clicked Verify button can never bill twice.
 */
class TruztCubeClient
{
    public function isEnabled(): bool
    {
        return (bool) config('services.truztcube.enabled')
            && filled(config('services.truztcube.api_key'))
            && filled(config('services.truztcube.enterprise_id'));
    }

    /**
     * @param  string  $idempotencyKey  stable per (player, nin) — see PlayerService::verify()
     *
     * @throws NinLookupException when no answer could be obtained
     */
    public function lookupNin(string $nin, string $idempotencyKey, string $reason = 'ABCIN player identity verification'): NinIdentity
    {
        try {
            $response = $this->client()
                ->withHeaders(['Idempotency-Key' => $idempotencyKey])
                ->post('nin/raw/lookup', [
                    'nin' => $nin,
                    'enterpriseId' => config('services.truztcube.enterprise_id'),
                    'requestReason' => $reason,
                ]);
        } catch (ConnectionException $e) {
            throw NinLookupException::unreachable($e);
        }

        // Their correlation id is what their support asks for first.
        $correlationId = $response->header('x-correlation-id');

        if ($response->failed() || $response->json('success') !== true) {
            $status = $response->status();
            $message = (string) ($response->json('message') ?? 'no message');
            Log::warning("TruztCube NIN lookup failed ({$status}): {$message} [correlation {$correlationId}]");

            throw NinLookupException::fromStatus($status, $message);
        }

        $identity = NinIdentity::fromResponse($response->json('data') ?? []);

        Log::info(sprintf(
            'TruztCube NIN lookup ok [correlation %s] charged=%d mock=%s',
            $correlationId,
            $identity->charged,
            $identity->isMock ? 'yes' : 'no',
        ));

        return $identity;
    }

    /**
     * retry() only covers the transport and 5xx-with-throw cases via the
     * ConnectionException path; the 503 "provider is very busy" body is
     * returned as a normal response and handled by the caller, since
     * hammering a busy NIMC is what causes the rate limit in the first place.
     *
     * force_ip_resolve=v4 for the same reason as PaystackClient: the
     * long-running `php artisan serve` process hangs on AAAA resolution.
     */
    private function client(): PendingRequest
    {
        return Http::baseUrl((string) config('services.truztcube.base_url'))
            ->withHeaders(['x-api-key' => (string) config('services.truztcube.api_key')])
            ->withOptions(['force_ip_resolve' => 'v4'])
            ->timeout(45)
            ->retry(2, 500, throw: false);
    }
}
