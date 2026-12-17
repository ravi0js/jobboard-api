<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Role;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;


class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

       $this->call([
        RoleSeeder::class,
        CategorySeeder::class,
    ]);

        // Demo accounts use a known password, so never create them in production.
        if (app()->environment('local')) {
            $this->call(UserSeeder::class);
        }
    }
}
