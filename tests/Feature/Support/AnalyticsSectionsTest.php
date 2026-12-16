<?php

use App\Exports\AnalyticsSheet;
use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use App\Support\AnalyticsReport;
use App\Support\AnalyticsSections;
use App\Support\LoanAnalytics;

function sectionsFor(bool $admin): array
{
    return AnalyticsSections::from(AnalyticsReport::build(LoanAnalytics::lastDays(30), $admin));
}

test('petugas gets no login and reading sections', function () {
    expect(sectionsFor(false))->toHaveCount(13);
});

test('admin also gets the login and reading sections', function () {
    expect(sectionsFor(true))->toHaveCount(16);
});

test('every row has as many cells as there are headings', function () {
    $book = Book::factory()->create();
    $items = BookItem::factory()->count(2)->for($book)->create();
    Loan::factory()->active()->forItem($items->first())->create();
    Loan::factory()->create(['book_id' => $book->id]);
    Loan::factory()->rejected()->create();

    foreach (sectionsFor(true) as $section) {
        foreach ($section['rows'] as $row) {
            expect($row)->toHaveCount(count($section['headings']));
        }
    }
});

test('the popular books section lists the requested book', function () {
    $book = Book::factory()->create(['title' => 'Belajar Laravel']);
    Loan::factory()->create(['book_id' => $book->id]);

    $section = collect(sectionsFor(false))->firstWhere('title', __('Buku paling banyak diajukan'));

    expect($section['rows'][0][1])->toBe('Belajar Laravel');
});

test('sheet titles are valid for Excel', function () {
    $sheet = new AnalyticsSheet('Buku dengan antrean tetapi stok habis [a/b]', 'x', ['A'], []);

    expect(mb_strlen($sheet->title()))->toBeLessThanOrEqual(31)
        ->and($sheet->title())->not->toMatch('/[\\\\\/?*:\[\]]/');
});
