<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class BuatAdmin extends Command
{
    protected $signature = 'user:buat-admin {email : Email untuk login} {--name=Administrator : Nama admin}';

    protected $description = 'Buat akun admin (dipakai untuk admin pertama di server, karena seeder demo tidak jalan di production)';

    public function handle(): int
    {
        $password = (string) $this->secret('Password');

        if ($password !== (string) $this->secret('Ulangi password')) {
            $this->error('Password dan ulangannya tidak sama.');

            return self::FAILURE;
        }

        $validator = Validator::make([
            'name' => (string) $this->option('name'),
            'email' => (string) $this->argument('email'),
            'password' => $password,
        ], [
            'name' => ['required', 'string', 'max:255'],
            // Rule::unique ikut menghitung akun yang sudah dihapus (soft delete)
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $data = $validator->validated();

        User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->info("Admin {$data['email']} berhasil dibuat.");

        return self::SUCCESS;
    }
}
