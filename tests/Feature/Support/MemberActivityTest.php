<?php

use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\User;
use App\Support\MemberActivity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

function memberPeriod(): MemberActivity
{
    return new MemberActivity(
        CarbonImmutable::parse('2026-03-01')->startOfDay(),
        CarbonImmutable::parse('2026-03-10')->endOfDay(),
    );
}

function memberLoan(User $member, string $requestedAt, string $status = 'pending'): Loan
{
    return Loan::factory()->create([
        'user_id' => $member->id,
        'status' => $status,
        'requested_at' => $requestedAt,
    ]);
}

/**
 * Peminjaman sungguhan: disetujui dan (tanpa eksemplar, seperti buku digital) langsung dihitung
 * sejak disetujui. Untuk buku fisik pakai memberHandover().
 */
function memberBorrow(User $member, string $at, string $status = 'aktif'): Loan
{
    return Loan::factory()->create([
        'user_id' => $member->id,
        'status' => $status,
        'requested_at' => $at,
        'approved_at' => $at,
        'duration_days' => 7,
        'expires_at' => CarbonImmutable::parse($at)->addDays(7),
    ]);
}

/**
 * Buku fisik: pengajuan disetujui pada $approvedAt, buku diserahkan pada $handedOverAt
 * (null berarti baru disiapkan dan belum diambil).
 */
function memberHandover(User $member, string $approvedAt, ?string $handedOverAt, string $status = 'aktif'): Loan
{
    $item = BookItem::factory()->create();

    return Loan::factory()->forItem($item)->create([
        'user_id' => $member->id,
        'status' => $status,
        'requested_at' => $approvedAt,
        'approved_at' => $approvedAt,
        'handed_over_at' => $handedOverAt,
        'duration_days' => 7,
        'expires_at' => CarbonImmutable::parse($handedOverAt ?? $approvedAt)->addDays(7),
    ]);
}

function memberLog(string $activity, ?User $user, string $at, ?Book $book = null): void
{
    DB::table('activity_logs')->insert([
        'user_id' => $user?->id,
        'book_id' => $book?->id,
        'activity' => $activity,
        'description' => null,
        'created_at' => $at,
        'updated_at' => $at,
    ]);
}

// ---------- Keanggotaan ----------

test('membership counts only active members', function () {
    User::factory()->create(['created_at' => '2026-03-05 10:00:00']);
    User::factory()->create(['created_at' => '2026-01-05 10:00:00']);
    User::factory()->create(['is_active' => false]);
    User::factory()->petugas()->create();
    User::factory()->admin()->create();

    $membership = memberPeriod()->membership();

    expect($membership['total'])->toBe(2)
        ->and($membership['new'])->toBe(1);
});

test('membership separates borrowers, non-borrowers and members who never borrowed', function () {
    $active = User::factory()->create();
    $earlier = User::factory()->create();
    $never = User::factory()->create();

    memberBorrow($active, '2026-03-02 10:00:00');
    memberBorrow($earlier, '2026-01-10 10:00:00'); // pernah, tapi bukan di periode ini

    $membership = memberPeriod()->membership();

    expect($membership['total'])->toBe(3)
        ->and($membership['borrowers'])->toBe(1)
        ->and($membership['not_borrowing'])->toBe(2)
        ->and($membership['never_borrowed'])->toBe(1);
});

test('topBorrowers() ranks members by real loans and also counts requests', function () {
    $busy = User::factory()->create(['name' => 'Anggota Rajin']);
    $quiet = User::factory()->create(['name' => 'Anggota Tenang']);
    $onlyRequests = User::factory()->create(['name' => 'Anggota Hanya Mengajukan']);
    $outside = User::factory()->create(['name' => 'Anggota Lama']);

    memberBorrow($busy, '2026-03-02 10:00:00', 'aktif');
    memberBorrow($busy, '2026-03-03 10:00:00', 'kadaluarsa');
    memberLoan($busy, '2026-03-04 10:00:00', 'ditolak');
    memberBorrow($quiet, '2026-03-05 10:00:00');
    memberLoan($onlyRequests, '2026-03-05 10:00:00', 'pending');
    memberLoan($onlyRequests, '2026-03-06 10:00:00', 'ditolak');
    memberBorrow($outside, '2026-02-01 10:00:00');

    $top = memberPeriod()->topBorrowers();

    // Yang hanya mengajukan (pending/ditolak) tidak muncul, walau pengajuannya terbanyak kedua
    expect($top->pluck('name')->all())->toBe(['Anggota Rajin', 'Anggota Tenang'])
        ->and($top->first()->borrowed_count)->toBe(2)
        ->and($top->first()->requests_count)->toBe(3)
        ->and($top->last()->borrowed_count)->toBe(1);
});

