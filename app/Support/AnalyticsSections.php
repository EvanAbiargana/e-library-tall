<?php

namespace App\Support;

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Mengubah data halaman analitik menjadi tabel datar untuk Excel dan PDF,
 * jadi isi kedua file selalu sama. Bagian admin hanya ada kalau $report['isAdmin'].
 */
final class AnalyticsSections
{
    /**
     * @param  array<string, mixed>  $report
     * @return list<array{title: string, headings: list<string>, rows: list<list<int|float|string|null>>}>
     */
    public static function from(array $report): array
    {
        $summary = $report['summary'];
        $service = $report['service'];
        $stock = $report['stock'];
        $membership = $report['membership'];
        $patterns = $report['patterns'];
        $weekdayNames = $report['weekdayNames'];
        $change = $report['change'];

        $percent = fn (float|int|null $value): string => $value === null ? '—' : $value.'%';
        $count = fn (Model $model, string $key): int => (int) $model->getAttribute($key);
        $peakDay = self::peak($patterns['weekdays']);
        $peakHour = self::peak($patterns['hours']);

        $durations = [];
        foreach ($service['durations'] as $days => $total) {
            $durations[] = [__('Durasi').' '.$days.' '.__('hari'), $total];
        }

        $weekdayRows = [];
        foreach ($patterns['weekdays'] as $day => $total) {
            $weekdayRows[] = [$weekdayNames->get($day), $total];
        }

        $hourRows = [];
        foreach ($patterns['hours'] as $hour => $total) {
            $hourRows[] = [sprintf('%02d:00', $hour), $total];
        }

        /** @var list<array{title: string, headings: list<string>, rows: list<list<int|float|string|null>>}> $sections */
        $sections = [];

        $sections[] = self::section(__('Ringkasan'), [__('Indikator'), __('Nilai')], [
            [__('Total pengajuan'), $summary['total']],
            [__('Anggota yang mengajukan'), $summary['borrowers']],
            [__('Disetujui'), $summary['approved']],
            [__('Peminjaman terlaksana'), $summary['borrowed']],
            [__('Ditolak'), $summary['rejected']],
            [__('Dibatalkan anggota'), $summary['cancelled']],
            [__('Masih menunggu'), $summary['pending']],
            [__('Tingkat persetujuan'), $percent($summary['approval_rate'])],
            [__('Pengajuan periode sebelumnya'), $report['previous']],
            [__('Dibanding periode sebelumnya'), $change === null ? '—' : ($change > 0 ? '+' : '').$change.'%'],
            [__('Hari tersibuk'), $peakDay === null ? '—' : $weekdayNames->get($peakDay)],
            [__('Jam tersibuk'), $peakHour === null ? '—' : sprintf('%02d:00', $peakHour)],
        ]);

        $sections[] = self::section(__('Kualitas layanan'), [__('Indikator'), __('Nilai')], [
            [__('Waktu persetujuan (median)'), LoanAnalytics::formatMinutes($service['approval_median_minutes'])],
            [__('Waktu persetujuan (rata-rata)'), LoanAnalytics::formatMinutes($service['approval_average_minutes'])],
            [__('Antrean tertua saat ini'), $service['oldest_pending']?->format('d/m/Y H:i') ?? '—'],
            [__('Peminjaman yang sudah berakhir'), $percent($service['finished_rate'])],
            ...$durations,
        ]);

        $sections[] = self::section(__('Pemakaian eksemplar'), [__('Indikator'), __('Nilai')], [
            [__('Eksemplar layak pinjam'), $stock['usable']],
            [__('Sedang dipinjam'), $stock['on_loan']],
            [__('Masih bebas'), $stock['free']],
            [__('Terpakai saat ini'), $percent($stock['in_use_rate'])],
            [__('Pemakaian selama periode'), $percent($stock['period_utilization'])],
        ]);

        $itemConditions = $report['itemConditions'];
        $conditionRows = [];
        foreach ($itemConditions['conditions'] as $condition => $row) {
            $conditionRows[] = [__('Kondisi').': '.BookItem::conditionLabel($condition), $row['count'], $percent($row['percent'])];
        }
        foreach ($itemConditions['statuses'] as $status => $row) {
            $conditionRows[] = [__('Status').': '.ucfirst($status), $row['count'], $percent($row['percent'])];
        }

        $sections[] = self::section(__('Kondisi eksemplar'), [__('Indikator'), __('Jumlah'), __('Persentase')], $conditionRows);

        $sections[] = self::section(__('Pengajuan per hari'), [__('Tanggal'), __('Pengajuan')],
            $report['trend']->map(fn (array $day) => [$day['label'], $day['total']])->values()->all());

        $sections[] = self::section(__('Buku paling banyak diajukan'),
            ['#', __('Buku'), __('Penulis'), __('Kategori'), __('Diajukan'), __('Disetujui')],
            $report['popularBooks']->values()->map(fn (Book $book, int $i) => [
                $i + 1, $book->title, $book->author, data_get($book, 'category.name'),
                $count($book, 'requests_count'), $count($book, 'approved_count'),
            ])->all());

        $sections[] = self::section(__('Per kategori'), [__('Kategori'), __('Diajukan'), __('Disetujui')],
            $report['categories']->map(fn (Category $category) => [
                $category->name, $count($category, 'requests_count'), $count($category, 'approved_count'),
            ])->values()->all());

        $sections[] = self::section(__('Per hari dalam seminggu'), [__('Hari'), __('Pengajuan')], $weekdayRows);

        $sections[] = self::section(__('Per jam'), [__('Jam'), __('Pengajuan')], $hourRows);

        $sections[] = self::section(__('Buku dengan antrean tetapi stok habis'),
            [__('Buku'), __('Eksemplar layak pinjam'), __('Menunggu')],
            $report['waiting']->map(fn (Book $book) => [
                $book->title, $count($book, 'usable_items_count'), $count($book, 'pending_count'),
            ])->values()->all());

        $sections[] = self::section(__('Aktivitas anggota'), [__('Indikator'), __('Nilai')], [
            [__('Anggota aktif'), $membership['total']],
            [__('Anggota baru'), $membership['new']],
            [__('Meminjam pada periode'), $membership['borrowers']],
            [__('Tidak meminjam'), $membership['not_borrowing']],
            [__('Belum pernah meminjam'), $membership['never_borrowed']],
            [__('Total pengguna (semua akun)'), $membership['all_users']],
            [__('Akun anggota dinonaktifkan'), $membership['deactivated']],
            [__('Anggota aktif pada periode'), $membership['engaged']],
            [__('Rutin meminjam'), $report['frequency']['regular']],
            [__('Jarang meminjam'), $report['frequency']['occasional']],
            [__('Tidak aktif pada periode'), $report['frequency']['idle']],
        ]);

        $sections[] = self::section(__('Peminjam teratas'),
            ['#', __('Anggota'), 'Email', __('Dipinjam'), __('Diajukan')],
            $report['topBorrowers']->values()->map(fn (User $user, int $i) => [
                $i + 1, $user->name, $user->email,
                $count($user, 'borrowed_count'), $count($user, 'requests_count'),
            ])->all());

        $sections[] = self::section(__('Anggota yang belum pernah meminjam'),
            [__('Anggota'), 'Email', __('Terdaftar')],
            $report['neverBorrowed']->map(fn (User $user) => [
                $user->name, $user->email, $user->created_at?->format('d/m/Y'),
            ])->values()->all());

        $sections[] = self::section(__('Riwayat peminjaman anggota'),
            [__('Anggota'), 'Email', __('Terakhir meminjam'), __('Dipinjam pada periode'), __('Total dipinjam'), __('Frekuensi')],
            $report['memberHistory']->map(fn (array $row) => [
                $row['user']->name,
                $row['user']->email,
                $row['last_borrowed_at']?->format('d/m/Y H:i') ?? '—',
                $row['borrowed'],
                $row['total'],
                MemberActivity::frequencyLabel($row['frequency']),
            ])->values()->all());

        // Bagian ini hanya untuk admin
        if ($report['isAdmin']) {
            $sections[] = self::section(__('Login dan membaca'), [__('Indikator'), __('Nilai')], [
                [__('Total login'), $report['logins']['total']],
                [__('Pengguna yang login'), $report['logins']['users']],
                [__('Anggota aktif tanpa login'), $report['logins']['inactive_members']],
                [__('Sesi membaca'), $report['reading']['sessions']],
                [__('Pembaca unik'), $report['reading']['readers']],
            ]);

            $sections[] = self::section(__('Buku paling banyak dibaca'),
                [__('Buku'), __('Dibuka'), __('Pembaca')],
                $report['topBooksRead']->map(fn (array $row) => [
                    $row['book']->title, $row['reads'], $row['readers'],
                ])->values()->all());

            $sections[] = self::section(__('Pembaca teratas'),
                [__('Anggota'), 'Email', __('Sesi'), __('Buku berbeda')],
                $report['topReaders']->map(fn (array $row) => [
                    $row['user']->name, $row['user']->email, $row['reads'], $row['books'],
                ])->values()->all());
        }

        return $sections;
    }

    /**
     * @param  list<string>  $headings
     * @param  list<list<int|float|string|null>>  $rows
     * @return array{title: string, headings: list<string>, rows: list<list<int|float|string|null>>}
     */
    private static function section(string $title, array $headings, array $rows): array
    {
        return ['title' => $title, 'headings' => $headings, 'rows' => $rows];
    }

    /**
     * Kunci dengan nilai terbesar (yang pertama kalau seri), atau null kalau semuanya 0.
     *
     * @param  array<int, int>  $values
     */
    private static function peak(array $values): ?int
    {
        if ($values === []) {
            return null;
        }

        $max = max($values);

        return $max > 0 ? array_key_first(array_filter($values, fn (int $v) => $v === $max)) : null;
    }
}
