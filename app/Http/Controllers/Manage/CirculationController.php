<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\BookItem;
use App\Models\Loan;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Meja sirkulasi: serah terima dan pengembalian buku fisik berdasarkan kode eksemplar.
 * Pemindai barcode bekerja seperti keyboard, jadi cukup mengisi kolom kode lalu menekan Enter.
 */
class CirculationController extends Controller
{
    public function index(Request $request): View
    {
        Loan::expireOverdue();

        $code = strtoupper(trim((string) $request->query('code', '')));
        $item = $code === '' ? null : BookItem::with('book:id,title,author')->firstWhere('code', $code);
        $loan = $item
            ? Loan::running()->with('user:id,name,email')->where('book_item_id', $item->id)->first()
            : null;

        return view('manage.circulation.index', [
            'code' => $code,
            'item' => $item,
            'loan' => $loan,
            'reserved' => Loan::reserved()
                ->with(['user:id,name', 'book:id,title', 'bookItem:id,code'])
                ->orderBy('loans.expires_at')->limit(20)->get(),
            'borrowed' => Loan::borrowed()
                ->with(['user:id,name', 'book:id,title', 'bookItem:id,code'])
                ->orderBy('loans.expires_at')->limit(20)->get(),
        ]);
    }

    public function handover(Loan $loan): RedirectResponse
    {
        $code = '';

        $result = DB::transaction(function () use ($loan, &$code) {
            $loan = Loan::with('bookItem:id,code')->whereKey($loan->id)->lockForUpdate()->firstOrFail();

            if (! $loan->isReserved()) {
                return 'invalid';
            }

            // Lama pinjam dihitung sejak buku diserahkan, bukan sejak disetujui
            $loan->update([
                'handed_over_at' => now(),
                'handed_over_by' => auth()->id(),
                'expires_at' => now()->addDays((int) $loan->duration_days),
            ]);

            $code = $loan->bookItem ? $loan->bookItem->code : '-';
            ActivityLog::record('handover_loan', "Serah terima eksemplar {$code} (peminjaman #{$loan->id})");

            return 'ok';
        });

        if ($result === 'invalid') {
            return back()->with('error', __('Peminjaman ini tidak bisa diserahkan. Mungkin sudah diserahkan, sudah berakhir, atau bukan buku fisik.'));
        }

        return redirect()->route('manage.circulation.index')
            ->with('success', __('Eksemplar :code diserahkan ke anggota.', ['code' => $code]));
    }

    public function returnBook(Request $request, Loan $loan): RedirectResponse
    {
        $data = $request->validate([
            'condition' => ['required', Rule::in(BookItem::CONDITIONS)],
        ]);

        $late = 0;
        $code = '';

        $result = DB::transaction(function () use ($loan, $data, &$late, &$code) {
            $loan = Loan::with('bookItem:id,code')->whereKey($loan->id)->lockForUpdate()->firstOrFail();

            if (! $loan->isBorrowed()) {
                return 'invalid';
            }

            $late = $loan->daysLate();

            // Dikembalikan sebelum jatuh tempo: akses berakhir sekarang. Terlambat: jatuh tempo tetap dicatat.
            $loan->update([
                'status' => 'kadaluarsa',
                'returned_at' => now(),
                'returned_by' => auth()->id(),
                'expires_at' => $loan->expires_at && $loan->expires_at->isFuture() ? now() : $loan->expires_at,
            ]);

            // Eksemplar rusak berat tidak boleh dipinjam lagi sampai diperbaiki admin
            BookItem::find($loan->book_item_id)?->applyChanges(
                ['condition' => $data['condition']] + ($data['condition'] === 'rusak_berat' ? ['status' => 'rusak'] : []),
                'returned',
                $loan,
            );

            $code = $loan->bookItem ? $loan->bookItem->code : '-';
            ActivityLog::record('return_loan', "Pengembalian eksemplar {$code} (peminjaman #{$loan->id}, kondisi {$data['condition']})");

            return 'ok';
        });

        if ($result === 'invalid') {
            return back()->with('error', __('Peminjaman ini tidak bisa dikembalikan. Mungkin belum diserahkan atau sudah dikembalikan.'));
        }

        $message = __('Eksemplar :code dikembalikan.', ['code' => $code]);

        if ($late > 0) {
            $message .= ' '.__('Terlambat :days hari.', ['days' => $late]);
        }

        if ($data['condition'] === 'rusak_berat') {
            $message .= ' '.__('Eksemplar rusak berat dan ditandai rusak, jadi tidak bisa dipinjam lagi.');
        }

        return redirect()->route('manage.circulation.index')->with('success', $message);
    }
}