test('topBorrowers() leaves out staff and respects the limit', function () {
    $petugas = User::factory()->petugas()->create();
    memberBorrow($petugas, '2026-03-02 10:00:00');

    foreach (['A', 'B', 'C'] as $letter) {
        memberBorrow(User::factory()->create(['name' => "Anggota {$letter}"]), '2026-03-03 10:00:00');
    }

    $top = memberPeriod()->topBorrowers(2);

    expect($top->pluck('name')->all())->toBe(['Anggota A', 'Anggota B']);
});

test('neverBorrowed() lists members without any real loan, newest first', function () {
    $older = User::factory()->create(['name' => 'Lebih Lama', 'created_at' => '2026-01-01 10:00:00']);
    $newer = User::factory()->create(['name' => 'Lebih Baru', 'created_at' => '2026-02-01 10:00:00']);
    $borrower = User::factory()->create();
    memberBorrow($borrower, '2025-06-01 10:00:00'); // lama sebelum periode, tetap dianggap pernah
    $rejected = User::factory()->create(['name' => 'Ditolak Terus', 'created_at' => '2026-01-15 10:00:00']);
    memberLoan($rejected, '2026-02-10 10:00:00', 'ditolak'); // hanya mengajukan, belum pernah meminjam
    User::factory()->create(['is_active' => false]);
    User::factory()->petugas()->create();

    $never = memberPeriod()->neverBorrowed();

    expect($never->pluck('name')->all())->toBe(['Lebih Baru', 'Ditolak Terus', 'Lebih Lama'])
        ->and($never->pluck('id')->contains($borrower->id))->toBeFalse();
});

// ---------- Login ----------

test('logins() counts logins and unique users inside the period', function () {
    $one = User::factory()->create();
    $two = User::factory()->create();

    memberLog('login', $one, '2026-03-02 08:00:00');
    memberLog('login', $one, '2026-03-03 08:00:00');
    memberLog('login', $two, '2026-03-04 08:00:00');
    memberLog('login', $two, '2026-02-20 08:00:00'); // di luar periode
    memberLog('logout', $two, '2026-03-04 09:00:00'); // bukan login

    $logins = memberPeriod()->logins();

    expect($logins['total'])->toBe(3)
        ->and($logins['users'])->toBe(2);
});

test('logins() counts active members who did not log in', function () {
    $loggedIn = User::factory()->create();
    User::factory()->create();
    User::factory()->create(['is_active' => false]);
    memberLog('login', $loggedIn, '2026-03-02 08:00:00');

    expect(memberPeriod()->logins()['inactive_members'])->toBe(1);
});

// ---------- Membaca ----------

test('reading() counts sessions and unique readers', function () {
    $one = User::factory()->create();
    $two = User::factory()->create();
    $book = Book::factory()->create();

    memberLog('read_book', $one, '2026-03-02 08:00:00', $book);
    memberLog('read_book', $one, '2026-03-03 08:00:00', $book);
    memberLog('read_book', $two, '2026-03-04 08:00:00');
    memberLog('read_book', $two, '2026-04-04 08:00:00', $book); // di luar periode

    $reading = memberPeriod()->reading();

    expect($reading['sessions'])->toBe(3)
        ->and($reading['readers'])->toBe(2);
});

