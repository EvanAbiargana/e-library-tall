<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Loan;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Visit;
use App\Support\LibrarySettings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Data contoh untuk fitur hybrid: keanggotaan, klasifikasi, hari libur, kunjungan,
 * pinjaman digital, antrean, dan perpanjangan. Aman dijalankan berulang kali.
 * Butuh buku dan akun dari seeder sebelumnya.
 */
class LibraryFeatureSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Seeder demo dilewati di production.');

            return;
        }

        $this->teacher();
        $this->members();
        $this->classification();
        $this->holidays();
        $this->pickupDeadlines();
        $this->digitalLoanAndQueue();
        $this->renewal();
        $this->visits();
    }

    private function teacher(): void
    {
        if (User::withTrashed()->where('email', 'guru@example.com')->exists()) {
            return;
        }

        User::factory()->create([
            'name' => 'Guru Demo', 'email' => 'guru@example.com', 'role' => 'user',
            'member_type' => 'guru', 'password' => Hash::make('12345678'),
        ]);
    }

    /**
     * NIS dan kelas hanya diisi untuk akun contoh, data anggota asli tidak disentuh.
     */
    private function members(): void
    {
        $classes = ['X-1', 'X-2', 'XI IPA 1', 'XI IPS 1', 'XII IPA 2'];

        foreach (User::where('role', 'user')->where('email', 'like', '%@example.com')->whereNull('member_no')->get() as $i => $user) {
            $teacher = $user->member_type === 'guru';

            $user->update([
                'member_no' => sprintf($teacher ? 'G-%06d' : '00%08d', $user->id),
                'class_name' => $teacher ? null : $classes[$i % count($classes)],
            ]);
        }
    }

    private function classification(): void
    {
        $titles = collect(BookSeeder::BOOKS)->flatten(1)->map(fn (array $book) => $book[0]);
        // Kata kunci nama kategori => kelas utama DDC
        $classes = ['fiksi' => '813', 'novel' => '813', 'sastra' => '813', 'teknologi' => '600', 'komputer' => '005', 'sains' => '500', 'sejarah' => '959', 'agama' => '200', 'bisnis' => '650', 'pendidikan' => '370'];

        foreach (Book::with('category')->whereIn('title', $titles)->whereNull('ddc')->get() as $book) {
            $category = Str::lower((string) $book->category?->getAttribute('name'));
            $ddc = collect($classes)->first(fn (string $code, string $word) => str_contains($category, $word)) ?? '000';

            $book->update([
                'ddc' => $ddc,
                'call_number' => $ddc.' '.Str::upper(Str::substr($book->author, 0, 3)).' '.Str::lower(Str::substr($book->title, 0, 1)),
            ]);
        }
    }

    private function holidays(): void
    {
        if (DB::table('settings')->where('key', 'holidays')->doesntExist()) {
            LibrarySettings::set('holidays', ['2027-01-01']);
        }
    }

    private function pickupDeadlines(): void
    {
        Loan::where('status', 'aktif')->whereNotNull('book_item_id')->whereNull('handed_over_at')
            ->whereNull('pickup_deadline')
            ->update(['pickup_deadline' => LibrarySettings::addOpenDays(now(), (int) config('library.pickup_days'))]);
    }

    /**
     * Satu buku digital berslot satu yang sedang dibaca, dengan satu anggota mengantre.
     */
    private function digitalLoanAndQueue(): void
    {
        $members = User::where('role', 'user')->where('email', 'like', '%@example.com')->orderBy('id')->get();
        $book = Book::whereIn('type', ['digital', 'keduanya'])->whereNotNull('file_path')
            ->whereDoesntHave('loans', fn ($q) => $q->whereIn('status', ['pending', 'aktif']))
            ->orderBy('id')->first();

        if (Reservation::exists() || ! $book || $members->count() < 2) {
            return;
        }

        $book->update(['digital_slots' => 1]);

        Loan::factory()->active()->for($members[0])->for($book)->create([
            'format' => 'digital',
            'approved_by' => User::where('role', 'petugas')->value('id'),
        ]);

        Reservation::create(['user_id' => $members[1]->id, 'book_id' => $book->id, 'format' => 'digital']);
    }

    private function renewal(): void
    {
        if (Loan::where('renew_count', '>', 0)->exists()) {
            return;
        }

        $loan = Loan::whereNotNull('handed_over_at')->where('status', 'aktif')->where('expires_at', '>', now())->first();
        $loan?->update(['renew_count' => 1, 'expires_at' => $loan->expires_at?->copy()->addDays((int) $loan->duration_days)]);
    }

    private function visits(): void
    {
        if (Visit::exists()) {
            return;
        }

        $members = User::where('role', 'user')->where('email', 'like', '%@example.com')->orderBy('id')->get();

        foreach (range(0, 13) as $daysAgo) {
            $day = now()->subDays($daysAgo);

            if ($day->isWeekend()) {
                continue;
            }

            foreach ($members as $i => $member) {
                if (($i + $daysAgo) % 3 !== 0) {
                    Visit::create(['user_id' => $member->id, 'visited_at' => $day->copy()->setTime(8 + $i % 7, ($i * 13) % 60)->min(now())]);
                }
            }
        }
    }
}
