<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\User;

function opnameItem(array $attributes = []): BookItem
{
    return BookItem::factory()->for(Book::factory()->create())->create($attributes);
}

function startOpname(array $data = [])
{
    return test()->post(route('manage.opname.store'), $data);
}

beforeEach(function () {
    $this->petugas = User::factory()->petugas()->create();
    $this->actingAs($this->petugas);
});

test('only staff can use stock opname', function () {
    $this->actingAs(User::factory()->create())->get(route('manage.opname.index'))->assertForbidden();
});

test('starting an opname records every copy that should be on the shelf', function () {
    $available = opnameItem();
    $damaged = opnameItem(['status' => 'rusak']);
    opnameItem(['status' => 'hilang']);
    opnameItem()->delete();

    startOpname(['title' => 'Opname Akhir Tahun'])->assertRedirect();

    $opname = StockOpname::firstOrFail();

    expect($opname->title)->toBe('Opname Akhir Tahun')
        ->and($opname->isRunning())->toBeTrue()
        ->and($opname->started_by)->toBe($this->petugas->id)
        ->and($opname->items()->pluck('book_item_id')->sort()->values()->all())
        ->toBe(collect([$available->id, $damaged->id])->sort()->values()->all());
});

test('an opname can be limited to one location', function () {
    $a = opnameItem(['location' => 'Rak A']);
    opnameItem(['location' => 'Rak B']);

    startOpname(['location' => 'Rak A']);

    expect(StockOpname::firstOrFail()->items()->pluck('book_item_id')->all())->toBe([$a->id]);
});

test('an opname with nothing to count is not created', function () {
    startOpname()->assertSessionHas('error');

    expect(StockOpname::count())->toBe(0);
});

test('only one opname can run at a time', function () {
    opnameItem();
    startOpname();
    startOpname()->assertSessionHas('error');

    expect(StockOpname::count())->toBe(1);
});

test('scanning a code marks the copy as found, ignoring letter case', function () {
    $item = opnameItem(['code' => 'BK-90001-01']);
    startOpname();
    $opname = StockOpname::firstOrFail();

    $this->post(route('manage.opname.scan', $opname), ['code' => ' bk-90001-01 '])->assertSessionHas('success');

    $row = StockOpnameItem::where('book_item_id', $item->id)->firstOrFail();

    expect($row->scanned_at)->not->toBeNull()
        ->and($row->scanned_by)->toBe($this->petugas->id)
        ->and($opname->counts())->toMatchArray(['expected' => 1, 'found' => 1, 'missing' => 0]);
});

test('scanning the same copy twice does not count it twice', function () {
    opnameItem(['code' => 'BK-90002-01']);
    startOpname();
    $opname = StockOpname::firstOrFail();

    $this->post(route('manage.opname.scan', $opname), ['code' => 'BK-90002-01']);
    $this->post(route('manage.opname.scan', $opname), ['code' => 'BK-90002-01'])->assertSessionHas('error');

    expect($opname->counts()['found'])->toBe(1);
});

test('an unknown code is rejected', function () {
    opnameItem();
    startOpname();

    $this->post(route('manage.opname.scan', StockOpname::firstOrFail()), ['code' => 'TIDAK-ADA'])->assertSessionHas('error');
});

test('a copy outside the list is recorded as unexpected', function () {
    opnameItem(['location' => 'Rak A']);
    $other = opnameItem(['location' => 'Rak B', 'code' => 'BK-90003-01']);
    startOpname(['location' => 'Rak A']);
    $opname = StockOpname::firstOrFail();

    $this->post(route('manage.opname.scan', $opname), ['code' => 'BK-90003-01'])->assertSessionHas('success');

    $row = StockOpnameItem::where('book_item_id', $other->id)->firstOrFail();

    expect($row->expected)->toBeFalse()
        ->and($opname->counts()['unexpected'])->toBe(1)
        ->and($opname->counts()['found'])->toBe(0);
});

test('a copy that is on loan and not scanned counts as on loan, not missing', function () {
    $onLoan = opnameItem();
    $onShelf = opnameItem();
    $gone = opnameItem();
    Loan::factory()->active()->handedOver()->forItem($onLoan)->create();
    startOpname();
    $opname = StockOpname::firstOrFail();

    $this->post(route('manage.opname.scan', $opname), ['code' => $onShelf->code]);

    expect($opname->counts())->toMatchArray(['expected' => 3, 'found' => 1, 'on_loan' => 1, 'missing' => 1])
        ->and($opname->rowsFor('missing')->pluck('book_item_id')->all())->toBe([$gone->id]);
});

test('finishing freezes the result and leaves unfound copies untouched by default', function () {
    $found = opnameItem();
    $gone = opnameItem();
    startOpname();
    $opname = StockOpname::firstOrFail();
    $this->post(route('manage.opname.scan', $opname), ['code' => $found->code]);

    $this->post(route('manage.opname.finish', $opname))->assertRedirect(route('manage.opname.show', $opname));

    $opname->refresh();

    expect($opname->isRunning())->toBeFalse()
        ->and($opname->finished_by)->toBe($this->petugas->id)
        ->and($opname->counts())->toMatchArray(['found' => 1, 'missing' => 1])
        ->and($gone->refresh()->status)->toBe('tersedia');

    // Setelah selesai, hasilnya tidak berubah walau eksemplar dipinjam belakangan
    Loan::factory()->active()->handedOver()->forItem($gone)->create();

    expect($opname->counts()['missing'])->toBe(1);
});

test('finishing can mark unfound copies as lost but never those on loan', function () {
    $found = opnameItem();
    $gone = opnameItem();
    $onLoan = opnameItem();
    Loan::factory()->active()->handedOver()->forItem($onLoan)->create();
    startOpname();
    $opname = StockOpname::firstOrFail();
    $this->post(route('manage.opname.scan', $opname), ['code' => $found->code]);

    $this->post(route('manage.opname.finish', $opname), ['mark_missing' => 1]);

    expect($gone->refresh()->status)->toBe('hilang')
        ->and($onLoan->refresh()->status)->toBe('tersedia')
        ->and($found->refresh()->status)->toBe('tersedia')
        ->and($gone->logs()->where('event', 'opname')->exists())->toBeTrue();
});

test('a finished opname cannot be scanned or finished again', function () {
    $item = opnameItem();
    startOpname();
    $opname = StockOpname::firstOrFail();
    $this->post(route('manage.opname.finish', $opname));

    $this->post(route('manage.opname.scan', $opname), ['code' => $item->code])->assertSessionHas('error');
    $this->post(route('manage.opname.finish', $opname))->assertSessionHas('error');

    expect(StockOpnameItem::whereNotNull('scanned_at')->count())->toBe(0);
});

test('the pages render for a running and a finished opname', function () {
    $item = opnameItem(['code' => 'BK-90004-01']);
    startOpname();
    $opname = StockOpname::firstOrFail();

    $this->get(route('manage.opname.index'))->assertOk()->assertSee($opname->title);
    $this->get(route('manage.opname.show', $opname))->assertOk()->assertSee('BK-90004-01');

    $this->post(route('manage.opname.finish', $opname));

    $this->get(route('manage.opname.show', ['opname' => $opname, 'filter' => 'missing']))->assertOk()->assertSee('BK-90004-01');
    $this->get(route('manage.opname.show', ['opname' => $opname, 'filter' => 'sembarang']))->assertOk();
});
