<?php

namespace Database\Factories;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Transaction>
 */
class TransactionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'category_id' => null,
            'type' => fake()->randomElement(['income', 'expense']),
            'amount' => fake()->numberBetween(1, 5_000_000),
            'description' => fake()->sentence(3),
            'transaction_date' => fake()->date(),
        ];
    }
}
