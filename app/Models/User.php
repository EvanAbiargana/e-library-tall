<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'name',
    'email',
    'password',
    'role',
    'phone',
    'address',
    'is_active',
    'member_no',
    'class_name',
    'member_type',
])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function maxLoans(): int
    {
        return (int) config('library.max_loans.'.($this->member_type ?? 'siswa'), 3);
    }

    /**
     * Isi QR di kartu anggota: NIS/NIP, atau nomor cadangan dari id.
     */
    public function cardCode(): string
    {
        return $this->member_no ?: sprintf('AGT-%05d', $this->id);
    }

    public static function findByCardCode(string $code): ?self
    {
        $code = trim($code);
        $member = static::where('member_no', $code)->first();

        if (! $member && preg_match('/^AGT-(\d+)$/i', $code, $match)) {
            $member = static::whereNull('member_no')->find((int) $match[1]);
        }

        return $member;
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    /**
     * @return HasMany<Loan, $this>
     */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /**
     * Masih memegang buku fisik yang sudah lewat jatuh tempo.
     */
    public function hasOverdueLoan(): bool
    {
        return $this->loans()->borrowed()->where('loans.expires_at', '<', now())->exists();
    }

    /**
     * Total denda yang sudah tercatat (buku sudah kembali atau hilang) tetapi belum dilunasi.
     */
    public function unpaidFineTotal(): int
    {
        return (int) $this->loans()->withFine()->whereNull('loans.fine_paid_at')->sum(DB::raw(Loan::FINE_SQL));
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isPetugas(): bool
    {
        return $this->role === 'petugas';
    }
}
