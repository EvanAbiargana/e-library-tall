<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;

test('home page shows how many copies are available', function () {
    $book = Book::factory()->create();
    $items = BookItem::factory()->count(3)->for($book)->create();
    Loan::factory()->active()->forItem($items->first())->create();

    $this->get(route('home'))->assertSee('2 of 3 available');
});

test('home page says when a book has no copies yet', function () {
    Book::factory()->create();

    $this->get(route('home'))->assertSee('No copies yet');
});

test('home page lists books for guests', function () {
    Book::factory()->create(['title' => 'Belajar Laravel']);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Belajar Laravel');
});

test('home page search filters by title', function () {
    Book::factory()->create(['title' => 'Belajar Laravel']);
    Book::factory()->create(['title' => 'Memasak Nusantara']);

    $this->get(route('home', ['search' => 'Laravel']))
        ->assertOk()
        ->assertSee('Belajar Laravel')
        ->assertDontSee('Memasak Nusantara');
});

test('home page search also matches the author', function () {
    Book::factory()->create(['title' => 'Buku Satu', 'author' => 'Penulis Unik']);
    Book::factory()->create(['title' => 'Buku Dua', 'author' => 'Orang Lain']);

    $this->get(route('home', ['search' => 'Unik']))
        ->assertSee('Buku Satu')
        ->assertDontSee('Buku Dua');
});

test('home page can be filtered by category', function () {
    $sains = Category::factory()->create(['name' => 'Sains', 'slug' => 'sains']);
    $sastra = Category::factory()->create(['name' => 'Sastra', 'slug' => 'sastra']);
    Book::factory()->for($sains)->create(['title' => 'Fisika Dasar']);
    Book::factory()->for($sastra)->create(['title' => 'Puisi Lama']);

    $this->get(route('home', ['category_id' => $sains->id]))
        ->assertSee('Fisika Dasar')
        ->assertDontSee('Puisi Lama');
});

test('locale can be switched and is remembered in a cookie', function (string $locale) {
    $this->from(route('home'))
        ->get(route('locale.switch', $locale))
        ->assertRedirect(route('home'))
        ->assertCookie('locale', $locale);
})->with(['id', 'en', 'zh_CN']);

test('unknown locale returns 404', function () {
    $this->get(route('locale.switch', 'xx'))->assertNotFound();
});

test('locale cookie changes the application language', function () {
    $this->withCookie('locale', 'id')
        ->get(route('login'))
        ->assertSee('lang="id"', false);
});

test('borrow button is shown to a member when a copy is free', function () {
    $book = Book::factory()->create();
    BookItem::factory()->for($book)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertSee('name="book_id"', false);
});

test('borrow button is hidden when a book has no free copy', function () {
    $book = Book::factory()->physicalOnly()->create();
    $item = BookItem::factory()->for($book)->create();
    Loan::factory()->active()->forItem($item)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertSee('0 of 1 available')
        ->assertDontSee('action="'.route('my-loans.store').'"', false)
        ->assertSee(route('reservations.store'));
});