test('topBooksRead() ranks books by opens and counts distinct readers', function () {
    $popular = Book::factory()->create(['title' => 'Buku Sering Dibaca']);
    $other = Book::factory()->create(['title' => 'Buku Jarang Dibaca']);
    $one = User::factory()->create();
    $two = User::factory()->create();

    memberLog('read_book', $one, '2026-03-02 08:00:00', $popular);
    memberLog('read_book', $one, '2026-03-03 08:00:00', $popular);
    memberLog('read_book', $two, '2026-03-04 08:00:00', $popular);
    memberLog('read_book', $two, '2026-03-05 08:00:00', $other);
    memberLog('read_book', $two, '2026-03-06 08:00:00'); // catatan lama tanpa buku

    $top = memberPeriod()->topBooksRead();

    expect($top)->toHaveCount(2)
        ->and($top[0]['book']->title)->toBe('Buku Sering Dibaca')
        ->and($top[0]['reads'])->toBe(3)
        ->and($top[0]['readers'])->toBe(2)
        ->and($top[1]['book']->title)->toBe('Buku Jarang Dibaca')
        ->and($top[1]['reads'])->toBe(1);
});

test('topReaders() ranks members by sessions and counts different books', function () {
    $keen = User::factory()->create(['name' => 'Pembaca Setia']);
    $casual = User::factory()->create(['name' => 'Pembaca Santai']);
    $first = Book::factory()->create();
    $second = Book::factory()->create();

    memberLog('read_book', $keen, '2026-03-02 08:00:00', $first);
    memberLog('read_book', $keen, '2026-03-03 08:00:00', $first);
    memberLog('read_book', $keen, '2026-03-04 08:00:00', $second);
    memberLog('read_book', $casual, '2026-03-05 08:00:00', $first);

    $top = memberPeriod()->topReaders();

    expect($top[0]['user']->name)->toBe('Pembaca Setia')
        ->and($top[0]['reads'])->toBe(3)
        ->and($top[0]['books'])->toBe(2)
        ->and($top[1]['user']->name)->toBe('Pembaca Santai')
        ->and($top[1]['books'])->toBe(1);
});

test('an empty period gives zeros and empty lists', function () {
    $activity = memberPeriod();

    expect($activity->membership())->toBe([
        'total' => 0, 'new' => 0, 'borrowers' => 0, 'not_borrowing' => 0, 'never_borrowed' => 0,
        'all_users' => 0, 'deactivated' => 0, 'engaged' => 0,
    ])
        ->and($activity->logins())->toBe(['total' => 0, 'users' => 0, 'inactive_members' => 0])
        ->and($activity->reading())->toBe(['sessions' => 0, 'readers' => 0])
        ->and($activity->topBorrowers())->toHaveCount(0)
        ->and($activity->topBooksRead())->toHaveCount(0)
        ->and($activity->topReaders())->toHaveCount(0);
});

// ---------- Catatan aktivitas ----------

test('ActivityLog::record() can store the book it is about', function () {
    $user = User::factory()->create();
    $book = Book::factory()->create();
    $this->actingAs($user);

    ActivityLog::record('read_book', 'Membaca buku', $book->id);

    $this->assertDatabaseHas('activity_logs', ['user_id' => $user->id, 'book_id' => $book->id, 'activity' => 'read_book']);
    expect(ActivityLog::firstWhere('activity', 'read_book')->book->is($book))->toBeTrue();
});

test('ActivityLog::record() still works without a book', function () {
    $this->actingAs(User::factory()->create());

    ActivityLog::record('login', 'User login');

    $this->assertDatabaseHas('activity_logs', ['activity' => 'login', 'book_id' => null]);
});

test('membership counts all accounts, deactivated members and members engaged in the period', function () {
    $borrower = User::factory()->create();
    $loginOnly = User::factory()->create();
    User::factory()->create();
    User::factory()->create(['is_active' => false]);
    User::factory()->petugas()->create();

    memberBorrow($borrower, '2026-03-02 10:00:00');
    memberLog('login', $loginOnly, '2026-03-03 08:00:00');
    memberLog('login', $borrower, '2026-03-04 08:00:00');

    $membership = memberPeriod()->membership();

    expect($membership['all_users'])->toBe(5)
        ->and($membership['deactivated'])->toBe(1)
        ->and($membership['engaged'])->toBe(2);
});

