<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\BookBatch;
use App\Models\BookItem;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BookItemController extends Controller
{
    public function store(Request $request, Book $book): RedirectResponse
    {
        if (! $book->hasPhysical()) {
            return back()->with('error', __('Buku digital tidak memakai eksemplar fisik.'));
        }

        $data = $request->validate([
            'count' => ['required', 'integer', 'min:1', 'max:50'],
            'batch_id' => ['nullable', 'exists:book_batches,id'],
            'location' => ['nullable', 'string', 'max:100'],
        ]);
        $count = (int) $data['count'];

        $batchId = (int) ($data['batch_id'] ?? 0);

        $book->addItems($count, $batchId > 0 ? BookBatch::find($batchId) : null, $data['location'] ?? null);
        ActivityLog::record('create_item', "Menambahkan {$count} eksemplar: {$book->title}");

        return back()->with('success', __(':count eksemplar ditambahkan.', ['count' => $count]));
    }

    public function update(Request $request, BookItem $item): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(BookItem::STATUSES)],
            'condition' => ['required', Rule::in(BookItem::CONDITIONS)],
            'batch_id' => ['nullable', 'exists:book_batches,id'],
            'location' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        // Eksemplar yang sedang dipesan atau dipinjam tidak boleh diubah jadi rusak/hilang dari sini.
        // Pengembalian (dengan kondisi) dan laporan hilang dicatat lewat meja sirkulasi, supaya
        // peminjamannya ikut ditutup dan dendanya tercatat.
        if ($data['status'] !== $item->status && $item->loans()->running()->exists()) {
            return back()->with('error', __('Eksemplar ini sedang dipesan atau dipinjam. Statusnya tidak bisa diubah sebelum dikembalikan atau ditandai hilang di meja sirkulasi.'));
        }

        $item->applyChanges($data);
        ActivityLog::record('update_item', "Mengubah eksemplar {$item->code} ({$item->status}, kondisi {$item->condition})");

        return back()->with('success', __('Eksemplar diperbarui.'));
    }

    public function destroy(BookItem $item): RedirectResponse
    {
        if ($item->loans()->where('status', 'aktif')->exists() || $item->loans()->running()->exists()) {
            return back()->with('error', __('Eksemplar ini sedang dipinjam dan tidak dapat dihapus.'));
        }

        $code = $item->code;
        $item->delete();
        ActivityLog::record('delete_item', "Menghapus eksemplar {$code}", $item->book_id);

        return back()->with('success', __('Eksemplar dihapus.'));
    }

    public function restore(BookItem $item): RedirectResponse
    {
        // Eksemplar milik buku yang terhapus ikut kembali saat bukunya dipulihkan
        if ($item->book->trashed()) {
            return back()->with('error', __('Pulihkan bukunya dulu.'));
        }

        $item->restore();
        ActivityLog::record('restore_item', "Memulihkan eksemplar {$item->code}", $item->book_id);

        return back()->with('success', __('Eksemplar dipulihkan.'));
    }

    public function show(BookItem $item): View
    {
        $item->load([
            'book:id,title,author',
            'batch:id,code',
            'logs' => fn ($logs) => $logs->latest('id')->with(['user:id,name', 'loan.user:id,name']),
            'loans' => fn ($loans) => $loans->latest('id')->with('user:id,name'),
        ]);

        return view('admin.items.show', ['item' => $item]);
    }
}
