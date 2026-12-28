<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Reservation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReservationController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'book_id' => ['required', 'integer'],
            'format' => ['required', 'in:fisik,digital'],
        ]);

        $user = $request->user();
        $book = Book::withStock()->findOrFail((int) $data['book_id']);
        $format = $data['format'];

        if ($format === 'digital' ? ! $book->hasDigital() : ! $book->hasPhysical()) {
            return back()->with('error', __('Buku ini sudah tidak tersedia.'));
        }

        if ($user->unpaidFineTotal() > 0 || $user->hasOverdueLoan()) {
            return back()->with('error', __('Selesaikan denda atau buku yang terlambat sebelum mengantre.'));
        }

        if ($user->loans()->whereIn('status', ['pending', 'aktif'])->where('book_id', $book->id)->where('format', $format)->exists()) {
            return back()->with('error', __('Anda sudah mengajukan peminjaman buku ini.'));
        }

        if ($book->canBorrow($format) && ! Reservation::blocks($book, $format, $user->id)) {
            return back()->with('error', __('Buku ini masih tersedia, langsung pinjam saja.'));
        }

        if (Reservation::where('user_id', $user->id)->count() >= 3) {
            return back()->with('error', __('Maksimal 3 antrean per anggota.'));
        }

        Reservation::firstOrCreate(['user_id' => $user->id, 'book_id' => $book->id, 'format' => $format]);

        return back()->with('success', __('Anda masuk antrean. Kami kirim email saat giliran Anda tiba.'));
    }

    public function destroy(Request $request, Reservation $reservation): RedirectResponse
    {
        abort_unless($reservation->user_id === $request->user()->id, 403);
        $reservation->delete();

        return back()->with('success', __('Antrean dibatalkan.'));
    }
}
