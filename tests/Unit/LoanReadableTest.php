<?php

use App\Models\Loan;
use Tests\TestCase;

uses(TestCase::class);

test('active loan that has not expired is readable', function () {
    $loan = new Loan(['format' => 'digital', 'status' => 'aktif', 'expires_at' => now()->addDay()]);

    expect($loan->isReadable())->toBeTrue();
});

test('active loan past its expiry time is not readable', function () {
    $loan = new Loan(['format' => 'digital', 'status' => 'aktif', 'expires_at' => now()->subMinute()]);

    expect($loan->isReadable())->toBeFalse();
});

test('loan that is not active is never readable', function (string $status) {
    $loan = new Loan(['format' => 'digital', 'status' => $status, 'expires_at' => now()->addDay()]);

    expect($loan->isReadable())->toBeFalse();
})->with(['pending', 'ditolak', 'kadaluarsa', 'dibatalkan']);

test('loan without expiry date is not readable', function () {
    $loan = new Loan(['format' => 'digital', 'status' => 'aktif']);

    expect($loan->isReadable())->toBeFalse();
});
