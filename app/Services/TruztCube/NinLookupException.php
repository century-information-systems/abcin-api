<?php

declare(strict_types=1);

namespace App\Services\TruztCube;

/**
 * A lookup that could not produce an answer — as distinct from a lookup that
 * answered and simply didn't match the player. The message is written for the
 * admin standing in front of the Verify button, so it says what they should do
 * next rather than restating the status code.
 */
class NinLookupException extends \RuntimeException
{
    private function __construct(
        string $message,
        public readonly string $reason,
        public readonly bool $retryable,
    ) {
        parent::__construct($message);
    }

    public static function fromStatus(int $status, string $providerMessage): self
    {
        return match (true) {
            $status === 400 => new self(
                'The NIN on this player\'s profile was rejected as invalid. Check the 11 digits and try again.',
                'invalid_nin',
                false,
            ),
            $status === 401 || $status === 403 => new self(
                'Identity verification is not configured correctly — ABCIN\'s TruztCube credentials were rejected.',
                'misconfigured',
                false,
            ),
            $status === 402 => new self(
                'ABCIN\'s TruztCube balance is exhausted. Top it up before verifying any more players.',
                'wallet_empty',
                false,
            ),
            $status === 429 => new self(
                'Too many verification attempts at once. Wait a moment and try again.',
                'rate_limited',
                true,
            ),
            // 503 here is the common one: TruztCube passes through NIMC being
            // busy, and the call is not billed. Always worth retrying.
            $status >= 500 => new self(
                'The national identity service is busy right now. This one is safe to retry in a minute.',
                'provider_unavailable',
                true,
            ),
            default => new self(
                "Identity verification failed unexpectedly ({$status}): {$providerMessage}",
                'unknown',
                true,
            ),
        };
    }

    public static function unreachable(\Throwable $previous): self
    {
        return new self(
            'Could not reach the identity verification service. Check the connection and try again.',
            'unreachable',
            true,
        );
    }
}
