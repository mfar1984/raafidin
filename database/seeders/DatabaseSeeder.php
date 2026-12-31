<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Makes the first user from SEED_USER_EMAIL and SEED_USER_PASSWORD, when both are set in .env.
     * Meant for a local or test copy; on the live server use `php artisan user:create`.
     */
    public function run(): void
    {
        $seed = config('firm.seed_user');

        if (! $seed['email'] || ! $seed['password']) {
            $this->command?->warn('No user made: set SEED_USER_EMAIL and SEED_USER_PASSWORD in .env, or run php artisan user:create.');

            return;
        }

        User::updateOrCreate(
            ['email' => strtolower($seed['email'])],
            ['name' => $seed['name'], 'password' => $seed['password'], 'role' => 'admin', 'active' => true],
        );
    }
}
