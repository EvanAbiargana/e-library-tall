<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\User;
use App\Notifications\LoanReminder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Notification;

function reminderLoan(User $user, array $attributes = [], string $state = 'active'): Loan
{
    $item = BookItem::factory()->for(Book::factory())->create();

    return Loan::factory()->{$state}()->handedOver(now()->subDays(3))->forItem($item)->for($user)->create($attributes);
}

beforeEach(function () {
    Notification::fake();
    config(['library.fine.late_per_day' => 1000]);
});

test('a physical loan due within a day gets a due soon reminder', function () {
    $user = User::factory()->create();
    $loan = reminderLoan($user, ['expires_at' => now()->addHours(10)]);

    $this->artisan('loans:send-reminders')->assertSuccessful();

    Notification::assertSentTo($user, LoanReminder::class, fn (LoanReminder $n) => $n->kind === 'due_soon'
        && $n->loanId === $loan->id
        && $n->daysLate === 0);
    expect($loan->refresh()->last_reminded_at)->not->toBeNull();
});

test('an overdue loan gets an overdue reminder with the days late and the fine so far', function () {
    $this->freezeSecond();
    $user = User::factory()->create();
    reminderLoan($user, [], 'overdue');

    $this->artisan('loans:send-reminders')->assertSuccessful();

    Notification::assertSentTo($user, LoanReminder::class, fn (LoanReminder $n) => $n->kind === 'overdue'
        && $n->daysLate === 1
        && $n->fine === 1000);
});

test('loans that are not due yet, returned, or not handed over are ignored', function () {
    $user = User::factory()->create();
    reminderLoan($user, ['expires_at' => now()->addDays(3)]);
    reminderLoan($user, ['expires_at' => now()->subDay(), 'returned_at' => now()->subHour(), 'status' => 'kadaluarsa']);
    Loan::factory()->overdue()->forItem(BookItem::factory()->for(Book::factory())->create())->for($user)->create();

    $this->artisan('loans:send-reminders')->assertSuccessful();

    Notification::assertNothingSent();
});

test('a loan is reminded at most once a day', function () {
    $user = User::factory()->create();
    reminderLoan($user, ['expires_at' => now()->subDay(), 'last_reminded_at' => now()->startOfDay()->addHour()]);

    $this->artisan('loans:send-reminders')->assertSuccessful();

    Notification::assertNothingSent();
});

test('a loan reminded yesterday is reminded again today', function () {
    $user = User::factory()->create();
    reminderLoan($user, ['expires_at' => now()->subDays(2), 'last_reminded_at' => now()->subDay()]);

    $this->artisan('loans:send-reminders')->assertSuccessful();

    Notification::assertSentToTimes($user, LoanReminder::class, 1);
});

test('inactive or deleted members are skipped', function () {
    $inactive = User::factory()->create(['is_active' => false]);
    $deleted = User::factory()->create();
    reminderLoan($inactive, ['expires_at' => now()->subDay()]);
    reminderLoan($deleted, ['expires_at' => now()->subDay()]);
    $deleted->delete();

    $this->artisan('loans:send-reminders')->assertSuccessful();

    Notification::assertNothingSent();
});

test('dry run counts reminders without sending or marking them', function () {
    $user = User::factory()->create();
    $loan = reminderLoan($user, ['expires_at' => now()->subDay()]);

    $this->artisan('loans:send-reminders', ['--dry-run' => true])
        ->expectsOutputToContain('[dry-run]')
        ->assertSuccessful();

    Notification::assertNothingSent();
    expect($loan->refresh()->last_reminded_at)->toBeNull();
});

test('the reminder command is scheduled daily', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains($e->command, 'loans:send-reminders'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 8 * * *');
});
