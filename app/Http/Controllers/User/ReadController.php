<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Loan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ReadController extends Controller
{
    public function show(Loan $loan)
    {
        abort_unless($loan->user_id === auth()->id(), 403);

        if (! $loan->isReadable()) {
            return redirect()->route('my-loans.index')->with('error', __('Akses baca buku ini sudah berakhir.'));
        }

        $loan->load('book');

        if ($loan->book->trashed()) {
            return redirect()->route('my-loans.index')->with('error', __('Buku ini sudah tidak tersedia.'));
        }

        if (! $loan->book->hasDigital() || blank($loan->book->file_path)) {
            return redirect()->route('my-loans.index')->with('error', __('Buku ini tidak memiliki versi digital.'));
        }

        ActivityLog::record('read_book', "Membaca buku: {$loan->book->title}", $loan->book_id);

        return view('user.read', compact('loan'));
    }

    public function stream(Request $request, Loan $loan)
    {
        abort_unless($loan->user_id === auth()->id(), 403);
        abort_unless($loan->isReadable(), 403);

        abort_if(
            in_array($request->header('Sec-Fetch-Dest'), ['document', 'iframe', 'embed', 'object'], true),
            403,
            'Buka buku lewat halaman baca.'
        );

        abort_if($loan->book->trashed(), 404, 'Buku ini sudah tidak tersedia.');

        $path = $loan->book->file_path;

        if (! $loan->book->hasDigital() || $path === null) {
            abort(404, 'Buku ini tidak memiliki versi digital.');
        }

        abort_unless(Storage::disk('local')->exists($path), 404, 'File tidak ditemukan.');

        return Storage::disk('local')->response($path, null, [
            'Content-Type' => self::contentTypeFor($loan->book->file_type),
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Tipe isi mengikuti jenis file buku. File yang jenisnya tidak dikenal dikirim sebagai
     * biner umum, bukan dipaksa menjadi PDF.
     */
    private static function contentTypeFor(?string $fileType): string
    {
        return match ($fileType) {
            'pdf' => 'application/pdf',
            'epub' => 'application/epub+zip',
            default => 'application/octet-stream',
        };
    }
}
