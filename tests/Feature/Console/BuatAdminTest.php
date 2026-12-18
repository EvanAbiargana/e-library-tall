<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('it creates an active admin with a hashed password', function () {
    $this->artisan('user:buat-admin', ['email' => 'admin@sekolah.test', '--name' => 'Kepala Admin'])
        ->expectsQuestion('Password', 'Rahasia-Panjang-123')
        ->expectsQuestion('Ulangi password', 'Rahasia-Panjang-123')
        ->expectsOutputToContain('berhasil dibuat')
        ->assertSuccessful();

    $admin = User::where('email', 'admin@sekolah.test')->firstOrFail();

    expect($admin->role)->toBe('admin')
        ->and($admin->name)->toBe('Kepala Admin')
        ->and($admin->is_active)->toBeTruthy()
        ->and(Hash::check('Rahasia-Panjang-123', $admin->password))->toBeTrue();
});

test('it refuses when the two passwords differ', function () {
    $this->artisan('user:buat-admin', ['email' => 'admin@sekolah.test'])
        ->expectsQuestion('Password', 'Rahasia-Panjang-123')
        ->expectsQuestion('Ulangi password', 'Beda-Sekali-456')
        ->expectsOutputToContain('tidak sama')
        ->assertFailed();

    $this->assertDatabaseCount('users', 0);
});

test('it refuses a weak password', function () {
    $this->artisan('user:buat-admin', ['email' => 'admin@sekolah.test'])
        ->expectsQuestion('Password', 'abc')
        ->expectsQuestion('Ulangi password', 'abc')
        ->assertFailed();

    $this->assertDatabaseCount('users', 0);
});

test('it refuses an email that is already used, even by a deleted account', function () {
    $old = User::factory()->create(['email' => 'admin@sekolah.test']);
    $old->delete();

    $this->artisan('user:buat-admin', ['email' => 'admin@sekolah.test'])
        ->expectsQuestion('Password', 'Rahasia-Panjang-123')
        ->expectsQuestion('Ulangi password', 'Rahasia-Panjang-123')
        ->assertFailed();

    $this->assertDatabaseCount('users', 1);
});
