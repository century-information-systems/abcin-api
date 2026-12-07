<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Club;
use App\Models\Payment;
use App\Models\Player;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        $club = Club::factory()->create();

        return [
            'payable_type' => Player::class,
            'payable_id' => Player::factory(),
            'club_id' => $club->id,
            'type' => PaymentType::PlayerDues,
            'amount' => 500000, // ₦5,000
            'method' => PaymentMethod::Paystack,
            'status' => PaymentStatus::Completed,
            'paystack_reference' => 'ABCIN-'.fake()->bothify('??########'),
        ];
    }

    public function pending(): static
    {
        return $this->state(['status' => PaymentStatus::Pending]);
    }

    public function bankTransfer(): static
    {
        return $this->state(['method' => PaymentMethod::BankTransfer, 'paystack_reference' => null]);
    }

    public function failed(): static
    {
        return $this->state(['status' => PaymentStatus::Failed]);
    }

    public function registration(): static
    {
        return $this->state(function (array $attributes) {
            $club = Club::find($attributes['club_id']) ?? Club::factory()->create();

            return [
                'payable_type' => Club::class,
                'payable_id' => $club->id,
                'club_id' => $club->id,
                'type' => PaymentType::ClubRegistration,
                'amount' => (int) config('payments.club_registration_kobo'),
            ];
        });
    }

    public function renewal(): static
    {
        return $this->state(function (array $attributes) {
            $club = Club::find($attributes['club_id']) ?? Club::factory()->create();

            return [
                'payable_type' => Club::class,
                'payable_id' => $club->id,
                'club_id' => $club->id,
                'type' => PaymentType::ClubRenewal,
                'amount' => (int) config('payments.club_renewal_kobo'),
            ];
        });
    }
}
