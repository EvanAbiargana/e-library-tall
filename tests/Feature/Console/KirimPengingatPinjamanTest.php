<?php

use App\Models\User;
use App\Notifications\LoanReminder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

function reminderFor(string $kind = 'overdue'): LoanReminder
{
    return new LoanReminder(
        loanId: 1,
        kind: $kind,
        bookTitle: 'Pemrograman Laravel',
        dueAt: now()->subDays(2)->toIso8601String(),
        daysLate: 2,
        fine: 2000,
    );
}

function storeReminder(User $user, array $data = [], bool $read = false): string
{
    $id = Str::uuid()->toString();

    $user->notifications()->create([
        'id' => $id,
        'type' => LoanReminder::class,
        'data' => $data + reminderFor()->toArray($user),
        'read_at' => $read ? now() : null,
    ]);

    return $id;
}

test('the reminder goes out by database and mail', function () {
    expect(reminderFor()->via(new User))->toBe(['database', 'mail']);
});

test('the overdue mail names the book, the delay and the fine', function () {
    $user = User::factory()->create(['name' => 'Budi']);
    $mail = reminderFor('overdue')->toMail($user);

    expect($mail->subject)->toBe(__('Buku terlambat dikembalikan'))
        ->and(implode(' ', $mail->introLines))->toContain('Pemrograman Laravel')->toContain('2')->toContain('Rp 2.000')
        ->and($mail->actionUrl)->toBe(route('my-loans.index'));
});

test('the due soon mail uses its own subject and no fine', function () {
    $mail = reminderFor('due_soon')->toMail(User::factory()->create());

    expect($mail->subject)->toBe(__('Pengingat jatuh tempo buku'))
        ->and(implode(' ', $mail->introLines))->not->toContain('Rp');
});

test('a reminder is stored for the notifications page', function () {
    Notification::fake();
    $user = User::factory()->create();

    $user->notify(reminderFor());

    Notification::assertSentTo($user, LoanReminder::class);
});

test('the notifications page shows only my own reminders', function () {
    $me = User::factory()->create();
    $other = User::factory()->create();
    storeReminder($me, ['book_title' => 'Buku Milik Saya']);
    storeReminder($other, ['book_title' => 'Buku Orang Lain']);

    $this->actingAs($me)->get(route('notifications.index'))
        ->assertOk()
        ->assertSee('Buku Milik Saya')
        ->assertDontSee('Buku Orang Lain');
});

test('guests cannot open the notifications page', function () {
    $this->get(route('notifications.index'))->assertRedirect(route('login'));
});

test('a reminder can be marked as read', function () {
    $me = User::factory()->create();
    $id = storeReminder($me);

    $this->actingAs($me)->post(route('notifications.read', $id))->assertRedirect();

    expect($me->unreadNotifications()->count())->toBe(0);
});

test('someone else cannot mark my reminder as read', function () {
    $me = User::factory()->create();
    $id = storeReminder($me);

    $this->actingAs(User::factory()->create())->post(route('notifications.read', $id))->assertNotFound();

    expect($me->unreadNotifications()->count())->toBe(1);
});

test('all reminders can be marked as read at once', function () {
    $me = User::factory()->create();
    storeReminder($me);
    storeReminder($me);

    $this->actingAs($me)->post(route('notifications.read-all'))->assertSessionHas('success');

    expect($me->unreadNotifications()->count())->toBe(0);
});

test('the sidebar badge counts unread reminders for members', function () {
    $me = User::factory()->create();
    storeReminder($me);
    storeReminder($me, [], true);

    $this->actingAs($me)->get(route('my-loans.index'))
        ->assertOk()
        ->assertSee(route('notifications.index'), false);
});
