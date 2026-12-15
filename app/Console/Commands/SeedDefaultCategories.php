<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\DefaultCategorySeeder;
use Illuminate\Console\Command;

class SeedDefaultCategories extends Command
{
    protected $signature = 'categories:seed-defaults';

    protected $description = 'Add missing default categories to every existing user';

    public function handle(DefaultCategorySeeder $seeder): int
    {
        User::query()->chunkById(100, function ($users) use ($seeder): void {
            foreach ($users as $user) {
                $seeder->seedFor($user);
            }
        });

        $this->info('Default categories are available for every user.');

        return self::SUCCESS;
    }
}
