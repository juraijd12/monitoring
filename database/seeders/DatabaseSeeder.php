<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database for local development.
     *
     * Production administrators are created with `php artisan ops:create-admin`.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Skipping development seed data in production. Use `php artisan ops:create-admin`.');

            return;
        }

        // Local development login: username "admin", password "password".
        User::query()->updateOrCreate(
            ['username' => 'admin'],
            [
                'name' => 'Development Admin',
                'email' => 'admin@example.test',
                'role' => UserRole::Admin,
                'is_active' => true,
                'password' => 'password',
            ],
        );

        // Local development login: username "editor", password "password".
        $editor = User::query()->updateOrCreate(
            ['username' => 'editor'],
            [
                'name' => 'Development Editor',
                'email' => 'editor@example.test',
                'role' => UserRole::Editor,
                'is_active' => true,
                'password' => 'password',
            ],
        );

        // Example locations from the project brief.
        foreach (['Dansullan', 'Warehouse', 'Project Site 1', 'Project Site 2'] as $index => $name) {
            Location::query()->firstOrCreate(['name' => $name], ['sort_order' => ($index + 1) * 10]);
        }

        $editor->locations()->syncWithoutDetaching(
            Location::query()->where('name', 'Dansullan')->pluck('id'),
        );
    }
}
