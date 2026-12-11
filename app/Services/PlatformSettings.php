<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;

class PlatformSettings
{
    public const DEFINITIONS = [
        'club_registration_fee' => ['label' => 'New club registration fee', 'fallback' => 'payments.club_registration_kobo'],
        'club_renewal_fee' => ['label' => 'Annual club renewal fee', 'fallback' => 'payments.club_renewal_kobo'],
    ];

    public function amount(string $key): int
    {
        $value = DB::table('settings')->where('key', $key)->value('value');

        return (int) ($value ?? config(self::DEFINITIONS[$key]['fallback']));
    }

    public function all(): array
    {
        return collect(self::DEFINITIONS)->map(fn ($definition, $key) => [
            'key' => $key,
            'group' => 'Fees',
            'label' => $definition['label'],
            'type' => 'money',
            'value' => (string) $this->amount($key),
            'hint' => $key === 'club_registration_fee' ? 'Charged once to a newly registered club.' : 'Charged annually to clubs.',
        ])->values()->all();
    }
}
