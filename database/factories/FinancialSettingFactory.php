<?php

namespace Database\Factories;

use App\Models\FinancialSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FinancialSetting> */
class FinancialSettingFactory extends Factory
{
    protected $model = FinancialSetting::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'opening_balance' => 0,
            'opening_balance_date' => null,
            'currency' => 'IDR',
            'history_page_size' => 10,
        ];
    }
}
