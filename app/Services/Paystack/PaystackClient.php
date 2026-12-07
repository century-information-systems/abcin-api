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

    private function client(): PendingRequest
    {
        return Http::baseUrl(config('services.paystack.base_url'))
            ->withToken(config('services.paystack.secret_key'));
    }
}
