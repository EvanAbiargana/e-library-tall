<?php

namespace App\Http\Controllers\Admin;

use App\DataTables\BooksDataTable;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\BookBatch;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class BookController extends Controller
{
    public function index(BooksDataTable $dataTable)
    {
        return $dataTable->render('admin.books.index', [
            'categories' => Category::orderBy('name')->get(),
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
        $validated = $request->validate($this->rules(creating: true));
        $data = Arr::except($validated, ['cover', 'file', 'copies', 'batch_id']);
        $copies = (int) ($validated['copies'] ?? 1);
        $batchId = (int) ($validated['batch_id'] ?? 0);
        $batch = $batchId > 0 ? BookBatch::find($batchId) : null;

        $coverPath = $filePath = null;

        try {
            $coverPath = $request->file('cover')->store('covers', 'public');
            $filePath = $request->file('file')->store('books', 'local');

            DB::transaction(function () use ($data, $request, $coverPath, $filePath, $copies, $batch) {
                $book = Book::create($data + [
                    'cover' => $coverPath,
                    'file_path' => $filePath,
                    'file_type' => strtolower($request->file('file')->getClientOriginalExtension()),
                ]);
                $book->addItems($copies, $batch);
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
            'categories' => Category::orderBy('name')->get(),
            'batches' => BookBatch::latest('id')->get(),
        ]);
    }

    public function update(Request $request, Book $book)
    {
        $validated = $request->validate($this->rules(creating: false));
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

        $cover = $book->cover;
        $file = $book->file_path;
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

        try {
            if ($cover) {
                Storage::disk('public')->delete($cover);
            }
            if ($file) {
                Storage::disk('local')->delete($file);
            }
        } catch (Throwable $e) {
            Log::warning('book.files_cleanup_failed', ['book_id' => $book->id, 'error' => $e->getMessage()]);
        }

        Log::info('book.deleted', ['title' => $title, 'by' => auth()->id()]);

        return back()->with('success', __('Buku dihapus.'));
    }

    private function rules(bool $creating): array
    {
        $rules = [
            'category_id' => ['required', 'exists:categories,id'],
            'title' => ['required', 'string', 'max:255'],
            'author' => ['required', 'string', 'max:255'],
            'publisher' => ['nullable', 'string', 'max:255'],
            'year' => ['nullable', 'integer', 'digits:4', 'min:1900', 'max:'.date('Y')],
            'description' => ['nullable', 'string'],
            'cover' => [$creating ? 'required' : 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'file' => [$creating ? 'required' : 'nullable', 'file', 'mimes:pdf,epub', 'max:20480'],
        ];

        if ($creating) {
            $rules['copies'] = ['nullable', 'integer', 'min:1', 'max:50'];
            $rules['batch_id'] = ['nullable', 'exists:book_batches,id'];
        }

        return $rules;
    }
}
