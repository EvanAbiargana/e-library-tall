<?php

use App\Models\Book;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');

    $this->member = User::factory()->create();
    $this->actingAs($this->member);
});

test('member can open the reader for an active loan', function () {
    $book = Book::factory()->create(['title' => 'Buku Yang Dibaca']);
    $loan = Loan::factory()->active()->state(['format' => 'digital'])->for($this->member)->for($book)->create();

    $this->get(route('read.show', $loan))
        ->assertOk()
        ->assertSee('Buku Yang Dibaca');

    $this->assertDatabaseHas('activity_logs', [
        'user_id' => $this->member->id,
        'activity' => 'read_book',
        'book_id' => $book->id,
    ]);
});

test('reader redirects when the loan has expired', function () {
    $loan = Loan::factory()->overdue()->for($this->member)->create();

    $this->get(route('read.show', $loan))
        ->assertRedirect(route('my-loans.index'))
        ->assertSessionHas('error');
});

test('reader redirects when the loan is still pending', function () {
    $loan = Loan::factory()->for($this->member)->create();

    $this->get(route('read.show', $loan))->assertRedirect(route('my-loans.index'));
});

test('member cannot read a book from someone else\'s loan', function () {
    $loan = Loan::factory()->active()->create();

    $this->get(route('read.show', $loan))->assertForbidden();
    $this->get(route('read.stream', $loan))->assertForbidden();
});

test('stream returns the pdf with no-cache and nosniff headers', function () {
    $book = Book::factory()->create(['file_path' => 'books/test.pdf']);
    Storage::disk('local')->put('books/test.pdf', '%PDF-1.4 isi palsu');
    $loan = Loan::factory()->active()->state(['format' => 'digital'])->for($this->member)->for($book)->create();

    $response = $this->get(route('read.stream', $loan))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->headers->get('Content-Type'))->toContain('application/pdf');
});

test('stream refuses to be opened directly as a document or iframe', function (string $dest) {
    $book = Book::factory()->create(['file_path' => 'books/test.pdf']);
    Storage::disk('local')->put('books/test.pdf', '%PDF-1.4 isi palsu');
    $loan = Loan::factory()->active()->state(['format' => 'digital'])->for($this->member)->for($book)->create();

    $this->withHeaders(['Sec-Fetch-Dest' => $dest])
        ->get(route('read.stream', $loan))
        ->assertForbidden();
})->with(['document', 'iframe', 'embed', 'object']);

test('stream is forbidden once the loan has expired', function () {
    $loan = Loan::factory()->overdue()->for($this->member)->create();

    $this->get(route('read.stream', $loan))->assertForbidden();
});

test('stream returns 404 when the file is missing from storage', function () {
    $loan = Loan::factory()->active()->state(['format' => 'digital'])->for($this->member)->create();

    $this->get(route('read.stream', $loan))->assertNotFound();
});

test('stream returns an epub with the epub content type', function () {
    $book = Book::factory()->create(['file_path' => 'books/test.epub', 'file_type' => 'epub']);
    Storage::disk('local')->put('books/test.epub', 'PK isi palsu');
    $loan = Loan::factory()->active()->state(['format' => 'digital'])->for($this->member)->for($book)->create();

    $response = $this->get(route('read.stream', $loan))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->headers->get('Content-Type'))->toContain('application/epub+zip');
});

test('reader page for an epub book loads the epub reader instead of the unsupported notice', function () {
    $book = Book::factory()->create(['title' => 'Buku ePub', 'file_path' => 'books/test.epub', 'file_type' => 'epub']);
    $loan = Loan::factory()->active()->state(['format' => 'digital'])->for($this->member)->for($book)->create();

    $this->get(route('read.show', $loan))
        ->assertOk()
        ->assertSee('epub-reader', false)
        ->assertSee(route('read.stream', $loan), false)
        ->assertDontSee('belum didukung');
});

test('reader page for a pdf book does not load the epub reader', function () {
    $loan = Loan::factory()->active()->state(['format' => 'digital'])->for($this->member)->create();

    $this->get(route('read.show', $loan))
        ->assertOk()
        ->assertDontSee('epub-reader', false);
});
