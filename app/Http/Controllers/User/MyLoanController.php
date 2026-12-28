<?php

namespace App\Http\Controllers\User;

use App\DataTables\MyLoansDataTable;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\BookBatch;
use App\Models\Loan;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

class MyLoanController extends Controller
{
    public function index(Request $request, MyLoansDataTable $dataTable)
    {
        $user = $request->user();
        abort_if($user === null, 403);

        return $dataTable->render('user.loans.index', [
            'unpaidFineTotal' => $user->unpaidFineTotal(),
            'reservations' => Reservation::with('book:id,title')->where('user_id', $user->id)->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request)
    {
        // Buku yang sudah dihapus (soft delete) harus ditolak di sini, bukan lolos ke findOrFail di dalam
        // try/catch (yang tampil sebagai "Gagal memproses" dan mengotori log). Halaman katalog tidak
        // menampilkan $errors, jadi penolakan disampaikan lewat pesan flash.
        $validator = Validator::make($request->all(), [
            'book_id' => ['required', Rule::exists('books', 'id')->whereNull('deleted_at')],
            'format' => ['nullable', 'in:fisik,digital'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->with('error', __('Buku ini sudah tidak tersedia.'));
        }

        $data = $validator->validated();
        $user = $request->user();
        $unpaidFine = 0;

        try {
            Loan::expireOverdue();
            $result = DB::transaction(function () use ($user, $data, &$unpaidFine) {
                // Kunci baris user supaya dua klik beruntun tidak melewati batas 3 pinjaman
                User::whereKey($user->id)->lockForUpdate()->first();

                // Denda yang belum lunas menghalangi pengajuan baru
                $unpaidFine = $user->unpaidFineTotal();

                if ($unpaidFine > 0) {
                    return 'fine';
                }

                if ($user->hasOverdueLoan()) {
                    return 'overdue';
                }

                $activeLoans = fn () => $user->loans()->whereIn('status', ['pending', 'aktif']);

                if ($activeLoans()->count() >= $user->maxLoans()) {
                    return 'max';
                }
                $book = Book::withStock()->findOrFail((int) $data['book_id']);
                $format = $data['format'] ?? ($book->hasPhysical() ? 'fisik' : 'digital');
                if ($activeLoans()->where('book_id', $book->id)->where('format', $format)->exists()) {
                    return 'dup';
                }
                // Pemeriksaan awal; yang menentukan tetap saat petugas menyetujui (dengan penguncian)
                if (! $book->canBorrow($format) || Reservation::blocks($book, $format, $user->id)) {
                    return 'no_stock';
                }

                $loan = Loan::create([
                    'user_id' => $user->id,
                    'book_id' => $data['book_id'],
                    'format' => $format,
                    'status' => 'pending',
                    'requested_at' => now(),
                ]);
                Reservation::where('user_id', $user->id)->where('book_id', $book->id)->where('format', $format)->delete();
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
            'fine' => back()->with('error', __('Anda masih punya denda belum lunas :amount. Lunasi dulu ke petugas sebelum meminjam lagi.', ['amount' => BookBatch::formatRupiah($unpaidFine)])),
            'overdue' => back()->with('error', __('Anda masih punya buku yang terlambat dikembalikan. Kembalikan dulu sebelum meminjam lagi.')),
            'max' => back()->with('error', __('Anda sudah memiliki maksimal :max peminjaman aktif/pending.', ['max' => $user->maxLoans()])),
            'dup' => back()->with('error', __('Anda sudah mengajukan peminjaman buku ini.')),
            'no_stock' => back()->with('error', __('Format yang dipilih sedang penuh atau tidak tersedia. Silakan coba lagi nanti.')),
            default => back()->with('success', __('Pengajuan terkirim. Tunggu persetujuan petugas.')),
        };
    }

    public function renew(Loan $loan): RedirectResponse
    {
        abort_unless($loan->user_id === auth()->id(), 403);

        $renewed = DB::transaction(function () use ($loan) {
            $loan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();

            if (! $loan->canRenew() || $loan->expires_at === null) {
                return false;
            }

            $loan->update([
                'expires_at' => $loan->expires_at->copy()->addDays((int) $loan->duration_days),
                'renew_count' => $loan->renew_count + 1,
                'last_reminded_at' => null,
            ]);
            ActivityLog::record('renew_loan', "Memperpanjang peminjaman #{$loan->id}");

            return true;
        });

        return $renewed
            ? back()->with('success', __('Pinjaman diperpanjang.'))
            : back()->with('error', __('Pinjaman ini tidak bisa diperpanjang.'));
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
