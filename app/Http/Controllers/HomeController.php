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
                fn ($w) => $w->where('title', 'like', "%{$s}%")->orWhere('author', 'like', "%{$s}%")->orWhere('isbn', 'like', "%{$s}%")
            ))
            ->when($request->category_id, fn ($q, $id) => $q->where('category_id', $id))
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
