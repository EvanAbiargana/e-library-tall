<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        // Data demo (akun, buku, peminjaman)
        if (app()->isProduction()) {
            $this->command?->warn('Seeder demo dilewati di production.');

            return;
        }

        $this->call([
            DatabaseSeeder::class,
            BookSeeder::class,
            LoanSeeder::class,
            StockOpnameSeeder::class,
        ]);
    }
}
