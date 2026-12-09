<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SalinDataLaragon extends Command
{
    protected $signature = 'data:salin-laragon';

    protected $description = 'Salin data dari MySQL Laragon ke database utama (PostgreSQL)';

    public function handle(): int
    {
        // Urutan penting: tabel induk dulu, baru yang punya foreign key
        $daftarTabel = ['users', 'categories', 'books', 'loans', 'activity_logs'];

        $asal = DB::connection('laragon');
        $tujuan = DB::connection();

        if ($tujuan->getDriverName() !== 'pgsql') {
            $this->error('Database utama bukan PostgreSQL. Cek DB_CONNECTION di .env.');

            return self::FAILURE;
        }

        foreach ($daftarTabel as $tabel) {
            if ($tujuan->table($tabel)->exists()) {
                $this->error("Tabel {$tabel} di PostgreSQL sudah berisi data. Jalankan: sail artisan migrate:fresh");

                return self::FAILURE;
            }
        }

        $tujuan->transaction(function () use ($daftarTabel, $asal, $tujuan) {
            foreach ($daftarTabel as $tabel) {
                $asal->table($tabel)->orderBy('id')->chunk(500, function ($baris) use ($tujuan, $tabel) {
                    $data = $baris->map(function ($b) use ($tabel) {
                        $b = (array) $b;
                        if ($tabel === 'users') {
                            $b['is_active'] = (bool) $b['is_active']; // MySQL 0/1 -> PostgreSQL true/false
                        }

                        return $b;
                    })->all();

                    $tujuan->table($tabel)->insert($data);
                });

                // Samakan penghitung id otomatis supaya data baru tidak bentrok
                $tujuan->statement(
                    "SELECT setval(pg_get_serial_sequence('{$tabel}', 'id'), COALESCE(MAX(id), 1), MAX(id) IS NOT NULL) FROM {$tabel}"
                );

                $this->info("{$tabel}: ".$tujuan->table($tabel)->count().' baris disalin');
            }
        });

        $this->info('Selesai.');

        return self::SUCCESS;
    }
}
