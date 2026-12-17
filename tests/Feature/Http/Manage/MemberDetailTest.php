<?php

use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\BookItem;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use App\Support\MemberProfile;
use Carbon\CarbonImmutable;

function memberItem(?Book $book = null): BookItem
{
    return BookItem::factory()->for($book ?? Book::factory()->create())->create();
}

beforeEach(function () {
    $this->petugas = User::factory()->petugas()->create();
    $this->actingAs($this->petugas);
    $this->member = User::factory()->create(['name' => 'Siti Anggota']);
});

test('guests and regular members cannot open a member detail page', function () {
    auth()->logout();
    $this->get(route('manage.analytics.members.show', $this->member))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())
        ->get(route('manage.analytics.members.show', $this->member))
        ->assertForbidden();
});

test('staff can open a member page', function (string $role) {
    $this->actingAs(User::factory()->create(['role' => $role]))
        ->get(route('manage.analytics.members.show', $this->member))
        ->assertOk()
        ->assertSee('Siti Anggota');
})->with(['petugas', 'admin']);

test('staff accounts and unknown ids are not found as members', function () {
    $this->get(route('manage.analytics.members.show', $this->petugas))->assertNotFound();
    $this->get(route('manage.analytics.members.show', 999999))->assertNotFound();
});

test('a deleted member can still be viewed', function () {
    $this->member->delete();

    $this->get(route('manage.analytics.members.show', $this->member->id))->assertOk()->assertSee('Siti Anggota');
});

test('borrowing counts only real loans and follows the period', function () {
    $this->freezeSecond();
    $item = memberItem();
    // Peminjaman sungguhan 5 hari lalu dan 60 hari lalu, plus satu pengajuan yang ditolak
    Loan::factory()->active()->handedOver(now()->subDays(5))->forItem($item)->returned(now()->subDays(3))
        ->create(['user_id' => $this->member->id]);
    Loan::factory()->active()->handedOver(now()->subDays(60))->forItem(memberItem())->returned(now()->subDays(55))
        ->create(['user_id' => $this->member->id]);
    Loan::factory()->create(['user_id' => $this->member->id, 'status' => 'ditolak']);

    $profile = new MemberProfile($this->member, CarbonImmutable::now()->subDays(30), CarbonImmutable::now());
    $borrowing = $profile->borrowing();

    expect($borrowing['total'])->toBe(2)
        ->and($borrowing['in_period'])->toBe(1)
        ->and($borrowing['requests'])->toBe(3)
        ->and($borrowing['last_borrowed_at']->toDateString())->toBe(now()->subDays(5)->toDateString())
        ->and($borrowing['first_borrowed_at']->toDateString())->toBe(now()->subDays(60)->toDateString())
        ->and($borrowing['frequency'])->toBe('occasional');
});

test('a member who never borrowed is classified as never', function () {
    $profile = new MemberProfile($this->member, CarbonImmutable::now()->subDays(30), CarbonImmutable::now());

    expect($profile->borrowing())->toMatchArray(['total' => 0, 'in_period' => 0, 'frequency' => 'never'])
        ->and($profile->borrowing()['last_borrowed_at'])->toBeNull();
});

test('the monthly series has twelve months ending with this month', function () {
    $this->freezeSecond();
    Loan::factory()->active()->handedOver(now())->forItem(memberItem())->create(['user_id' => $this->member->id]);
    Loan::factory()->active()->handedOver(now()->subMonths(2))->forItem(memberItem())->create(['user_id' => $this->member->id]);

    $series = (new MemberProfile($this->member, CarbonImmutable::now()->subDays(30), CarbonImmutable::now()))->monthly();

    expect($series)->toHaveCount(12)
        ->and($series[11]['count'])->toBe(1)
        ->and($series[9]['count'])->toBe(1)
        ->and(collect($series)->sum('count'))->toBe(2);
});

test('logins and reads are counted per member within the period', function () {
    $other = User::factory()->create();
    foreach ([$this->member, $this->member, $other] as $user) {
        ActivityLog::create(['user_id' => $user->id, 'activity' => 'login']);
    }
    ActivityLog::create(['user_id' => $this->member->id, 'activity' => 'read_book']);

    $activity = (new MemberProfile($this->member, CarbonImmutable::now()->subDay(), CarbonImmutable::now()->addDay()))->activity();

    expect($activity['logins'])->toBe(2)
        ->and($activity['reads'])->toBe(1)
        ->and($activity['last_login_at'])->not->toBeNull();
});

test('fines are split into paid and unpaid, including lost copy fines', function () {
    Loan::factory()->active()->handedOver()->returned()->forItem(memberItem())
        ->create(['user_id' => $this->member->id, 'fine_late' => 2000, 'fine_lost' => 50000]);
    Loan::factory()->active()->handedOver()->returned()->forItem(memberItem())
        ->create(['user_id' => $this->member->id, 'fine_damage' => 5000, 'fine_paid_at' => now()]);
    Loan::factory()->active()->handedOver()->returned()->forItem(memberItem())
        ->create(['user_id' => User::factory(), 'fine_late' => 9000]);

    $fines = (new MemberProfile($this->member, CarbonImmutable::now()->subDay(), CarbonImmutable::now()))->fines();

    expect($fines)->toBe(['unpaid' => 52000, 'paid' => 5000]);
});

test('favorite categories are ranked by real loans', function () {
    $fiction = Category::factory()->create(['name' => 'Fiksi']);
    $science = Category::factory()->create(['name' => 'Sains']);

    foreach ([$fiction, $fiction, $science] as $category) {
        $item = memberItem(Book::factory()->create(['category_id' => $category->id]));
        Loan::factory()->active()->handedOver()->forItem($item)->create(['user_id' => $this->member->id]);
    }

    $categories = (new MemberProfile($this->member, CarbonImmutable::now()->subDay(), CarbonImmutable::now()))->topCategories();

    expect($categories)->toBe([['name' => 'Fiksi', 'total' => 2], ['name' => 'Sains', 'total' => 1]]);
});

test('the page lists the member loan history and keeps the analytics period in the back link', function () {
    $item = memberItem();
    Loan::factory()->active()->handedOver()->forItem($item)->create(['user_id' => $this->member->id]);

    $this->get(route('manage.analytics.members.show', ['member' => $this->member->id, 'period' => '90']))
        ->assertOk()
        ->assertSee($item->book->title)
        ->assertSee($item->code)
        ->assertSee(route('manage.analytics.index', ['period' => '90']));
});

test('the analytics page links each member to the detail page', function () {
    Loan::factory()->active()->handedOver()->forItem(memberItem())->create(['user_id' => $this->member->id]);

    $this->get(route('manage.analytics.index'))
        ->assertOk()
        ->assertSee(route('manage.analytics.members.show', ['member' => $this->member->id]), false);
});
