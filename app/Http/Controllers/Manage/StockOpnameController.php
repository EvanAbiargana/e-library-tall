<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Stock opname: mencocokkan eksemplar yang tercatat dengan yang benar-benar ada di rak.
 * Seperti meja sirkulasi, pemindai barcode bekerja seperti keyboard: isi kode lalu Enter.
 */
class StockOpnameController extends Controller
{
    public function index(): View
    {
        Loan::expireOverdue();

        return view('manage.opname.index', [
            'opnames' => StockOpname::with('starter:id,name')->latest('started_at')->latest('id')->paginate(10),
            'running' => StockOpname::running()->first(),
            'locations' => BookItem::query()
                ->whereNotNull('location')->where('location', '!=', '')
                ->distinct()->orderBy('location')->pluck('location'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:120'],
            'location' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $location = trim((string) ($data['location'] ?? ''));
        $title = trim((string) ($data['title'] ?? ''));

        $opname = DB::transaction(function () use ($data, $location, $title) {
            if (StockOpname::running()->lockForUpdate()->exists()) {
                return 'running';
            }

            $opname = StockOpname::create([
                'title' => $title !== '' ? $title : __('Stock opname').' '.now()->translatedFormat('d M Y'),
                'location' => $location !== '' ? $location : null,
                'notes' => $data['notes'] ?? null,
                'status' => 'berjalan',
                'started_by' => auth()->id(),
                'started_at' => now(),
            ]);

            if ($opname->snapshot() === 0) {
                $opname->delete();

                return 'empty';
            }

            ActivityLog::record('start_opname', "Memulai stock opname: {$opname->title}");

            return $opname;
        });

        if ($opname === 'running') {
            return back()->with('error', __('Masih ada stock opname yang berjalan. Selesaikan dulu sebelum memulai yang baru.'));
        }

        if ($opname === 'empty') {
            return back()->withInput()->with('error', __('Tidak ada eksemplar yang bisa dicocokkan untuk cakupan ini.'));
        }

        return redirect()->route('manage.opname.show', $opname);
    }

    public function show(Request $request, StockOpname $opname): View
    {
        Loan::expireOverdue();

        $filter = in_array($request->query('filter'), StockOpname::RESULTS, true) ? (string) $request->query('filter') : 'missing';

        return view('manage.opname.show', [
            'opname' => $opname->load(['starter:id,name', 'finisher:id,name']),
            'filter' => $filter,
            'counts' => $opname->counts(),
            'rows' => $opname->rowsFor($filter)
                ->with(['bookItem.book:id,title', 'scanner:id,name'])
                ->orderBy('stock_opname_items.id')
                ->paginate(25)
                ->withQueryString(),
        ]);
    }

    public function scan(Request $request, StockOpname $opname): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:100']]);
        $code = strtoupper(trim($data['code']));

        if (! $opname->isRunning()) {
            return back()->with('error', __('Stock opname ini sudah selesai.'));
        }

        $item = BookItem::firstWhere('code', $code);

        if (! $item) {
            return back()->with('error', __('Kode :code tidak dikenal.', ['code' => $code]));
        }

        $message = DB::transaction(function () use ($opname, $item, $code) {
            $row = StockOpnameItem::where('stock_opname_id', $opname->id)
                ->where('book_item_id', $item->id)->lockForUpdate()->first();

            if ($row?->scanned_at !== null) {
                return ['error', __('Eksemplar :code sudah dipindai.', ['code' => $code])];
            }

            $scan = ['scanned_at' => now(), 'scanned_by' => auth()->id()];

            if ($row) {
                $row->update($scan);
                $note = '';
            } else {
                // Tidak ada di daftar awal: lokasi lain, atau sebelumnya berstatus hilang
                StockOpnameItem::create($scan + [
                    'stock_opname_id' => $opname->id, 'book_item_id' => $item->id, 'expected' => false,
                ]);
                $note = $item->status === 'hilang'
                    ? ' '.__('Eksemplar ini berstatus hilang di sistem, tetapi ditemukan. Ubah statusnya di data eksemplar.')
                    : ' '.__('Eksemplar ini tidak ada di daftar awal, dicatat sebagai di luar daftar.');
            }

            if ($item->loans()->running()->exists()) {
                $note .= ' '.__('Perhatian: sistem mencatat eksemplar ini sedang dipinjam.');
            }

            return ['success', __('Eksemplar :code ditemukan.', ['code' => $code]).$note];
        });

        return back()->with($message[0], $message[1]);
    }

    public function finish(Request $request, StockOpname $opname): RedirectResponse
    {
        $markMissing = $request->boolean('mark_missing');

        $summary = DB::transaction(function () use ($opname, $markMissing) {
            $opname = StockOpname::whereKey($opname->id)->lockForUpdate()->firstOrFail();

            if (! $opname->isRunning()) {
                return null;
            }

            $summary = $opname->finish(auth()->user(), $markMissing);
            ActivityLog::record('finish_opname', sprintf(
                'Menyelesaikan stock opname: %s (ditemukan %d, dipinjam %d, belum ditemukan %d, di luar daftar %d, ditandai hilang %d)',
                $opname->title, $summary['found'], $summary['on_loan'], $summary['missing'], $summary['unexpected'], $summary['marked_lost'],
            ));

            return $summary;
        });

        if ($summary === null) {
            return back()->with('error', __('Stock opname ini sudah selesai.'));
        }

        $message = __('Stock opname selesai. :missing eksemplar belum ditemukan.', ['missing' => $summary['missing']]);

        if ($summary['marked_lost'] > 0) {
            $message .= ' '.__(':count eksemplar ditandai hilang.', ['count' => $summary['marked_lost']]);
        }

        return redirect()->route('manage.opname.show', $opname)->with('success', $message);
    }
}
