<?php

use App\Exports\LoansExport;
use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->petugas()->create());
});

test('report page can be opened', function () {
    $this->get(route('manage.reports.index'))->assertOk();
});

test('print view shows all loans when there is no filter', function () {
    Loan::factory()->for(Book::factory()->create(['title' => 'Buku Pending']))->create();
    Loan::factory()->active()->for(Book::factory()->create(['title' => 'Buku Aktif']))->create();

    $this->get(route('manage.reports.print'))
        ->assertOk()
        ->assertSee('Buku Pending')
        ->assertSee('Buku Aktif');

    $this->assertDatabaseHas('activity_logs', ['activity' => 'print_report']);
});

test('print view respects the status filter', function () {
    Loan::factory()->for(Book::factory()->create(['title' => 'Buku Pending']))->create();
    Loan::factory()->active()->for(Book::factory()->create(['title' => 'Buku Aktif']))->create();

    $this->get(route('manage.reports.print', ['status' => 'pending']))
        ->assertSee('Buku Pending')
        ->assertDontSee('Buku Aktif');
});

test('print view respects the date range', function () {
    Loan::factory()->for(Book::factory()->create(['title' => 'Buku Januari']))->create(['requested_at' => '2026-01-10 10:00:00']);
    Loan::factory()->for(Book::factory()->create(['title' => 'Buku Maret']))->create(['requested_at' => '2026-03-10 10:00:00']);

    $this->get(route('manage.reports.print', ['from' => '2026-03-01', 'to' => '2026-03-31']))
        ->assertSee('Buku Maret')
        ->assertDontSee('Buku Januari');
});

test('report filters are validated', function (array $query, string $field) {
    $this->get(route('manage.reports.print', $query))->assertSessionHasErrors($field);
})->with([
    'unknown status' => [['status' => 'rusak'], 'status'],
    'invalid date' => [['from' => 'bukan-tanggal'], 'from'],
    'end before start' => [['from' => '2026-03-10', 'to' => '2026-03-01'], 'to'],
]);

test('report can be downloaded as excel', function () {
    Loan::factory()->count(2)->create();

    $response = $this->get(route('manage.reports.excel'))->assertOk();

    expect($response->headers->get('content-disposition'))->toContain('.xlsx');
    $this->assertDatabaseHas('activity_logs', ['activity' => 'export_excel']);
});

test('report can be downloaded as pdf', function () {
    Loan::factory()->count(2)->create();

    $response = $this->get(route('manage.reports.pdf'))->assertOk();

    expect($response->headers->get('content-type'))->toContain('application/pdf')
        ->and($response->headers->get('content-disposition'))->toContain('.pdf');
    $this->assertDatabaseHas('activity_logs', ['activity' => 'export_pdf']);
});

test('regular members cannot open reports', function (string $route) {
    $this->actingAs(User::factory()->create())
        ->get(route($route))
        ->assertForbidden();
})->with(['manage.reports.index', 'manage.reports.print', 'manage.reports.excel', 'manage.reports.pdf']);

test('print view shows the item code of a loan', function () {
    $item = BookItem::factory()->create(['code' => 'BK-00007-02']);
    Loan::factory()->active()->forItem($item)->create();

    $this->get(route('manage.reports.print'))->assertSee('BK-00007-02');
});

test('print view keeps the item code of an expired loan', function () {
    $item = BookItem::factory()->create(['code' => 'BK-00009-01']);
    Loan::factory()->expired()->forItem($item)->create();

    $this->get(route('manage.reports.print'))->assertSee('BK-00009-01');
});

test('print view still works for loans that have no item yet', function () {
    Loan::factory()->create();

    $this->get(route('manage.reports.print'))->assertOk();
});

test('pdf report can be built with item codes', function () {
    $item = BookItem::factory()->create();
    Loan::factory()->active()->forItem($item)->create();

    $this->get(route('manage.reports.pdf'))->assertOk();
});

test('excel export has the item code in the right column', function () {
    $item = BookItem::factory()->create(['code' => 'BK-00001-01']);
    Loan::factory()->active()->forItem($item)->create();

    $export = new LoansExport;
    $row = $export->map($export->query()->first());

    expect($row[4])->toBe('BK-00001-01')
        ->and(count($export->headings()))->toBe(count($row));
});

test('pdf view has the item code column', function () {
    $item = BookItem::factory()->create(['code' => 'BK-00003-01']);
    Loan::factory()->active()->forItem($item)->create();
    $loans = Loan::with(['user', 'book', 'bookItem', 'approver'])->get();

    $html = view('manage.reports.pdf', [
        'loans' => $loans,
        'periode' => 'x',
        'statusLabel' => 'x',
        'summary' => $loans->countBy('status'),
        'printedBy' => 'Petugas',
        'printedAt' => now(),
    ])->render();

    expect($html)->toContain('BK-00003-01');
});

function reportFineLoan(array $attributes = []): Loan
{
    $item = BookItem::factory()->for(Book::factory())->create();

    return Loan::factory()->returned()->forItem($item)->create($attributes + [
        'fine_late' => 3000,
        'fine_damage' => 5000,
    ]);
}

test('print view shows the fine of each loan and the fine totals', function () {
    reportFineLoan();
    reportFineLoan(['fine_late' => 2000, 'fine_damage' => 0, 'fine_paid_at' => now()]);

    $this->get(route('manage.reports.print'))
        ->assertOk()
        ->assertSee('Rp 8.000')
        ->assertSee('Rp 2.000')
        ->assertSee(__('Total denda').': ', false)
        ->assertSee('Rp 10.000')
        ->assertSee(__('Lunas'))
        ->assertSee(__('Belum lunas'));
});

test('a loan without a fine shows a dash and adds nothing to the total', function () {
    Loan::factory()->active()->create();

    $this->get(route('manage.reports.print'))
        ->assertOk()
        ->assertSee('Rp 0');
});

test('pdf view shows the fine column and totals', function () {
    reportFineLoan();
    $loans = Loan::with(['user', 'book', 'bookItem', 'approver'])->get();

    $html = view('manage.reports.pdf', [
        'loans' => $loans,
        'periode' => 'x',
        'statusLabel' => 'x',
        'summary' => $loans->countBy('status'),
        'printedBy' => 'Petugas',
        'printedAt' => now(),
    ])->render();

    expect($html)->toContain('Rp 8.000')
        ->toContain(__('Total denda'))
        ->toContain(__('Belum lunas'));
});

test('pdf report with fines can be downloaded', function () {
    reportFineLoan();

    $this->get(route('manage.reports.pdf'))->assertOk();
});

test('excel export has the fine amount and status in the last two columns', function () {
    reportFineLoan();
    reportFineLoan(['fine_paid_at' => now()]);
    Loan::factory()->active()->create();

    $export = new LoansExport;
    $rows = $export->query()->get()->map(fn ($loan) => $export->map($loan));

    expect(count($export->headings()))->toBe(count($rows->first()))
        ->and($rows->pluck(10)->all())->toContain(8000, 0)
        ->and($rows->pluck(11)->all())->toContain(__('Belum lunas'), __('Lunas'), '-');
});

test('excel export is downloadable when loans have fines', function () {
    reportFineLoan();

    $this->get(route('manage.reports.excel'))->assertOk();
});

test('the report table has a fine column', function () {
    reportFineLoan();

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->getJson(route('manage.reports.index'))
        ->assertOk()
        ->assertSee('Rp 8.000', false)
        ->assertSee(__('Belum lunas'), false);
});
