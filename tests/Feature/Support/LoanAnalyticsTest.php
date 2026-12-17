<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Category;
use App\Models\Loan;
use App\Support\LoanAnalytics;
use Carbon\CarbonImmutable;

function insightPeriod(): LoanAnalytics
{
    return new LoanAnalytics(
        CarbonImmutable::parse('2026-03-01')->startOfDay(),
        CarbonImmutable::parse('2026-03-10')->endOfDay(),
    );
}

function insightLoan(string $requestedAt, string $status = 'pending', array $attributes = []): Loan
{
    return Loan::factory()->create(array_merge([
        'status' => $status,
        'requested_at' => $requestedAt,
    ], $attributes));
}

/** Peminjaman yang disetujui N menit setelah diajukan. */
function insightApproved(int $minutes, string $status = 'aktif', array $attributes = []): Loan
{
    $requested = CarbonImmutable::parse('2026-03-03 10:00:00');

    return insightLoan($requested->toDateTimeString(), $status, array_merge([
        'approved_at' => $requested->addMinutes($minutes),
        'duration_days' => 7,
        'expires_at' => $requested->addMinutes($minutes)->addDays(7),
    ], $attributes));
}

/** Eksemplar baru beserta bukunya, supaya peminjaman memakai eksemplar milik bukunya sendiri. */
function insightItemAttributes(): array
{
    $item = BookItem::factory()->create();

    return ['book_id' => $item->book_id, 'book_item_id' => $item->id];
}

// ---------- Pola ----------

test('byCategory() ranks categories by requests and counts approvals', function () {
    $fiction = Category::factory()->create(['name' => 'Fiksi', 'slug' => 'fiksi']);
    $science = Category::factory()->create(['name' => 'Sains', 'slug' => 'sains']);
    $unused = Category::factory()->create(['name' => 'Sejarah', 'slug' => 'sejarah']);
    $fictionBook = Book::factory()->for($fiction)->create();
    $scienceBook = Book::factory()->for($science)->create();
    Book::factory()->for($unused)->create();

    insightLoan('2026-03-02 10:00:00', 'aktif', ['book_id' => $fictionBook->id]);
    insightLoan('2026-03-03 10:00:00', 'ditolak', ['book_id' => $fictionBook->id]);
    insightLoan('2026-03-04 10:00:00', 'pending', ['book_id' => $scienceBook->id]);
    insightLoan('2026-02-01 10:00:00', 'aktif', ['book_id' => $scienceBook->id]); // di luar periode

    $categories = insightPeriod()->byCategory();

    expect($categories->pluck('name')->all())->toBe(['Fiksi', 'Sains'])
        ->and($categories->first()->requests_count)->toBe(2)
        ->and($categories->first()->approved_count)->toBe(1)
        ->and($categories->last()->approved_count)->toBe(0);
});

test('timePatterns() groups requests by weekday and hour', function () {
    // 2 Maret 2026 adalah hari Senin
    insightLoan('2026-03-02 09:15:00');
    insightLoan('2026-03-02 09:50:00');
    insightLoan('2026-03-03 14:00:00');
    insightLoan('2026-03-08 23:30:00'); // Minggu

    $patterns = insightPeriod()->timePatterns();

    expect($patterns['weekdays'])->toHaveCount(7)
        ->and($patterns['hours'])->toHaveCount(24)
        ->and($patterns['weekdays'][1])->toBe(2)
        ->and($patterns['weekdays'][2])->toBe(1)
        ->and($patterns['weekdays'][7])->toBe(1)
        ->and($patterns['hours'][9])->toBe(2)
        ->and($patterns['hours'][14])->toBe(1)
        ->and($patterns['hours'][23])->toBe(1)
        ->and(array_sum($patterns['weekdays']))->toBe(4)
        ->and(array_sum($patterns['hours']))->toBe(4);
});

test('timePatterns() is all zeros for an empty period', function () {
    $patterns = insightPeriod()->timePatterns();

    expect(array_sum($patterns['weekdays']))->toBe(0)
        ->and(array_sum($patterns['hours']))->toBe(0);
});

// ---------- Kualitas layanan ----------

test('service() gives the median and average approval time in minutes', function () {
    insightApproved(60);
    insightApproved(120);
    insightApproved(600);

    $service = insightPeriod()->service();

    expect($service['approval_median_minutes'])->toBe(120)
        ->and($service['approval_average_minutes'])->toBe(260);
});

