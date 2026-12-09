<?php

use App\Models\Loan;
use App\Models\User;

test('approve() activates the loan and sets approver and expiry', function () {
    $this->freezeSecond();
    $petugas = User::factory()->petugas()->create();
    $loan = Loan::factory()->create();

    $loan->approve($petugas, 7);
    $loan->refresh();

    expect($loan->status)->toBe('aktif')
        ->and($loan->duration_days)->toBe(7)
        ->and($loan->approved_by)->toBe($petugas->id)
        ->and($loan->expires_at->equalTo(now()->addDays(7)))->toBeTrue();
});

test('expireOverdue() only expires active loans past their deadline', function () {
    $overdue = Loan::factory()->overdue()->create();
    $stillActive = Loan::factory()->active()->create();
    $pending = Loan::factory()->create();

    $count = Loan::expireOverdue();

    expect($count)->toBe(1)
        ->and($overdue->refresh()->status)->toBe('kadaluarsa')
        ->and($stillActive->refresh()->status)->toBe('aktif')
        ->and($pending->refresh()->status)->toBe('pending');
});

test('an active loan expires once time travels past its deadline', function () {
    $loan = Loan::factory()->active(3)->create();

    $this->travel(4)->days();
    Loan::expireOverdue();

    expect($loan->refresh()->status)->toBe('kadaluarsa');
});

test('filterReport() filters by status', function () {
    Loan::factory()->count(2)->create();
    Loan::factory()->active()->create();

    expect(Loan::filterReport('pending', null, null)->count())->toBe(2)
        ->and(Loan::filterReport('aktif', null, null)->count())->toBe(1)
        ->and(Loan::filterReport(null, null, null)->count())->toBe(3);
});

test('filterReport() filters by date range', function () {
    Loan::factory()->create(['requested_at' => '2026-01-10 10:00:00']);
    Loan::factory()->create(['requested_at' => '2026-02-10 10:00:00']);
    Loan::factory()->create(['requested_at' => '2026-03-10 10:00:00']);

    expect(Loan::filterReport(null, '2026-02-01', '2026-02-28')->count())->toBe(1)
        ->and(Loan::filterReport(null, '2026-02-01', null)->count())->toBe(2)
        ->and(Loan::filterReport(null, null, '2026-02-28')->count())->toBe(2);
});
