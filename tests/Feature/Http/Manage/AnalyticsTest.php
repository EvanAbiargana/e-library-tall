<?php

use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\BookItem;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use App\Support\LoanAnalytics;

function openAnalytics(array $query = [], string $role = 'petugas')
{
    test()->actingAs(User::factory()->create(['role' => $role]));

    return test()->get(route('manage.analytics.index', $query));
}

test('guests are sent to the login page', function () {
    $this->get(route('manage.analytics.index'))->assertRedirect(route('login'));
});

test('regular members cannot open the analytics page', function () {
    openAnalytics(role: 'user')->assertForbidden();
});

test('petugas and admin can open the analytics page', function (string $role) {
    openAnalytics(role: $role)->assertOk()->assertSee(__('Analitik Peminjaman'));
})->with(['petugas', 'admin']);

test('the default period is the last 30 days', function () {
    openAnalytics()->assertViewHas('analytics', fn (LoanAnalytics $a) => $a->days() === 30);
});

test('preset periods give the matching number of days', function (string $period, int $days) {
    openAnalytics(['period' => $period])
        ->assertOk()
        ->assertViewHas('analytics', fn (LoanAnalytics $a) => $a->days() === $days);
})->with([['7', 7], ['30', 30], ['90', 90]]);

test('a custom range is used as given', function () {
    openAnalytics(['period' => 'custom', 'from' => '2026-03-01', 'to' => '2026-03-15'])
        ->assertOk()
        ->assertViewHas('analytics', fn (LoanAnalytics $a) => $a->days() === 15
            && $a->from->toDateString() === '2026-03-01'
            && $a->to->toDateString() === '2026-03-15');
});

test('a custom range of exactly 366 days is allowed', function () {
    openAnalytics(['period' => 'custom', 'from' => '2025-12-11', 'to' => '2026-12-11'])
        ->assertOk()
        ->assertSessionHasNoErrors();
});

test('the period filter is validated', function (array $query, string $field) {
    openAnalytics($query)->assertSessionHasErrors($field);
})->with([
    'unknown period' => [['period' => '365'], 'period'],
    'custom without dates' => [['period' => 'custom'], 'from'],
    'custom without end date' => [['period' => 'custom', 'from' => '2026-03-01'], 'to'],
    'end before start' => [['period' => 'custom', 'from' => '2026-03-10', 'to' => '2026-03-01'], 'to'],
    'range too long' => [['period' => 'custom', 'from' => '2025-01-01', 'to' => '2026-12-11'], 'to'],
    'not a date' => [['period' => 'custom', 'from' => 'kemarin', 'to' => '2026-03-01'], 'from'],
]);

test('the summary only counts loans inside the chosen period', function () {
    Loan::factory()->count(2)->create(['requested_at' => now()]);
    Loan::factory()->create(['status' => 'ditolak', 'requested_at' => now()->subDays(2)]);
    Loan::factory()->create(['requested_at' => now()->subDays(100)]);

    openAnalytics()->assertViewHas('summary', fn (array $s) => $s['total'] === 3 && $s['rejected'] === 1);
});

test('the change against the previous period is calculated', function () {
    Loan::factory()->count(3)->create(['requested_at' => now()->subDays(2)]);
    Loan::factory()->count(2)->create(['requested_at' => now()->subDays(40)]);

    openAnalytics()
        ->assertViewHas('previous', 2)
        ->assertViewHas('change', 50.0);
});

test('the change is empty when the previous period had no loans', function () {
    Loan::factory()->create(['requested_at' => now()]);

    openAnalytics()->assertViewHas('previous', 0)->assertViewHas('change', null);
});

test('the trend has one entry for every day of the period', function () {
    openAnalytics(['period' => '7'])
        ->assertViewHas('trend', fn ($trend) => $trend->count() === 7);
});

test('popular books are listed on the page', function () {
    $book = Book::factory()->create(['title' => 'Buku Sangat Populer']);
    Loan::factory()->count(2)->create(['book_id' => $book->id, 'requested_at' => now()]);

    openAnalytics()->assertSee('Buku Sangat Populer');
});

test('an empty period still renders the page', function () {
    openAnalytics()
        ->assertOk()
        ->assertSee(__('Belum ada pengajuan pada periode ini.'));
});

