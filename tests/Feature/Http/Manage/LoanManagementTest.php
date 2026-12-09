<?php

use App\Models\Loan;
use App\Models\User;

beforeEach(function () {
    $this->petugas = User::factory()->petugas()->create();
    $this->actingAs($this->petugas);
});

test('petugas can approve a pending loan', function () {
    $this->freezeSecond();
    $loan = Loan::factory()->create();

    $this->put(route('manage.loans.update', $loan), ['action' => 'approve', 'duration_days' => 7])
        ->assertSessionHas('success');

    $loan->refresh();
    expect($loan->status)->toBe('aktif')
        ->and($loan->duration_days)->toBe(7)
        ->and($loan->approved_by)->toBe($this->petugas->id)
        ->and($loan->expires_at->equalTo(now()->addDays(7)))->toBeTrue();
    $this->assertDatabaseHas('activity_logs', ['activity' => 'approve_loan']);
});

test('petugas can reject a pending loan', function () {
    $loan = Loan::factory()->create();

    $this->put(route('manage.loans.update', $loan), ['action' => 'reject'])
        ->assertSessionHas('success');

    expect($loan->refresh()->status)->toBe('ditolak');
    $this->assertDatabaseHas('activity_logs', ['activity' => 'reject_loan']);
});

test('approval needs a valid duration of 3, 7 or 14 days', function (?string $days) {
    $loan = Loan::factory()->create();

    $this->put(route('manage.loans.update', $loan), ['action' => 'approve', 'duration_days' => $days])
        ->assertSessionHasErrors('duration_days');

    expect($loan->refresh()->status)->toBe('pending');
})->with([null, '5', '30']);

test('action must be approve or reject', function () {
    $loan = Loan::factory()->create();

    $this->put(route('manage.loans.update', $loan), ['action' => 'hapus'])
        ->assertSessionHasErrors('action');
});

test('a loan that was already processed cannot be processed again', function () {
    $loan = Loan::factory()->active()->create();

    $this->put(route('manage.loans.update', $loan), ['action' => 'reject'])
        ->assertSessionHas('error');

    expect($loan->refresh()->status)->toBe('aktif');
});

test('regular members cannot approve loans', function () {
    $this->actingAs(User::factory()->create());
    $loan = Loan::factory()->create();

    $this->put(route('manage.loans.update', $loan), ['action' => 'approve', 'duration_days' => 7])
        ->assertForbidden();

    expect($loan->refresh()->status)->toBe('pending');
});

test('opening the loan list expires overdue loans', function () {
    $loan = Loan::factory()->overdue()->create();

    $this->get(route('manage.loans.index'))->assertOk();

    expect($loan->refresh()->status)->toBe('kadaluarsa');
});

describe('admin override', function () {
    beforeEach(function () {
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    });

    test('admin can open the override form', function () {
        $loan = Loan::factory()->create();

        $this->get(route('admin.loans.override.form', $loan))->assertOk();
    });

    test('petugas cannot use the override feature', function () {
        $this->actingAs($this->petugas);
        $loan = Loan::factory()->create();

        $this->get(route('admin.loans.override.form', $loan))->assertForbidden();
        $this->put(route('admin.loans.override', $loan), ['status' => 'aktif', 'duration_days' => 7, 'reason' => 'Coba coba'])
            ->assertForbidden();
    });

    test('admin can force a pending loan to active', function () {
        $this->freezeSecond();
        $loan = Loan::factory()->create();

        $this->put(route('admin.loans.override', $loan), [
            'status' => 'aktif',
            'duration_days' => 14,
            'reason' => 'Permintaan khusus dosen',
        ])->assertRedirect(route('manage.loans.index'));

        $loan->refresh();
        expect($loan->status)->toBe('aktif')
            ->and($loan->duration_days)->toBe(14)
            ->and($loan->approved_by)->toBe($this->admin->id)
            ->and($loan->expires_at->equalTo(now()->addDays(14)))->toBeTrue();
        $this->assertDatabaseHas('activity_logs', ['activity' => 'override_loan']);
    });

    test('override needs a reason of at least 5 characters', function () {
        $loan = Loan::factory()->create();

        $this->put(route('admin.loans.override', $loan), ['status' => 'ditolak', 'reason' => 'abc'])
            ->assertSessionHasErrors('reason');

        expect($loan->refresh()->status)->toBe('pending');
    });

    test('override rejects an unknown status', function () {
        $loan = Loan::factory()->create();

        $this->put(route('admin.loans.override', $loan), ['status' => 'rusak', 'reason' => 'Alasan cukup'])
            ->assertSessionHasErrors('status');
    });

    test('overriding to rejected clears the approval data', function () {
        $loan = Loan::factory()->active()->create();

        $this->put(route('admin.loans.override', $loan), ['status' => 'ditolak', 'reason' => 'Salah setujui'])
            ->assertRedirect(route('manage.loans.index'));

        $loan->refresh();
        expect($loan->status)->toBe('ditolak')
            ->and($loan->approved_by)->toBeNull()
            ->and($loan->approved_at)->toBeNull()
            ->and($loan->expires_at)->toBeNull();
    });

    test('overriding to expired revokes access immediately', function () {
        $loan = Loan::factory()->active()->create();

        $this->put(route('admin.loans.override', $loan), ['status' => 'kadaluarsa', 'reason' => 'Akses dicabut'])
            ->assertRedirect(route('manage.loans.index'));

        $loan->refresh();
        expect($loan->status)->toBe('kadaluarsa')
            ->and($loan->isReadable())->toBeFalse();
    });

    test('a loan that was never approved cannot be set to expired', function () {
        $loan = Loan::factory()->create();

        $this->put(route('admin.loans.override', $loan), ['status' => 'kadaluarsa', 'reason' => 'Alasan cukup'])
            ->assertSessionHas('error');

        expect($loan->refresh()->status)->toBe('pending');
    });

    test('an active loan cannot get an expiry date in the past', function () {
        $loan = Loan::factory()->create();

        $this->put(route('admin.loans.override', $loan), [
            'status' => 'aktif',
            'duration_days' => 7,
            'expires_at' => now()->subDay()->format('Y-m-d H:i:s'),
            'reason' => 'Alasan cukup',
        ])->assertSessionHas('error');

        expect($loan->refresh()->status)->toBe('pending');
    });

    test('a user cannot end up with two open loans for the same book', function () {
        $loan = Loan::factory()->state(['status' => 'ditolak'])->create();
        Loan::factory()->create(['user_id' => $loan->user_id, 'book_id' => $loan->book_id]);

        $this->put(route('admin.loans.override', $loan), ['status' => 'pending', 'reason' => 'Alasan cukup'])
            ->assertSessionHas('error');

        expect($loan->refresh()->status)->toBe('ditolak');
    });

    test('overriding with identical values reports no change', function () {
        $loan = Loan::factory()->create();

        $this->put(route('admin.loans.override', $loan), ['status' => 'pending', 'reason' => 'Alasan cukup'])
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('activity_logs', ['activity' => 'override_loan']);
    });
});
