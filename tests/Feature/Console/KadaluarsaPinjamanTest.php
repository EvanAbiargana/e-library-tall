<?php

use App\Models\Loan;
use Illuminate\Console\Scheduling\Schedule;

test('the command expires only active loans past their deadline', function () {
    $overdue = Loan::factory()->overdue()->create();
    $stillActive = Loan::factory()->active()->create();
    $pending = Loan::factory()->create();

    $this->artisan('loans:expire-overdue')
        ->expectsOutput('1 peminjaman ditandai kadaluarsa.')
        ->assertSuccessful();

    expect($overdue->refresh()->status)->toBe('kadaluarsa')
        ->and($stillActive->refresh()->status)->toBe('aktif')
        ->and($pending->refresh()->status)->toBe('pending');
});

test('the command is scheduled every minute', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command, 'loans:expire-overdue'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *');
});
