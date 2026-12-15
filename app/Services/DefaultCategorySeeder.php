<?php

namespace App\Services;

use App\Models\User;

class DefaultCategorySeeder
{
    /** @var array<string, list<array{name: string, icon: string, color: string}>> */
    private const CATEGORIES = [
        'income' => [
            ['name' => 'Gaji', 'icon' => '💼', 'color' => '#059669'],
            ['name' => 'Bonus', 'icon' => '🎁', 'color' => '#10B981'],
            ['name' => 'Bisnis', 'icon' => '🏪', 'color' => '#0D9488'],
            ['name' => 'Hadiah', 'icon' => '🎉', 'color' => '#14B8A6'],
            ['name' => 'Lainnya', 'icon' => '＋', 'color' => '#64748B'],
        ],
        'expense' => [
            ['name' => 'Makanan', 'icon' => '🍽️', 'color' => '#F97316'],
            ['name' => 'Transportasi', 'icon' => '🚗', 'color' => '#0EA5E9'],
            ['name' => 'Belanja', 'icon' => '🛍️', 'color' => '#8B5CF6'],
            ['name' => 'Tagihan', 'icon' => '🧾', 'color' => '#64748B'],
            ['name' => 'Kesehatan', 'icon' => '🩺', 'color' => '#EF4444'],
            ['name' => 'Hiburan', 'icon' => '🎬', 'color' => '#EC4899'],
            ['name' => 'Pendidikan', 'icon' => '📚', 'color' => '#3B82F6'],
            ['name' => 'Lainnya', 'icon' => '−', 'color' => '#64748B'],
        ],
    ];

    public function seedFor(User $user): void
    {
        foreach (self::CATEGORIES as $type => $categories) {
            foreach ($categories as $category) {
                $user->categories()->firstOrCreate(
                    ['type' => $type, 'name' => $category['name']],
                    ['icon' => $category['icon'], 'color' => $category['color'], 'is_active' => true],
                );
            }
        }
    }
}
