<?php

namespace App\Http\Controllers\Admin;

use App\DataTables\BooksDataTable;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\BookBatch;
use App\Models\Category;
use App\Rules\Isbn;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

class BookController extends Controller
{
    public function index(BooksDataTable $dataTable)
    {
        return $dataTable->render('admin.books.index', [
            'categories' => Category::orderBy('name')->get(),
        ]);
    }

    /**
     * Ringkasan satu buku untuk panel detail di halaman kelola buku (dimuat lewat AJAX).
     */
    public function detail(Book $book): View
    {
        $book->load('category:id,name');

        $items = $book->items()
            ->with(['batch:id,code', 'loans' => fn ($query) => $query->running()->with('user:id,name')])
            ->orderBy('code')
            ->get();

        $usable = $items->where('status', 'tersedia');

        return view('admin.books._detail', [
            'book' => $book,
            'items' => $items,
            'stats' => [
                'total' => $items->count(),
                'free' => $usable->filter(fn ($item) => $item->loans->isEmpty())->count(),
                'held' => $items->filter(fn ($item) => $item->loans->isNotEmpty())->count(),
                'rusak' => $items->where('status', 'rusak')->count(),
                'hilang' => $items->where('status', 'hilang')->count(),
                'loans' => $book->loans()->count(),
                'pending' => $book->loans()->where('status', 'pending')->count(),
                'aktif' => $book->loans()->where('status', 'aktif')->count(),
            ],
            'loans' => $book->loans()->with(['user:id,name', 'bookItem:id,code'])->latest('id')->limit(10)->get(),
        ]);
    }

