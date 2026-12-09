<?php

use App\Models\Book;
use App\Models\Category;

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
