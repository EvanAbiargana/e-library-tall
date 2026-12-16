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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
        $data = $request->validate($this->rules());

        $batch = DB::transaction(function () use ($data) {
            $batch = BookBatch::create($data + ['code' => BookBatch::nextCode()]);
            ActivityLog::record('create_batch', "Menambahkan batch pembelian: {$batch->code}");

            return $batch;
        });

        return back()->with('success', __('Batch :code ditambahkan.', ['code' => $batch->code]));
    }

    public function edit(BookBatch $batch): View
    {
        $batch->loadCount('items');

        return view('admin.batches.edit', [
            'batch' => $batch,
            // Isi batch: berapa eksemplar dari setiap judul
            'contents' => $batch->items()->with('book:id,title')->get()
                ->groupBy('book_id')
                ->map(fn ($items) => ['title' => $items->first()?->book->title, 'count' => $items->count()])
                ->sortBy('title'),
            // Buku digital murni tidak punya eksemplar fisik, jadi tidak ditawarkan
            'books' => Book::where('type', '!=', 'digital')->orderBy('title')->get(['id', 'title', 'author']),
        ]);
    }

    public function update(Request $request, BookBatch $batch): RedirectResponse
    {
        $data = $request->validate($this->rules());

        DB::transaction(function () use ($batch, $data) {
            $batch->update($data);
            ActivityLog::record('update_batch', "Mengubah batch pembelian: {$batch->code}");
        });

        return redirect()->route('admin.batches.edit', $batch)->with('success', __('Batch diperbarui.'));
    }

    /**
     * Menambah jumlah batch: eksemplar baru dari satu judul langsung dimasukkan ke batch ini.
     * Mengurangi jumlah dilakukan dengan menghapus eksemplar di halaman bukunya.
     */
    public function addItems(Request $request, BookBatch $batch): RedirectResponse
    {
        $data = $request->validate([
            'book_id' => ['required', Rule::exists('books', 'id')->whereNull('deleted_at')],
            'count' => ['required', 'integer', 'min:1', 'max:50'],
            'location' => ['nullable', 'string', 'max:100'],
        ]);

        $book = Book::findOrFail((int) $data['book_id']);

        if (! $book->hasPhysical()) {
            return back()->withInput()->with('error', __('Buku digital tidak memakai eksemplar fisik.'));
        }

        $count = (int) $data['count'];

        DB::transaction(function () use ($book, $batch, $count, $data) {
            $book->addItems($count, $batch, $data['location'] ?? null);
            ActivityLog::record('create_item', "Menambahkan {$count} eksemplar ke {$batch->code}: {$book->title}", $book->id);
        });

        return back()->with('success', __(':count eksemplar ditambahkan.', ['count' => $count]));
    }

    public function destroy(BookBatch $batch): RedirectResponse
    {
        if ($batch->items()->withTrashed()->exists()) {
            return back()->with('error', __('Batch ini masih punya eksemplar dan tidak dapat dihapus.'));
        }

        $code = $batch->code;
        $batch->delete();
        ActivityLog::record('delete_batch', "Menghapus batch pembelian: {$code}");

        return back()->with('success', __('Batch dihapus.'));
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(): array
    {
        return [
            'purchased_at' => ['required', 'date', 'before_or_equal:today'],
            'supplier' => ['nullable', 'string', 'max:150'],
            // Harga per eksemplar dalam rupiah, tanpa desimal
            'unit_price' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
