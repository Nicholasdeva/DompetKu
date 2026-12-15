<?php

namespace App\Models;

use Database\Factories\FinancialSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'opening_balance', 'opening_balance_date', 'currency', 'history_page_size'])]
class FinancialSetting extends Model
{
    /** @use HasFactory<FinancialSettingFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'opening_balance' => 'integer',
            'opening_balance_date' => 'date',
            'history_page_size' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
