<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Http\UploadedFile;

test('impor buku dan siswa dari CSV', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $books = "judul,penulis,kategori,isbn,ddc,nomor_panggil,penerbit,tahun,eksemplar\nLaskar Pelangi,Andrea Hirata,Novel,,813,813 HIR l,Bentang,2005,3\n";
    $students = "nis,nama,email,kelas,telepon,alamat,password\n00123,Budi,budi@example.com,X-1,,,rahasia123\n";

    foreach (['buku' => $books, 'siswa' => $students] as $type => $csv) {
        $this->actingAs($admin)->post(route('admin.import.store'), [
            'type' => $type, 'file' => UploadedFile::fake()->createWithContent("{$type}.csv", $csv),
        ])->assertSessionHasNoErrors();
    }

    expect(Book::where('title', 'Laskar Pelangi')->first()?->items()->count())->toBe(3)
        ->and(User::where('member_no', '00123')->value('role'))->toBe('user');
});

test('satu baris salah membatalkan seluruh impor', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $csv = "nis,nama,email,kelas,telepon,alamat,password\n1,Ani,ani@example.com,,,,rahasia123\n2,Beni,bukan-email,,,,rahasia123\n";

    $this->actingAs($admin)->post(route('admin.import.store'), [
        'type' => 'siswa', 'file' => UploadedFile::fake()->createWithContent('s.csv', $csv),
    ])->assertSessionHasErrors('file');

    expect(User::where('email', 'ani@example.com')->exists())->toBeFalse();
});

test('buku tamu mencatat sekali sehari', function () {
    $staff = User::factory()->petugas()->create();
    $member = User::factory()->create(['member_no' => '777']);

    $this->actingAs($staff)->post(route('manage.visits.store'), ['member_code' => '777']);
    $this->actingAs($staff)->post(route('manage.visits.store'), ['member_code' => '777']);
    $this->actingAs($staff)->get(route('manage.visits.index'))->assertOk();

    expect(Visit::where('user_id', $member->id)->count())->toBe(1);
});

test('bebas pustaka ditolak selama masih ada pinjaman', function () {
    $staff = User::factory()->petugas()->create();
    $member = User::factory()->create();

    $this->actingAs($staff)->get(route('manage.members.clearance', $member))->assertSee(__('Surat Bebas Pustaka'));
    Loan::factory()->active()->forItem(BookItem::factory()->create())->for($member)->create();
    $this->actingAs($staff)->get(route('manage.members.clearance', $member))->assertSee(__('Belum bisa diterbitkan'));
});

test('katalog bisa disaring klasifikasi dan ketersediaan', function () {
    Book::factory()->create(['title' => 'Buku Sains', 'ddc' => '510', 'type' => 'digital']);
    Book::factory()->create(['title' => 'Buku Sastra', 'ddc' => '813', 'type' => 'digital']);

    $this->get(route('home', ['ddc_class' => '5', 'available' => 1]))->assertSee('Buku Sains')->assertDontSee('Buku Sastra');
});