test('member history shows the last borrow date and a frequency label', function () {
    $regular = User::factory()->create(['name' => 'Rutin']);
    $occasional = User::factory()->create(['name' => 'Jarang']);
    $idle = User::factory()->create(['name' => 'Diam']);
    User::factory()->create(['name' => 'Baru']);

    foreach (['2026-03-01 09:00:00', '2026-03-05 09:00:00', '2026-03-09 09:00:00'] as $at) {
        memberBorrow($regular, $at);
    }
    memberBorrow($occasional, '2026-03-04 09:00:00');
    memberBorrow($idle, '2026-01-10 09:00:00');

    $period = memberPeriod();
    $rows = $period->memberHistory();
    $byName = $rows->keyBy(fn (array $row) => $row['user']->name);

    expect($byName['Rutin']['frequency'])->toBe('regular')
        ->and($byName['Rutin']['borrowed'])->toBe(3)
        ->and($byName['Rutin']['last_borrowed_at']?->toDateTimeString())->toBe('2026-03-09 09:00:00')
        ->and($byName['Jarang']['frequency'])->toBe('occasional')
        ->and($byName['Diam']['frequency'])->toBe('idle')
        ->and($byName['Diam']['borrowed'])->toBe(0)
        ->and($byName['Diam']['total'])->toBe(1)
        ->and($byName['Baru']['frequency'])->toBe('never')
        ->and($byName['Baru']['last_borrowed_at'])->toBeNull();

    // Yang paling lama tidak meminjam dulu, yang belum pernah meminjam paling akhir
    expect($rows->map(fn (array $row) => $row['user']->name)->all())->toBe(['Diam', 'Jarang', 'Rutin', 'Baru'])
        ->and($period->frequencyCounts($rows))->toBe(['regular' => 1, 'occasional' => 1, 'idle' => 1, 'never' => 1]);
});

// ---------- Peminjaman sungguhan, bukan pengajuan ----------

test('member history ignores requests that were never borrowed', function () {
    $member = User::factory()->create(['name' => 'Hanya Mengajukan']);

    memberLoan($member, '2026-03-02 10:00:00', 'pending');
    memberLoan($member, '2026-03-03 10:00:00', 'ditolak');
    memberLoan($member, '2026-03-04 10:00:00', 'dibatalkan');

    $row = memberPeriod()->memberHistory()->first();

    expect($row['borrowed'])->toBe(0)
        ->and($row['total'])->toBe(0)
        ->and($row['last_borrowed_at'])->toBeNull()
        ->and($row['frequency'])->toBe('never');
});

test('a physical book counts only after it is handed over, using the handover date', function () {
    $waiting = User::factory()->create(['name' => 'Belum Diambil']);
    $taken = User::factory()->create(['name' => 'Sudah Diambil']);

    memberHandover($waiting, '2026-03-02 10:00:00', null); // disiapkan, belum diambil
    memberHandover($taken, '2026-02-28 10:00:00', '2026-03-03 09:30:00'); // disetujui Februari, diambil Maret

    $rows = memberPeriod()->memberHistory()->keyBy(fn (array $row) => $row['user']->name);

    expect($rows['Belum Diambil']['borrowed'])->toBe(0)
        ->and($rows['Belum Diambil']['last_borrowed_at'])->toBeNull()
        ->and($rows['Sudah Diambil']['borrowed'])->toBe(1)
        ->and($rows['Sudah Diambil']['last_borrowed_at']?->toDateTimeString())->toBe('2026-03-03 09:30:00');
});

test('a reserved book that was never picked up and expired does not count', function () {
    $member = User::factory()->create();

    memberHandover($member, '2026-03-02 10:00:00', null, 'kadaluarsa');

    $membership = memberPeriod()->membership();

    expect($membership['borrowers'])->toBe(0)
        ->and($membership['never_borrowed'])->toBe(1);
});

test('a returned physical book still counts as a real loan', function () {
    $member = User::factory()->create();

    memberHandover($member, '2026-03-02 10:00:00', '2026-03-03 10:00:00', 'kadaluarsa');

    $membership = memberPeriod()->membership();

    expect($membership['borrowers'])->toBe(1)
        ->and($membership['never_borrowed'])->toBe(0);
});
