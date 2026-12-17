<?php

declare(strict_types=1);

namespace App\Services\TruztCube;

/**
 * The slice of a NIN lookup ABCIN actually uses.
 *
 * Deliberately narrow. The raw response also carries base64 face and
 * signature images, a residential address and tax details — none of which
 * ABCIN needs to decide whether a player is who they say they are, and all of
 * which we would then be storing. Everything outside this class is dropped at
 * the boundary rather than persisted and forgotten about.
 */
class NinIdentity
{
    /**
     * @param  string|null  $gender  'male'/'female', translated from the provider's 'm'/'f'
     * @param  string|null  $dateOfBirth  ISO (Y-m-d); the provider sends d-m-Y
     * @param  bool  $isMock  a sk_test_ key answers every NIN with the same fixture
     */
    public function __construct(
        public readonly string $firstName,
        public readonly ?string $middleName,
        public readonly string $lastName,
        public readonly ?string $gender,
        public readonly ?string $dateOfBirth,
        public readonly ?string $requestId,
        public readonly ?string $verificationId,
        public readonly int $charged,
        public readonly bool $isMock,
    ) {}

    /**
     * @param  array<string, mixed>  $data  the `data` object of a successful lookup
     */
    public static function fromResponse(array $data): self
    {
        $bio = $data['biographicData'] ?? [];
        $requestId = isset($data['requestId']) ? (string) $data['requestId'] : null;

        return new self(
            firstName: (string) ($bio['firstName'] ?? ''),
            middleName: ($bio['middleName'] ?? null) ? (string) $bio['middleName'] : null,
            lastName: (string) ($bio['lastName'] ?? ''),
            gender: match (strtolower((string) ($bio['gender'] ?? ''))) {
                'm', 'male' => 'male',
                'f', 'female' => 'female',
                default => null,
            },
            dateOfBirth: self::isoDate($bio['dateOfBirth'] ?? null),
            requestId: $requestId,
            verificationId: isset($data['verificationId']) ? (string) $data['verificationId'] : null,
            charged: (int) ($data['charged'] ?? 0),
            // The sandbox marks its fixture this way; see TruztCubeClient.
            isMock: $requestId !== null && str_starts_with(strtoupper($requestId), 'MOCK'),
        );
    }

    /** The full name as the provider holds it, for an admin to eyeball. */
    public function fullName(): string
    {
        return trim(implode(' ', array_filter([$this->firstName, $this->middleName, $this->lastName])));
    }

    /**
     * What gets persisted on the player — no biometrics, no address.
     *
     * @return array<string, mixed>
     */
    public function toAuditArray(): array
    {
        return [
            'first_name' => $this->firstName,
            'middle_name' => $this->middleName,
            'last_name' => $this->lastName,
            'gender' => $this->gender,
            'date_of_birth' => $this->dateOfBirth,
            'request_id' => $this->requestId,
            'verification_id' => $this->verificationId,
            'charged' => $this->charged,
            'is_mock' => $this->isMock,
        ];
    }

    /** `11-07-2025` → `2025-07-11`; anything unparseable becomes null. */
    private static function isoDate(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        $parsed = \DateTimeImmutable::createFromFormat('d-m-Y', $value);

        return $parsed ? $parsed->format('Y-m-d') : null;
    }
}
