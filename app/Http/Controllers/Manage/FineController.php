<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\BookBatch;
use App\Models\Loan;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Daftar denda peminjaman buku fisik. Denda dicatat saat pengembalian (lihat CirculationController),
 * di sini petugas melihat yang belum dibayar dan menandainya lunas setelah menerima pembayaran.
 */
class FineController extends Controller
{
    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), ['unpaid', 'paid', 'all'], true) ? $request->query('status') : 'unpaid';
        $search = trim((string) $request->query('q', ''));

        $base = Loan::withFine();

        $fines = (clone $base)
            ->with(['user:id,name,email', 'book:id,title', 'bookItem:id,code'])
            ->when($status === 'unpaid', fn ($q) => $q->whereNull('loans.fine_paid_at'))
            ->when($status === 'paid', fn ($q) => $q->whereNotNull('loans.fine_paid_at'))
            ->when($search !== '', fn ($q) => $q->whereHas('user', fn ($u) => $u
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->latest('loans.returned_at')
            ->paginate(15)
            ->withQueryString();

        return view('manage.fines.index', [
            'fines' => $fines,
            'status' => $status,
            'search' => $search,
            'unpaidCount' => (clone $base)->whereNull('loans.fine_paid_at')->count(),
            'unpaidTotal' => (int) (clone $base)->whereNull('loans.fine_paid_at')->sum(DB::raw(Loan::FINE_SQL)),
            'paidTotal' => (int) (clone $base)->whereNotNull('loans.fine_paid_at')->sum(DB::raw(Loan::FINE_SQL)),
        ]);
    }

    public function pay(Loan $loan): RedirectResponse
    {
        $result = DB::transaction(function () use ($loan) {
            $loan = Loan::with('user:id,name')->whereKey($loan->id)->lockForUpdate()->firstOrFail();

            if (! $loan->hasUnpaidFine()) {
                return null;
            }

            $loan->update(['fine_paid_at' => now(), 'fine_paid_by' => auth()->id()]);
            ActivityLog::record('pay_fine', "Denda peminjaman #{$loan->id} lunas (".BookBatch::formatRupiah($loan->totalFine()).", {$loan->user->name})");

            return $loan;
        });

        if ($result === null) {
            return back()->with('error', __('Denda ini tidak ada atau sudah dilunasi.'));
        }

        return back()->with('success', __('Denda :name sebesar :amount ditandai lunas.', [
            'name' => $result->user->name,
            'amount' => BookBatch::formatRupiah($result->totalFine()),
        ]));
    }
}
