<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

final class LibrarySettings
{
    /**
     * Angka yang bisa diubah admin (kunci config library.*).
     */
    public const NUMBERS = [
        'fine.late_per_day', 'fine.lost', 'fine.damage.rusak_ringan', 'fine.damage.rusak_berat',
        'pickup_days', 'max_renewals', 'max_loans.siswa', 'max_loans.guru',
    ];

    /**
     * Timpa config dengan nilai tersimpan. Diam kalau tabelnya belum ada (sebelum migrasi).
     */
    public static function apply(): void
    {
        try {
            foreach (DB::table('settings')->pluck('value', 'key') as $key => $value) {
                config(["library.{$key}" => json_decode($value, true)]);
            }
        } catch (Throwable) {
            return;
        }
    }

    public static function set(string $key, mixed $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value)]);
        config(["library.{$key}" => $value]);
    }

    public static function isHoliday(CarbonInterface $date): bool
    {
        return in_array($date->toDateString(), (array) config('library.holidays'), true);
    }

    /**
     * Maju sejumlah hari buka: Minggu, hari libur, dan Sabtu (kalau tutup) dilewati.
     */
    public static function addOpenDays(CarbonInterface $from, int $days): CarbonInterface
    {
        $date = $from->copy();

        while ($days > 0) {
            $date = $date->addDay();
            $closed = $date->isSunday() || ($date->isSaturday() && ! config('library.open_saturday')) || self::isHoliday($date);
            $days -= $closed ? 0 : 1;
        }

        return $date->endOfDay();
    }
}
