<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * ISBN-10 atau ISBN-13 yang checksum-nya benar. Tanda hubung dan spasi boleh ada.
 */
class Isbn implements ValidationRule
{
    /**
     * Buang tanda hubung dan spasi. Mengembalikan null kalau kosong.
     */
    public static function normalize(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $clean = strtoupper(str_replace(['-', ' '], '', trim($value)));

        return $clean === '' ? null : $clean;
    }

    public static function isValid(string $isbn): bool
    {
        if (preg_match('/^\d{13}$/', $isbn) === 1) {
            $sum = 0;

            for ($i = 0; $i < 12; $i++) {
                $sum += (int) $isbn[$i] * ($i % 2 === 0 ? 1 : 3);
            }

            return (10 - $sum % 10) % 10 === (int) $isbn[12];
        }

        if (preg_match('/^\d{9}[\dX]$/', $isbn) === 1) {
            $sum = 0;

            for ($i = 0; $i < 10; $i++) {
                $digit = $isbn[$i] === 'X' ? 10 : (int) $isbn[$i];
                $sum += $digit * (10 - $i);
            }

            return $sum % 11 === 0;
        }

        return false;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail(__('ISBN tidak valid. Gunakan ISBN-10 atau ISBN-13 yang benar.'));
        }
    }
}
