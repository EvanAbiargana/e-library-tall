<?php

// Berkas contoh .env ikut masuk Git, jadi tidak boleh berisi rahasia atau sambungan database lokal.
dataset('env examples', ['.env.example', '.env.production.example']);

test('env example files never mention the local laragon connection', function (string $file) {
    expect(file_get_contents(base_path($file)))->not->toContain('LARAGON');
})->with('env examples');

test('env example files hold no real secrets', function (string $file) {
    $secrets = ['APP_KEY', 'DB_PASSWORD', 'MAIL_PASSWORD', 'AWS_SECRET_ACCESS_KEY', 'REDIS_PASSWORD'];

    $lines = collect(file(base_path($file), FILE_IGNORE_NEW_LINES))
        ->reject(fn (string $line) => str_starts_with(trim($line), '#'));

    foreach ($secrets as $key) {
        $value = $lines
            ->first(fn (string $line) => str_starts_with($line, $key.'='));

        $value = $value === null ? '' : trim(substr($value, strlen($key) + 1), " \t\"'");

        // Kosong, null, atau penanda GANTI berarti aman
        expect(in_array($value, ['', 'null', 'GANTI'], true))->toBeTrue("{$key} di {$file} berisi nilai sungguhan");
    }
})->with('env examples');
