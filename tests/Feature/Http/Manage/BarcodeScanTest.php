<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\StockOpname;
use App\Models\User;
use Illuminate\Testing\TestResponse;

function scanItem(array $attributes = []): BookItem
{
    return BookItem::factory()->for(Book::factory()->create())->create($attributes);
}

/** Tombol scan harus satu form dengan kolom tujuannya, karena scanner.js mencarinya di sana. */
function scanButton(TestResponse $response, string $field): DOMElement
{
    $previous = libxml_use_internal_errors(true);
    $dom = new DOMDocument;
    $dom->loadHTML($response->assertOk()->getContent());
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $buttons = (new DOMXPath($dom))->query("//form[.//input[@name='$field']]//*[@data-scan='$field']");

    expect($buttons->length)->toBe(1);

    return $buttons->item(0);
}

beforeEach(function () {
    $this->petugas = User::factory()->petugas()->create();
    $this->actingAs($this->petugas);
});

test('walk-in and circulation have a scan button that submits once', function (string $route, string $field) {
    $button = scanButton($this->get(route($route)), $field);

    expect($button->getAttribute('type'))->toBe('button')
        ->and($button->hasAttribute('data-scan-submit'))->toBeTrue()
        ->and($button->hasAttribute('data-scan-continue'))->toBeFalse();
})->with([
    'peminjaman langsung' => ['manage.walk-in.create', 'item_code'],
    'sirkulasi' => ['manage.circulation.index', 'code'],
]);

test('a running opname scans continuously', function () {
    scanItem();
    $this->post(route('manage.opname.store'));

    $button = scanButton($this->get(route('manage.opname.show', StockOpname::firstOrFail())), 'code');

    expect($button->hasAttribute('data-scan-submit'))->toBeTrue()
        ->and($button->hasAttribute('data-scan-continue'))->toBeTrue();
});

test('a finished opname has no scan button', function () {
    scanItem();
    $this->post(route('manage.opname.store'));
    $opname = StockOpname::firstOrFail();
    $this->post(route('manage.opname.finish', $opname));

    $this->get(route('manage.opname.show', $opname))->assertOk()->assertDontSee('data-scan', false);
});

test('the book form scans an ISBN without submitting', function () {
    $this->actingAs(User::factory()->admin()->create());
    $book = Book::factory()->create();

    foreach ([route('admin.books.create'), route('admin.books.edit', $book)] as $url) {
        $button = scanButton($this->get($url), 'isbn');

        expect($button->hasAttribute('data-scan-submit'))->toBeFalse();
    }
});

test('a plain EAN-13 from the camera is accepted as an ISBN', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->post(route('admin.books.store'), ['isbn' => '9783161484100'])
        ->assertSessionDoesntHaveErrors('isbn');
});

test('circulation finds the copy from a scanned code', function () {
    $item = scanItem(['code' => 'BK-90010-01']);

    $this->get(route('manage.circulation.index', ['code' => ' bk-90010-01 ']))
        ->assertOk()
        ->assertViewHas('code', $item->code)
        ->assertSee($item->book->title);
});

test('members cannot open the scan pages', function (string $route) {
    $this->actingAs(User::factory()->create())->get(route($route))->assertForbidden();
})->with(['manage.walk-in.create', 'manage.circulation.index', 'admin.books.create']);
