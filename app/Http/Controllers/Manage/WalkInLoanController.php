<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\BookBatch;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Peminjaman langsung di meja petugas: untuk anggota yang datang tanpa gadget.
 * Peminjaman langsung aktif dan buku fisiknya dianggap diserahkan saat itu juga.
 */
class WalkInLoanController extends Controller
{
    public function create(): View
    {
        return view('manage.loans.walk-in', [
            'members' => User::where('role', 'user')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Kartu anggota yang dipindai menentukan peminjam
        if ($request->filled('member_code')) {
            $request->merge(['user_id' => User::findByCardCode($request->string('member_code')->toString())?->id]);
        }

        $data = $request->validate([
            'user_id' => ['required', Rule::exists('users', 'id')->where(
                fn ($query) => $query->where('role', 'user')->where('is_active', true)->whereNull('deleted_at')
            )],
            // Kode eksemplar dari barcode di buku yang dibawa anggota (dipindai atau diketik)
            'item_code' => ['required', 'string', 'max:50'],
            'duration_days' => ['required', 'in:3,7,14'],
        ]);

        $unpaidFine = 0;
        $code = strtoupper(trim($data['item_code']));

        try {
            Loan::expireOverdue();

            $result = DB::transaction(function () use ($data, $code, &$unpaidFine) {
                // Kunci baris anggota supaya dua petugas tidak melewati batas 3 pinjaman bersamaan
                $member = User::whereKey($data['user_id'])->lockForUpdate()->firstOrFail();

                $unpaidFine = $member->unpaidFineTotal();

                if ($unpaidFine > 0) {
                    return 'fine';
                }

                if ($member->hasOverdueLoan()) {
                    return 'overdue';
                }

                // Eksemplar yang dipindai adalah buku fisik yang benar-benar dipegang anggota,
                // jadi catatan pinjamnya harus memakai eksemplar itu, bukan pilihan sistem.
                $item = BookItem::with('book')->where('code', $code)->lockForUpdate()->first();

                if (! $item) {
                    return 'unknown';
                }

                $book = $item->book;

                if (! $book || $book->trashed()) {
                    return 'book_deleted';
                }

                if (! $book->hasPhysical()) {
                    return 'digital';
                }

                if ($item->status !== 'tersedia') {
                    return 'unusable';
                }

                if (Loan::running()->where('book_item_id', $item->id)->exists()) {
                    return 'taken';
                }

                $activeLoans = fn () => $member->loans()->whereIn('status', ['pending', 'aktif']);

                if ($activeLoans()->count() >= $member->maxLoans()) {
                    return 'max';
                }

                if ($activeLoans()->where('book_id', $book->id)->where('format', 'fisik')->exists()) {
                    return 'dup';
                }

                if (Reservation::blocks(Book::withStock()->findOrFail($book->id), 'fisik', $member->id)) {
                    return 'queued';
                }

                $days = (int) $data['duration_days'];

                $loan = Loan::create([
                    'user_id' => $member->id,
                    'book_id' => $book->id,
                    'format' => 'fisik',
                    'book_item_id' => $item->id,
                    'status' => 'aktif',
                    'duration_days' => $days,
                    'requested_at' => now(),
                    'approved_by' => auth()->id(),
                    'approved_at' => now(),
                    'handed_over_by' => auth()->id(),
                    'handed_over_at' => now(),
                    'expires_at' => now()->addDays($days),
                ]);

                Reservation::where('user_id', $member->id)->where('book_id', $book->id)->where('format', 'fisik')->delete();

                ActivityLog::record(
                    'walk_in_loan',
                    "Peminjaman langsung #{$loan->id}: {$book->title} untuk {$member->name} (eksemplar {$item->code}, {$days} hari)",
                    $book->id
                );

                return $loan;
            });
        } catch (Throwable $e) {
            Log::error('loan.walk_in_failed', ['error' => $e->getMessage(), 'by' => auth()->id()]);

            return back()->withInput()->with('error', __('Gagal mencatat peminjaman. Silakan coba lagi.'));
        }

        if ($result instanceof Loan) {
            Log::info('loan.walk_in', ['loan_id' => $result->id, 'by' => auth()->id()]);

            return redirect()->route('manage.circulation.index')->with('success', __('Peminjaman langsung dicatat: eksemplar :code dipinjam :name sampai :date.', [
                'code' => $result->bookItem->code,
                'name' => $result->user->name,
                'date' => $result->expires_at?->translatedFormat('d M Y') ?? '-',
            ]));
        }

        $failure = match ($result) {
            'fine' => __('Anggota ini masih punya denda belum lunas :amount. Denda harus dilunasi dulu.', ['amount' => BookBatch::formatRupiah($unpaidFine)]),
            'overdue' => __('Anggota ini masih punya buku yang terlambat dikembalikan.'),
            'queued' => __('Buku ini sudah diantre anggota lain.'),
            'max' => __('Anggota ini sudah mencapai batas peminjaman aktif/pending.'),
            'dup' => __('Anggota ini sudah meminjam atau mengajukan buku yang sama.'),
            'digital' => __('Buku digital tidak bisa dipinjam lewat meja petugas. Pindai buku yang punya eksemplar fisik.'),
            'unknown' => __('Kode eksemplar :code tidak ditemukan. Periksa barcode atau ketik ulang kodenya.', ['code' => $code]),
            'book_deleted' => __('Buku untuk eksemplar :code sudah dihapus dari katalog.', ['code' => $code]),
            'unusable' => __('Eksemplar :code ditandai rusak atau hilang, jadi tidak bisa dipinjam.', ['code' => $code]),
            default => __('Eksemplar :code sedang dipinjam atau dipesan anggota lain. Periksa di meja sirkulasi.', ['code' => $code]),
        };

        return back()->withInput()->with('error', $failure);
    }
}
