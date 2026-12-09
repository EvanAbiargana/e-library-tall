<?php

use App\Models\User;
use Tests\TestCase;

uses(TestCase::class);

test('admin role is detected', function () {
    $user = new User(['role' => 'admin']);

    expect($user->isAdmin())->toBeTrue()
        ->and($user->isPetugas())->toBeFalse();
});

test('petugas role is detected', function () {
    $user = new User(['role' => 'petugas']);

    expect($user->isPetugas())->toBeTrue()
        ->and($user->isAdmin())->toBeFalse();
});

test('regular member is neither admin nor petugas', function () {
    $user = new User(['role' => 'user']);

    expect($user->isAdmin())->toBeFalse()
        ->and($user->isPetugas())->toBeFalse();
});