test('opening the page does not run the expire query, the scheduled command does', function () {
    $loan = Loan::factory()->overdue()->create();

    openAnalytics()->assertOk();
    expect($loan->refresh()->status)->toBe('aktif');

    $this->artisan('loans:expire-overdue')->assertSuccessful();
    expect($loan->refresh()->status)->toBe('kadaluarsa');
});

test('the page shows the pattern, service and stock sections', function () {
    openAnalytics()
        ->assertOk()
        ->assertSee(__('Pola peminjaman'))
        ->assertSee(__('Kualitas layanan'))
        ->assertSee(__('Pemakaian eksemplar'));
});

test('the page shows the member borrowing history', function () {
    $member = User::factory()->create(['name' => 'Siti Rahma']);
    Loan::factory()->active()->create(['user_id' => $member->id]);

    openAnalytics()
        ->assertOk()
        ->assertSee(__('Riwayat peminjaman anggota'))
        ->assertSee('Siti Rahma')
        ->assertViewHas('frequency', fn (array $f) => $f['occasional'] === 1);
});

test('the page passes the new insight data to the view', function () {
    openAnalytics()
        ->assertViewHas('categories')
        ->assertViewHas('patterns', fn (array $p) => count($p['weekdays']) === 7 && count($p['hours']) === 24)
        ->assertViewHas('service')
        ->assertViewHas('stock')
        ->assertViewHas('waiting');
});

test('category names and waiting books are shown', function () {
    $category = Category::factory()->create(['name' => 'Kategori Ramai', 'slug' => 'kategori-ramai']);
    $book = Book::factory()->for($category)->create(['title' => 'Buku Rebutan']);
    $item = $book->addItems(1)->first();
    Loan::factory()->active()->forItem($item)->create();
    Loan::factory()->create(['book_id' => $book->id, 'requested_at' => now()]);

    openAnalytics()
        ->assertSee('Kategori Ramai')
        ->assertSee('Buku Rebutan');
});

test('the page shows approval time for approved loans', function () {
    Loan::factory()->create([
        'status' => 'aktif',
        'requested_at' => now()->subHours(3),
        'approved_at' => now()->subHours(1),
        'duration_days' => 7,
        'expires_at' => now()->addDays(7),
    ]);

    openAnalytics()->assertViewHas('service', fn (array $s) => $s['approval_median_minutes'] === 120);
});

test('both petugas and admin see the member activity section', function (string $role) {
    $member = User::factory()->create(['name' => 'Anggota Teladan']);
    Loan::factory()->create(['user_id' => $member->id, 'requested_at' => now()]);

    openAnalytics(role: $role)
        ->assertOk()
        ->assertSee(__('Aktivitas anggota'))
        ->assertSee(__('Peminjam teratas'))
        ->assertSee('Anggota Teladan');
})->with(['petugas', 'admin']);

test('login and reading statistics are only shown to admin', function () {
    openAnalytics(role: 'admin')
        ->assertSee(__('Login dan membaca'))
        ->assertViewHas('logins')
        ->assertViewHas('reading');
});

test('petugas does not get login and reading statistics', function () {
    openAnalytics(role: 'petugas')
        ->assertDontSee(__('Login dan membaca'))
        ->assertViewHas('logins', null)
        ->assertViewHas('reading', null);
});

test('admin sees the most read books', function () {
    $book = Book::factory()->create(['title' => 'Buku Favorit Pembaca']);
    $reader = User::factory()->create();
    ActivityLog::create(['user_id' => $reader->id, 'book_id' => $book->id, 'activity' => 'read_book']);

    openAnalytics(role: 'admin')->assertSee('Buku Favorit Pembaca');
});

test('the page shows the item condition summary', function () {
    BookItem::factory()->count(2)->create(['condition' => 'baik']);
    BookItem::factory()->create(['condition' => 'rusak_berat']);

    openAnalytics()
        ->assertOk()
        ->assertSee(__('Kondisi eksemplar'))
        ->assertSee(__('eksemplar rusak ringan atau berat perlu diperiksa.'))
        ->assertViewHas('itemConditions', fn (array $c) => $c['total'] === 3 && $c['attention'] === 1);
});
