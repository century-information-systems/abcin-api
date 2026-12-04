<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\NewsStatus;
use App\Models\NewsArticle;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<NewsArticle>
 */
class NewsArticleFactory extends Factory
{
    public function definition(): array
    {
        $title = fake()->sentence(6);

        return [
            'title' => $title,
            'slug' => Str::slug($title).'-'.fake()->unique()->randomNumber(5),
            'body' => implode("\n\n", fake()->paragraphs(4)),
            'category' => fake()->randomElement(['Tournament', 'Rankings', 'Club News', 'Announcements']),
            'status' => NewsStatus::Draft,
        ];
    }

    public function published(): static
    {
        return $this->state([
            'status' => NewsStatus::Published,
            'published_at' => fake()->dateTimeBetween('-3 months', 'now'),
        ]);
    }
}
