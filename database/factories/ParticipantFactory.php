<?php

namespace Database\Factories;

use App\Models\Bill;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Participant>
 */
class ParticipantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bill_id' => Bill::factory(),
            'user_id' => null,
            'display_name' => fake()->unique()->firstName(),
        ];
    }

    /**
     * A participant who has an account, rather than a name-only guest.
     */
    public function forUser(User $user): static
    {
        return $this->state(fn (): array => [
            'user_id' => $user->id,
            'display_name' => $user->name,
        ]);
    }
}
