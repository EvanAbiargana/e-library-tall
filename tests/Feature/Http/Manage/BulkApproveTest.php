<?php

use App\Livewire\Loans\Toolbar;
use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\User;
use Livewire\Livewire;

test('bulk approve gives each loan its own copy and leaves the rest pending', function () {
    $book = Book::factory()->create();
    BookItem::factory()->count(2)->for($book)->create();
    $loans = Loan::factory()->count(3)->create(['book_id' => $book->id]);

    Livewire::actingAs(User::factory()->petugas()->create())
        ->test(Toolbar::class)
        ->call('setSelected', $loans->pluck('id')->all())
        ->call('bulkApprove');

    $loans->each->refresh();

    expect($loans->where('status', 'aktif'))->toHaveCount(2)
        ->and($loans->where('status', 'pending'))->toHaveCount(1)
        ->and($loans->where('status', 'aktif')->pluck('book_item_id')->unique())->toHaveCount(2);
});
