<?php

namespace Database\Factories;

use App\Models\EmailOtpChallenge;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<EmailOtpChallenge>
 */
class EmailOtpChallengeFactory extends Factory
{
    protected $model = EmailOtpChallenge::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'purpose' => 'login',
            'token_hash' => Hash::make((string) fake()->numberBetween(100000, 999999)),
            'expires_at' => now()->addMinutes(5),
            'sent_at' => now(),
            'consumed_at' => null,
            'attempts' => 0,
        ];
    }
}
