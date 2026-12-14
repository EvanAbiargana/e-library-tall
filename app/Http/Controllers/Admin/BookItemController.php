<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\BookBatch;
use App\Models\BookItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BookItemController extends Controller
{
    public function store(Request $request, Book $book): RedirectResponse
    {
        $data = $request->validate([
            'count' => ['required', 'integer', 'min:1', 'max:50'],
            'batch_id' => ['nullable', 'exists:book_batches,id'],
        ]);
        $count = (int) $data['count'];

        $batchId = (int) ($data['batch_id'] ?? 0);

        $book->addItems($count, $batchId > 0 ? BookBatch::find($batchId) : null);
        ActivityLog::record('create_item', "Menambahkan {$count} eksemplar: {$book->title}");

        return back()->with('success', __(':count eksemplar ditambahkan.', ['count' => $count]));
    }

    public function update(Request $request, BookItem $item): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(BookItem::STATUSES)],
            'condition' => ['required', Rule::in(BookItem::CONDITIONS)],
            'batch_id' => ['nullable', 'exists:book_batches,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $item->update($data);
        ActivityLog::record('update_item', "Mengubah eksemplar {$item->code} ({$item->status}, kondisi {$item->condition})");

        return back()->with('success', __('Eksemplar diperbarui.'));
    }

    public function destroy(BookItem $item): RedirectResponse
    {
        if ($item->loans()->where('status', 'aktif')->exists()) {
            return back()->with('error', __('Eksemplar ini sedang dipinjam dan tidak dapat dihapus.'));
        }

        $code = $item->code;
        $item->delete();
        ActivityLog::record('delete_item', "Menghapus eksemplar {$code}");

        return back()->with('success', __('Eksemplar dihapus.'));
    }
}
