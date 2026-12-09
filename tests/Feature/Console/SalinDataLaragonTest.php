<?php

use Illuminate\Support\Facades\Artisan;

test('the data:salin-laragon command is registered', function () {
    expect(Artisan::all())->toHaveKey('data:salin-laragon');
});

test('the command refuses to run when the main database is not PostgreSQL', function () {
    // Saat test, aplikasi memakai SQLite (lihat phpunit.xml), jadi command harus menolak.
    $this->artisan('data:salin-laragon')
        ->expectsOutputToContain('bukan PostgreSQL')
        ->assertFailed();
});
