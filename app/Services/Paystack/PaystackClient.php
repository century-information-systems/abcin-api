<?php

declare(strict_types=1);

namespace App\Services\Paystack;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Thin wrapper over Paystack's REST API. Nothing else in the app talks to
 * Paystack directly — the Requirements doc's architecture is explicit that
 * no client (frontend or otherwise) talks to Paystack except through here.
 */
class PaystackClient
{
    /**
     * @return array<string, mixed>
     */
    public function initializeTransaction(string $email, int $amountKobo, string $reference, string $callbackUrl): array
    {
        return $this->client()->post('transaction/initialize', [
            'email' => $email,
            'amount' => $amountKobo,
            'reference' => $reference,
            'callback_url' => $callbackUrl,
        ])->throw()->json('data');
    }

    /**
     * @return array<string, mixed>
     */
    public function verifyTransaction(string $reference): array
    {
        return $this->client()->get("transaction/verify/{$reference}")->throw()->json('data');
    }

    /**
     * A transient DNS/connection hiccup reaching Paystack shouldn't surface
     * to the payer as a failed payment — retry() here wraps the actual send,
     * so it covers a ConnectionException (DNS lookup timeout, etc.) the same
     * way it would cover a request that merely came back slow; a genuine
     * Paystack-side error still reaches throw() unretried on the final
     * attempt and propagates as before.
     *
     * force_ip_resolve=v4 works around a specific failure seen from the
     * long-running `php artisan serve` process (not a one-off CLI/tinker
     * call): it would hang resolving Paystack's AAAA record and only fail
     * once curl gave up on IPv6, even though plain IPv4 worked instantly
     * every time. Forcing IPv4 skips that hang entirely rather than
     * papering over it with more retries.
     */
    private function client(): PendingRequest
    {
        return Http::baseUrl(config('services.paystack.base_url'))
            ->withToken(config('services.paystack.secret_key'))
            ->withOptions(['force_ip_resolve' => 'v4'])
            ->retry(3, 300);
    }
}
