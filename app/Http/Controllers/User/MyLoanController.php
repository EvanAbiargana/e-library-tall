<?php

namespace App\Http\Controllers\User;

use App\DataTables\MyLoansDataTable;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class MyLoanController extends Controller
{
    public function index(MyLoansDataTable $dataTable)
    {
        Loan::expireOverdue();

        $unpaid = Loan::withFine()->where('loans.user_id', auth()->id())->whereNull('loans.fine_paid_at');

        return $dataTable->render('user.loans.index', [
            'unpaidFineTotal' => (int) (clone $unpaid)->sum(DB::raw(Loan::FINE_SQL)),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['book_id' => ['required', 'exists:books,id']]);
        $user = $request->user();

        try {
            Loan::expireOverdue();
            $result = DB::transaction(function () use ($user, $data) {
                // Kunci baris user supaya dua klik beruntun tidak melewati batas 3 pinjaman
                User::whereKey($user->id)->lockForUpdate()->first();

                $activeLoans = fn () => $user->loans()->whereIn('status', ['pending', 'aktif']);

                if ($activeLoans()->count() >= 3) {
                    return 'max';
                }
                if ($activeLoans()->where('book_id', $data['book_id'])->exists()) {
                    return 'dup';
                }
                // Pemeriksaan awal; yang menentukan tetap saat petugas menyetujui (dengan penguncian)
                if (! Book::withStock()->findOrFail((int) $data['book_id'])->isAvailable()) {
                    return 'no_stock';
                }

                $loan = Loan::create([
                    'user_id' => $user->id,
                    'book_id' => $data['book_id'],
                    'status' => 'pending',
                    'requested_at' => now(),
                ]);
                ActivityLog::record('request_loan', "Mengajukan peminjaman: {$loan->book->title}");

                return 'ok';
            });
        } catch (Throwable $e) {
            Log::error('myloan.store_failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return back()->with('error', __('Gagal memproses peminjaman. Silakan coba lagi.'));
        }

        if ($result === 'ok') {
            Log::info('loan.requested', ['book_id' => $data['book_id'], 'by' => $user->id]);
        }

        return match ($result) {
            'max' => back()->with('error', __('Anda sudah memiliki maksimal 3 peminjaman aktif/pending.')),
            'dup' => back()->with('error', __('Anda sudah mengajukan peminjaman buku ini.')),
            'no_stock' => back()->with('error', __('Semua eksemplar buku ini sedang dipinjam atau belum tersedia. Silakan coba lagi nanti.')),
            default => back()->with('success', __('Pengajuan terkirim. Tunggu persetujuan petugas.')),
        };
    }

    public function destroy(Loan $loan)
    {
        abort_unless($loan->user_id === auth()->id(), 403);

        try {
            $cancelled = DB::transaction(function () use ($loan) {
                $loan = Loan::whereKey($loan->id)->lockForUpdate()->first();

                if ($loan->status !== 'pending') {
                    return false;
                }

                $loan->update(['status' => 'dibatalkan']);
                ActivityLog::record('cancel_loan', "Membatalkan peminjaman: {$loan->book->title}");

                return true;
            });
        } catch (Throwable $e) {
            Log::error('myloan.cancel_failed', ['loan_id' => $loan->id, 'by' => auth()->id(), 'error' => $e->getMessage()]);

            return back()->with('error', __('Gagal membatalkan peminjaman. Silakan coba lagi.'));
        }

        if (! $cancelled) {
            return back()->with('error', __('Pengajuan yang sudah diproses tidak bisa dibatalkan.'));
        }

        Log::info('loan.cancelled', ['loan_id' => $loan->id, 'by' => auth()->id()]);

        return back()->with('success', __('Pengajuan dibatalkan.'));
    }
}
