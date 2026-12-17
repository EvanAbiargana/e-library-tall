<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        foreach ([['admin', 'Admin'], ['petugas', 'Petugas'], ['user', 'User Demo']] as [$role, $name]) {
            $email = "{$role}@example.com";

            if (User::where('email', $email)->doesntExist()) {
                User::factory()->create([
                    'name' => $name,
                    'email' => $email,
                    'role' => $role,
                    'password' => Hash::make('12345678'),
                ]);
            }
        }

        if (app()->environment('testing')) {
            return;
        }

        $this->call([
            BookSeeder::class,
            LoanSeeder::class,
            StockOpnameSeeder::class,
        ]);
    }
}
