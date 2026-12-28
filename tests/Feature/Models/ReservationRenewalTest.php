<?php

use App\Models\Book;
use App\Models\Loan;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\ReservationAvailable;
use Illuminate\Support\Facades\Notification;

test('antrean mendapat giliran saat slot kosong dan orang lain tidak bisa menyerobot', function () {
    Notification::fake();
    $book = Book::factory()->create(['type' => 'digital', 'digital_slots' => 1]);
    $loan = Loan::factory()->active()->create(['book_id' => $book->id]);
    [$first, $other] = User::factory()->count(2)->create();
    $payload = ['book_id' => $book->id, 'format' => 'digital'];

    $this->actingAs($first)->post(route('reservations.store'), $payload)->assertSessionHas('success');
    $loan->update(['status' => 'kadaluarsa']);
    Reservation::sync();
    Notification::assertSentTo($first, ReservationAvailable::class);

    $this->actingAs($other)->post(route('my-loans.store'), $payload)->assertSessionHas('error');
    $this->actingAs($first)->post(route('my-loans.store'), $payload)->assertSessionHas('success');
    expect(Reservation::count())->toBe(0);
});

test('perpanjangan hanya sekali', function () {
    $book = Book::factory()->create(['type' => 'digital']);
    $loan = Loan::factory()->active()->create(['book_id' => $book->id, 'duration_days' => 7]);
    $end = $loan->expires_at->copy();

    $this->actingAs($loan->user)->post(route('my-loans.renew', $loan))->assertSessionHas('success');
    $this->actingAs($loan->user)->post(route('my-loans.renew', $loan))->assertSessionHas('error');

    expect($loan->refresh()->expires_at->toDateString())->toBe($end->addDays(7)->toDateString());
});

test('pinjaman tidak bisa diperpanjang kalau ada antrean', function () {
    $book = Book::factory()->create(['type' => 'digital']);
    $loan = Loan::factory()->active()->create(['book_id' => $book->id]);
    Reservation::create(['user_id' => User::factory()->create()->id, 'book_id' => $book->id, 'format' => 'digital']);

    expect($loan->canRenew())->toBeFalse();
});