    public function create()
    {
        return view('admin.books.create', [
            'categories' => Category::orderBy('name')->get(),
            'batches' => BookBatch::latest('id')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->normalizeIsbn($request);

        $validated = $request->validate($this->rules($request));
        $data = Arr::except($validated, ['cover', 'file', 'copies', 'batch_id']);
        $data['type'] = $validated['type'] ?? 'keduanya';
        // Buku digital murni tidak punya eksemplar fisik
        $copies = $data['type'] === 'digital' ? 0 : (int) ($validated['copies'] ?? 1);
        $batchId = (int) ($validated['batch_id'] ?? 0);
        $batch = $batchId > 0 ? BookBatch::find($batchId) : null;

        $coverPath = $filePath = null;

        try {
            $coverPath = $request->file('cover')->store('covers', 'public');
            $filePath = $request->file('file')?->store('books', 'local');

            DB::transaction(function () use ($data, $request, $coverPath, $filePath, $copies, $batch) {
                $book = Book::create($data + [
                    'cover' => $coverPath,
                    'file_path' => $filePath,
                    'file_type' => $filePath ? strtolower($request->file('file')->getClientOriginalExtension()) : null,
                ]);

                if ($copies > 0) {
                    $book->addItems($copies, $batch);
                }
                ActivityLog::record('create_book', "Menambahkan buku: {$book->title} ({$copies} eksemplar)");
            });
        } catch (Throwable $e) {
            if ($coverPath) {
                Storage::disk('public')->delete($coverPath);
            }
            if ($filePath) {
                Storage::disk('local')->delete($filePath);
            }

            Log::error('book.store_failed', ['error' => $e->getMessage(), 'by' => auth()->id()]);

            return back()->withInput()->with('error', __('Gagal menambahkan buku. Silakan coba lagi.'));
        }

        Log::info('book.created', ['title' => $data['title'], 'by' => auth()->id()]);

        return redirect()->route('admin.books.index')->with('success', __('Buku ditambahkan.'));
    }

    public function edit(Book $book)
    {
        return view('admin.books.edit', [
            'book' => $book,
            'items' => $book->items()
                ->with(['loans' => fn ($query) => $query->where('status', 'aktif')->with('user:id,name')])
                ->orderBy('code')
                ->get(),
            'trashedItems' => $book->items()->onlyTrashed()->orderBy('code')->get(),
            'categories' => Category::orderBy('name')->get(),
            'batches' => BookBatch::latest('id')->get(),
        ]);
    }

    public function update(Request $request, Book $book)
    {
        $this->normalizeIsbn($request);

        $validated = $request->validate($this->rules($request, $book->type, filled($book->file_path), $book->id));
        $data = Arr::except($validated, ['cover', 'file']);

        $newCover = $newFile = $oldCover = $oldFile = null;

        if ($request->hasFile('cover')) {
            $oldCover = $book->cover;
            $newCover = $request->file('cover')->store('covers', 'public');
            $data['cover'] = $newCover;
        }

        if ($request->hasFile('file')) {
            $oldFile = $book->file_path;
            $newFile = $request->file('file')->store('books', 'local');
            $data['file_path'] = $newFile;
            $data['file_type'] = strtolower($request->file('file')->getClientOriginalExtension());
        }

        try {
            DB::transaction(function () use ($book, $data) {
                $book->update($data);
                ActivityLog::record('update_book', "Mengubah buku: {$book->title}");
            });
        } catch (Throwable $e) {
            if ($newCover) {
                Storage::disk('public')->delete($newCover);
            }
            if ($newFile) {
                Storage::disk('local')->delete($newFile);
            }
            throw $e;
        }

        if ($oldCover) {
            Storage::disk('public')->delete($oldCover);
        }
        if ($oldFile) {
            Storage::disk('local')->delete($oldFile);
        }

        Log::info('book.updated', ['book_id' => $book->id, 'by' => auth()->id()]);

        return redirect()->route('admin.books.index')->with('success', __('Buku diperbarui.'));
    }

    public function destroy(Book $book)
    {
        if ($book->loans()->whereIn('status', ['pending', 'aktif'])->exists()) {
            return back()->with('error', __('Buku ini masih memiliki peminjaman pending/aktif.'));
        }

        $title = $book->title;

        try {
            DB::transaction(function () use ($book, $title) {
                ActivityLog::record('delete_book', "Menghapus buku: {$title}");
                $book->delete();
            });
        } catch (Throwable $e) {
            Log::error('book.delete_failed', ['book_id' => $book->id, 'by' => auth()->id(), 'error' => $e->getMessage()]);

            return back()->with('error', __('Gagal menghapus buku. Silakan coba lagi.'));
        }

        // Cover dan file buku sengaja tidak dihapus: bukunya masih bisa dipulihkan
        Log::info('book.deleted', ['title' => $title, 'by' => auth()->id()]);

        return back()->with('success', __('Buku dihapus.'));
    }

    public function restore(Book $book): RedirectResponse
    {
        DB::transaction(function () use ($book) {
            $book->restore();
            ActivityLog::record('restore_book', "Memulihkan buku: {$book->title}", $book->id);
        });

        return back()->with('success', __('Buku dipulihkan.'));
    }

    /**
     * Buang tanda hubung dan spasi dari ISBN sebelum divalidasi dan disimpan.
     */
    private function normalizeIsbn(Request $request): void
    {
        if ($request->has('isbn')) {
            $request->merge(['isbn' => Isbn::normalize($request->input('isbn'))]);
        }
    }

    /**
     * Saat menambah buku, cukup kirim $request. Saat mengubah buku, kirim jenis dan status file
     * buku yang sekarang serta id-nya (supaya ISBN buku itu sendiri tidak dianggap kembar).
     */
    private function rules(Request $request, string $currentType = 'keduanya', bool $hasFile = false, ?int $ignoreId = null): array
    {
        $creating = $ignoreId === null;
        $type = $request->input('type', $currentType);

        // Buku fisik tidak punya file. Buku digital/keduanya wajib punya, kecuali file lama sudah ada.
        $needsFile = $type !== 'fisik' && ! $hasFile;

        $rules = [
            'category_id' => ['required', 'exists:categories,id'],
            'title' => ['required', 'string', 'max:255'],
            'author' => ['required', 'string', 'max:255'],
            'isbn' => ['nullable', new Isbn, Rule::unique('books', 'isbn')->ignore($ignoreId)],
            'type' => ['sometimes', 'required', Rule::in(Book::TYPES)],
            'publisher' => ['nullable', 'string', 'max:255'],
            'year' => ['nullable', 'integer', 'digits:4', 'min:1900', 'max:'.date('Y')],
            'description' => ['nullable', 'string'],
            'ddc' => ['nullable', 'string', 'max:20'],
            'call_number' => ['nullable', 'string', 'max:50'],
            'digital_slots' => ['sometimes', 'required', 'integer', 'min:1', 'max:1000'],
            'cover' => [$creating ? 'required' : 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'file' => [$needsFile ? 'required' : 'nullable', 'file', 'mimes:pdf,epub', 'max:20480'],
        ];

        if ($type === 'fisik') {
            $rules['file'][] = 'prohibited';
        }

        if ($creating) {
            $rules['copies'] = ['nullable', 'integer', 'min:1', 'max:50'];
            $rules['batch_id'] = ['nullable', 'exists:book_batches,id'];
        }

        return $rules;
    }
}
