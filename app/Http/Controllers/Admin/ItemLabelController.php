<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\BookBatch;
use App\Models\BookItem;
use App\Support\BarcodeImage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;

class ItemLabelController extends Controller
{
    public function item(BookItem $item): View|RedirectResponse
    {
        $item->load('book:id,title');

        return $this->labels(collect([$item]), $item->code, route('admin.books.edit', $item->book_id), $item->book_id);
    }

    public function book(Book $book): View|RedirectResponse
    {
        $items = $book->items()->with('book:id,title')->orderBy('code')->get();

        return $this->labels($items, $book->title, route('admin.books.edit', $book), $book->id);
    }

    public function batch(BookBatch $batch): View|RedirectResponse
    {
        $items = $batch->items()->with('book:id,title')->orderBy('book_id')->orderBy('code')->get();

        return $this->labels($items, $batch->code, route('admin.batches.index'));
    }

    /**
     * @param  Collection<int, BookItem>  $items
     */
    private function labels(Collection $items, string $name, string $backUrl, ?int $bookId = null): View|RedirectResponse
    {
        if ($items->isEmpty()) {
            return back()->with('error', __('Tidak ada eksemplar untuk dicetak.'));
        }

        ActivityLog::record('print_label', "Mencetak {$items->count()} label: {$name}", $bookId);

        // Bawaan QR code (2D); ?type=1d untuk pemindai laser yang hanya membaca barcode garis
        $qr = request()->query('type') !== '1d';

        return view('admin.labels.print', [
            'qr' => $qr,
            'labels' => $items->map(fn (BookItem $item) => [
                'code' => $item->code,
                'title' => $item->book->title,
                'location' => $item->location,
                'barcode' => $qr ? BarcodeImage::qrDataUri($item->code) : BarcodeImage::dataUri($item->code),
            ]),
            'backUrl' => $backUrl,
        ]);
    }
}
