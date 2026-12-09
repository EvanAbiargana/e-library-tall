<?php

namespace App\Models;

use Database\Factories\LoanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Loan extends Model
{
    /** @use HasFactory<LoanFactory> */
    use HasFactory;

    public const STATUSES = ['pending', 'aktif', 'kadaluarsa', 'ditolak', 'dibatalkan'];

    protected $fillable = ['user_id', 'book_id', 'status', 'duration_days', 'approved_by', 'requested_at', 'approved_at', 'expires_at'];

    protected function casts(): array
    {
        return ['requested_at' => 'datetime', 'approved_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function approve(User $petugas, int $days): void
    {
        $this->update([
            'status' => 'aktif', 'duration_days' => $days, 'approved_by' => $petugas->id,
            'approved_at' => now(), 'expires_at' => now()->addDays($days),
        ]);
    }

    public static function expireOverdue(): int
    {
        return static::where('status', 'aktif')
            ->where('expires_at', '<', now())
            ->update(['status' => 'kadaluarsa']);
    }

    public function isReadable(): bool
    {
        return $this->status === 'aktif' && $this->expires_at?->isFuture();
    }

    public function scopeFilterReport(Builder $query, ?string $status, ?string $from, ?string $to): Builder
    {
        return $query
            ->when($status, fn ($q) => $q->where('loans.status', $status))
            ->when($from, fn ($q) => $q->whereDate('loans.requested_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('loans.requested_at', '<=', $to));
    }
}
