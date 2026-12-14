<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\BookBatch;
use App\Models\BookItem;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BookBatchController extends Controller
{
    public function index(): View
    {
        // Jumlah eksemplar per batch, total dan per kondisi (baru_count, baik_count, dst.)
        $counts = ['items'];

        foreach (BookItem::CONDITIONS as $condition) {
            $counts["items as {$condition}_count"] = fn ($items) => $items->where('condition', $condition);
        }

        return view('admin.batches.index', [
            'batches' => BookBatch::withCount($counts)->latest('purchased_at')->latest('id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'purchased_at' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $batch = DB::transaction(function () use ($data) {
            $batch = BookBatch::create($data + ['code' => BookBatch::nextCode()]);
            ActivityLog::record('create_batch', "Menambahkan batch pembelian: {$batch->code}");

            return $batch;
        });

        return back()->with('success', __('Batch :code ditambahkan.', ['code' => $batch->code]));
    }

    public function destroy(BookBatch $batch): RedirectResponse
    {
        if ($batch->items()->exists()) {
            return back()->with('error', __('Batch ini masih punya eksemplar dan tidak dapat dihapus.'));
        }

        $code = $batch->code;
        $batch->delete();
        ActivityLog::record('delete_batch', "Menghapus batch pembelian: {$code}");

        return back()->with('success', __('Batch dihapus.'));
    }
}