test('the median of an even number of loans is the middle value', function () {
    insightApproved(60);
    insightApproved(120);

    expect(insightPeriod()->service()['approval_median_minutes'])->toBe(90);
});

test('approval time is null when nothing was approved', function () {
    insightLoan('2026-03-03 10:00:00', 'pending');

    $service = insightPeriod()->service();

    expect($service['approval_median_minutes'])->toBeNull()
        ->and($service['approval_average_minutes'])->toBeNull()
        ->and($service['finished_rate'])->toBeNull()
        ->and($service['durations'])->toBe([]);
});

test('finished_rate is the share of approved loans that already ended', function () {
    insightApproved(60, 'aktif');
    insightApproved(60, 'aktif');
    insightApproved(60, 'kadaluarsa');
    insightLoan('2026-03-04 10:00:00', 'ditolak');

    expect(insightPeriod()->service()['finished_rate'])->toBe(33.3);
});

test('durations counts approved loans per chosen duration', function () {
    insightApproved(60, 'aktif', ['duration_days' => 7]);
    insightApproved(60, 'aktif', ['duration_days' => 7]);
    insightApproved(60, 'kadaluarsa', ['duration_days' => 14]);
    insightLoan('2026-03-04 10:00:00', 'ditolak');

    expect(insightPeriod()->service()['durations'])->toBe([7 => 2, 14 => 1]);
});

test('oldest_pending ignores the period and shows the longest waiting request', function () {
    insightLoan('2026-01-05 08:00:00', 'pending');
    insightLoan('2026-03-05 08:00:00', 'pending');
    insightLoan('2025-12-01 08:00:00', 'aktif');

    $oldest = insightPeriod()->service()['oldest_pending'];

    expect($oldest->toDateString())->toBe('2026-01-05');
});

test('oldest_pending is null without waiting requests', function () {
    expect(insightPeriod()->service()['oldest_pending'])->toBeNull();
});

// ---------- Pemakaian eksemplar ----------

test('stock() counts usable, free and borrowed copies right now', function () {
    $book = Book::factory()->create();
    $items = $book->addItems(4);
    $items[3]->update(['status' => 'rusak']);
    Loan::factory()->active()->forItem($items[0])->create();

    $stock = insightPeriod()->stock();

    expect($stock['usable'])->toBe(3)
        ->and($stock['on_loan'])->toBe(1)
        ->and($stock['free'])->toBe(2)
        ->and($stock['in_use_rate'])->toBe(33.3);
});

test('stock() has no rates without any usable copy', function () {
    $stock = insightPeriod()->stock();

    expect($stock['usable'])->toBe(0)
        ->and($stock['in_use_rate'])->toBeNull()
        ->and($stock['period_utilization'])->toBeNull();
});

test('period utilization is the share of copy-time that was borrowed', function () {
    BookItem::factory()->create();

    // 5 hari dari 10 hari pada satu-satunya eksemplar
    insightLoan('2026-02-28 10:00:00', 'kadaluarsa', [
        'approved_at' => '2026-03-01 00:00:00',
        'expires_at' => '2026-03-06 00:00:00',
    ]);

    expect(insightPeriod()->stock()['period_utilization'])->toBe(50.0);
});

test('period utilization only counts the part inside the period', function () {
    BookItem::factory()->create();

    // dipinjam 25 Feb sampai 3 Maret: hanya 1 sampai 3 Maret (2 hari) yang masuk
    insightLoan('2026-02-24 10:00:00', 'kadaluarsa', [
        'approved_at' => '2026-02-25 00:00:00',
        'expires_at' => '2026-03-03 00:00:00',
    ]);

    expect(insightPeriod()->stock()['period_utilization'])->toBe(20.0);
});

test('period utilization never goes above 100', function () {
    BookItem::factory()->create();

    foreach ([1, 2] as $ignored) {
        insightLoan('2026-02-20 10:00:00', 'kadaluarsa', [
            'approved_at' => '2026-02-20 00:00:00',
            'expires_at' => '2026-03-20 00:00:00',
        ]);
    }

    expect(insightPeriod()->stock()['period_utilization'])->toBe(100.0);
});

