<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index(Request $request)
    {
        $books = Book::with('category:id,name')
            ->withStock()
            ->when($request->search, fn ($q, $s) => $q->where(
                fn ($w) => $w->where('title', 'like', "%{$s}%")->orWhere('author', 'like', "%{$s}%")->orWhere('isbn', 'like', "%{$s}%")
            ))
            ->when($request->category_id, fn ($q, $id) => $q->where('category_id', $id))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        $myLoanBookIds = [];
        if (auth()->check() && auth()->user()->role === 'user') {
            Loan::expireOverdue();
            $myLoanBookIds = auth()->user()->loans()
                ->whereIn('status', ['pending', 'aktif'])
                ->pluck('book_id')
                ->all();
        }

        return view('welcome', [
            'books' => $books,
            'categories' => Category::orderBy('name')->get(),
            'myLoanBookIds' => $myLoanBookIds,
        ]);
    }
}
