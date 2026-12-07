<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\TransferWindow;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransferWindow>
 */
class TransferWindowFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->year().' window',
            'opens_at' => now()->subDay(),
            'closes_at' => now()->addDay(),
            'created_by' => User::factory(),
        ];
    }
}