test('waitingForStock() lists books with a queue and no free copy', function () {
    $full = Book::factory()->create(['title' => 'Buku Penuh']);
    $item = $full->addItems(1)->first();
    Loan::factory()->active()->forItem($item)->create();
    Loan::factory()->create(['book_id' => $full->id]);
    Loan::factory()->create(['book_id' => $full->id]);

    $free = Book::factory()->create(['title' => 'Buku Masih Ada']);
    $free->addItems(1);
    Loan::factory()->create(['book_id' => $free->id]);

    $noQueue = Book::factory()->create(['title' => 'Buku Tanpa Antrean']);
    $noQueue->addItems(1);

    $waiting = insightPeriod()->waitingForStock();

    expect($waiting->pluck('title')->all())->toBe(['Buku Penuh'])
        ->and($waiting->first()->pending_count)->toBe(2);
});

// ---------- Format ----------

test('formatMinutes() writes short readable durations', function (?int $minutes, string $expected) {
    expect(LoanAnalytics::formatMinutes($minutes))->toBe($expected);
})->with([
    [null, '—'],
    [0, '0 mnt'],
    [5, '5 mnt'],
    [65, '1 jam 5 mnt'],
    [120, '2 jam'],
    [1500, '1 hari 1 jam'],
    [2880, '2 hari'],
]);

test('summary() counts real loans separately from approved requests', function () {
    // Disetujui dan sudah diserahkan: peminjaman sungguhan
    insightLoan('2026-03-02 10:00:00', 'aktif', [
        'approved_at' => '2026-03-02 11:00:00', 'handed_over_at' => '2026-03-03 09:00:00',
    ] + insightItemAttributes());
    // Buku digital yang disetujui: langsung dihitung
    insightLoan('2026-03-04 10:00:00', 'aktif', ['approved_at' => '2026-03-04 10:30:00']);
    // Disetujui tetapi buku fisiknya belum diambil: disetujui, belum terlaksana
    insightLoan('2026-03-05 10:00:00', 'aktif', [
        'approved_at' => '2026-03-05 11:00:00',
    ] + insightItemAttributes());
    insightLoan('2026-03-06 10:00:00', 'ditolak');

    $summary = insightPeriod()->summary();

    expect($summary['total'])->toBe(4)
        ->and($summary['approved'])->toBe(3)
        ->and($summary['borrowed'])->toBe(2);
});

test('itemConditions counts copies per condition and per status', function () {
    BookItem::factory()->count(2)->create(['condition' => 'baru']);
    BookItem::factory()->create(['condition' => 'baik']);
    BookItem::factory()->create(['condition' => 'rusak_ringan', 'status' => 'rusak']);
    BookItem::factory()->create(['condition' => 'rusak_berat', 'status' => 'hilang']);

    $result = insightPeriod()->itemConditions();

    expect($result['total'])->toBe(5)
        ->and($result['conditions']['baru']['count'])->toBe(2)
        ->and($result['conditions']['baik']['count'])->toBe(1)
        ->and($result['conditions']['rusak_ringan']['count'])->toBe(1)
        ->and($result['conditions']['rusak_berat']['count'])->toBe(1)
        ->and($result['statuses']['tersedia']['count'])->toBe(3)
        ->and($result['statuses']['rusak']['count'])->toBe(1)
        ->and($result['statuses']['hilang']['count'])->toBe(1)
        ->and($result['attention'])->toBe(2);
});

test('itemConditions gives each share as a percentage of all copies', function () {
    BookItem::factory()->count(3)->create(['condition' => 'baik']);
    BookItem::factory()->create(['condition' => 'rusak_berat']);

    $result = insightPeriod()->itemConditions();

    expect($result['conditions']['baik']['percent'])->toBe(75.0)
        ->and($result['conditions']['rusak_berat']['percent'])->toBe(25.0)
        ->and($result['conditions']['baru']['percent'])->toBe(0.0);
});

test('itemConditions ignores deleted copies and copies of deleted books', function () {
    BookItem::factory()->create(['condition' => 'baik']);
    BookItem::factory()->create(['condition' => 'rusak_berat'])->delete();
    BookItem::factory()->create(['condition' => 'rusak_ringan'])->book->delete();

    $result = insightPeriod()->itemConditions();

    expect($result['total'])->toBe(1)
        ->and($result['attention'])->toBe(0);
});

test('itemConditions has zero counts and no percentages when there are no copies', function () {
    $result = insightPeriod()->itemConditions();

    expect($result['total'])->toBe(0)
        ->and($result['conditions']['baik'])->toBe(['count' => 0, 'percent' => null])
        ->and($result['statuses']['tersedia'])->toBe(['count' => 0, 'percent' => null])
        ->and($result['attention'])->toBe(0);
});
