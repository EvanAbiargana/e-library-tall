<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Category;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index(Request $request)
    {
        $books = Book::with(['category:id,name', 'reservations'])
            ->withStock()
            ->when($request->search, fn ($q, $s) => $q->where(
                fn ($w) => $w->where('title', 'like', "%{$s}%")->orWhere('author', 'like', "%{$s}%")->orWhere('isbn', 'like', "%{$s}%")->orWhere('ddc', 'like', "{$s}%")->orWhere('call_number', 'like', "%{$s}%")
            ))
            ->when($request->category_id, fn ($q, $id) => $q->where('category_id', $id))
            ->when($request->filled('ddc_class'), fn ($q) => $q->where('ddc', 'like', substr($request->string('ddc_class')->toString(), 0, 1).'%'))
            ->when($request->boolean('available'), fn ($q) => $q->where(
                // Eksemplar bebas, atau slot digital masih ada
                fn ($w) => $w->where(fn ($p) => $p->where('books.type', '!=', 'digital')->whereHas('items', fn ($i) => $i->free()))
                    ->orWhere(fn ($d) => $d->where('books.type', '!=', 'fisik')->whereRaw(
                        "books.digital_slots > (select count(*) from loans where loans.book_id = books.id and loans.format = 'digital' and loans.status = 'aktif' and loans.expires_at > ?)",
                        [now()]
                    ))
            ))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        $myLoanFormats = [];
        if (auth()->check() && auth()->user()->role === 'user') {
            $myLoanFormats = auth()->user()->loans()
                ->whereIn('status', ['pending', 'aktif'])
                ->get(['book_id', 'format'])
                ->groupBy('book_id')
                ->map(fn ($loans) => $loans->pluck('format')->all())
                ->all();
        }

        return view('welcome', [
            'books' => $books,
            'categories' => Category::orderBy('name')->get(),
            'myLoanFormats' => $myLoanFormats,
        ]);
    }
}
