<?php

namespace Database\Factories;

use App\Models\PreviewLink;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PreviewLink>
 */
class PreviewLinkFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'amount_cents' => fake()->numberBetween(500, 20000),
            'description' => fake()->words(3, true),
        ];
    }
}
