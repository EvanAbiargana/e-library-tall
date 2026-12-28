<?php

namespace App\Http\Controllers\Manage;

use App\DataTables\LoansDataTable;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Loan;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

class LoanController extends Controller
{
    public function index(LoansDataTable $dataTable)
    {
        return $dataTable->render('manage.loans.index');
    }

    public function update(Request $request, Loan $loan)
    {
        $data = $request->validate([
            'action' => ['required', 'in:approve,reject'],
            'duration_days' => ['required_if:action,approve', 'nullable', 'in:3,7,14'],
        ]);

        try {
            $result = DB::transaction(function () use ($loan, $data) {
                $loan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
                if ($loan->status !== 'pending') {
                    return 'processed';
                }

                if ($data['action'] === 'reject') {
                    $loan->update(['status' => 'ditolak']);
                    ActivityLog::record('reject_loan', "Menolak peminjaman #{$loan->id}");

                    return 'ok';
                }

                if ($loan->user->hasOverdueLoan()) {
                    return 'overdue';
                }

                if (! $loan->approve(auth()->user(), (int) $data['duration_days'])) {
                    return 'no_stock';
                }
                ActivityLog::record('approve_loan', "Menyetujui peminjaman #{$loan->id} ({$data['duration_days']} hari, ".($loan->bookItem ? "eksemplar {$loan->bookItem->code}" : 'buku digital').')');

                return 'ok';
            });
        } catch (Throwable $e) {
            Log::error('loan.update_failed', ['loan_id' => $loan->id, 'error' => $e->getMessage()]);

            return back()->with('error', __('Gagal memproses peminjaman. Silakan coba lagi.'));
        }

        if ($result === 'processed') {
            return back()->with('error', __('Peminjaman ini sudah diproses sebelumnya.'));
        }

        if ($result === 'overdue') {
            return back()->with('error', __('Anggota ini masih punya buku yang terlambat dikembalikan.'));
        }

        if ($result === 'no_stock') {
            return back()->with('error', __('Eksemplar atau slot digital untuk buku ini sedang penuh. Tunggu peminjaman lain berakhir.'));
        }

        Log::info('loan.processed', ['loan_id' => $loan->id, 'action' => $data['action'], 'by' => auth()->id()]);

        return back()->with('success', __('Peminjaman diperbarui.'));
    }

    public function overrideForm(Loan $loan)
    {
        $loan->load(['user:id,name,email', 'book:id,title', 'approver:id,name']);

        return view('manage.loans.override', compact('loan'));
    }

    public function override(Request $request, Loan $loan)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(Loan::STATUSES)],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:365', 'required_if:status,aktif'],
            'expires_at' => ['nullable', 'date'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $result = DB::transaction(function () use ($loan, $data) {
            $loan = Loan::with(['user:id,name', 'book:id,title,type'])
                ->whereKey($loan->id)
                ->lockForUpdate()
                ->firstOrFail();

            $before = $this->snapshot($loan);

            // Satu user tidak boleh punya dua pinjaman pending/aktif untuk buku yang sama
            if (in_array($data['status'], ['pending', 'aktif'], true)
                && Loan::where('user_id', $loan->user_id)
                    ->where('book_id', $loan->book_id)
                    ->where('format', $loan->format)
                    ->whereIn('status', ['pending', 'aktif'])
                    ->whereKeyNot($loan->id)
                    ->exists()) {
                return 'duplicate';
            }

            if ($data['status'] === 'kadaluarsa' && ! $loan->approved_at) {
                return 'never_approved';
            }

            $changes = ['status' => $data['status']];

            if ($data['status'] === 'aktif') {
                $approvedAt = $loan->approved_at ?? now();
                $expiresAt = ! empty($data['expires_at'])
                    ? Carbon::parse($data['expires_at'])
                    : $approvedAt->copy()->addDays((int) $data['duration_days']);

                if ($expiresAt->isPast()) {
                    return 'past';
                }

                // Dari status lain menjadi aktif: serah terima dan pengembalian dimulai dari awal
                if ($loan->status !== 'aktif') {
                    $changes += ['handed_over_at' => null, 'handed_over_by' => null, 'returned_at' => null, 'returned_by' => null];
                }

                // Dari status lain menjadi aktif: ambil satu eksemplar bebas
                if ($loan->status !== 'aktif' && $loan->format === 'digital' && ! $loan->book->claimDigitalSlot()) {
                    return 'no_stock';
                }

                if ($loan->status !== 'aktif' && $loan->format === 'fisik') {
                    $item = $loan->book->claimFreeItem();

                    if (! $item) {
                        return 'no_stock';
                    }

                    $changes['book_item_id'] = $item->id;
                }

                $changes += [
                    'duration_days' => (int) $data['duration_days'],
                    'approved_by' => $loan->status === 'aktif' ? $loan->approved_by : auth()->id(),
                    'approved_at' => $approvedAt,
                    'expires_at' => $expiresAt,
                ];
            } elseif ($data['status'] === 'kadaluarsa') {
                // Mencabut akses lebih awal: batas waktu menjadi sekarang
                $changes['expires_at'] = ($loan->expires_at && $loan->expires_at->isPast())
                    ? $loan->expires_at
                    : now();
            } else {
                // pending, ditolak, dibatalkan: data persetujuan dikosongkan
                $changes += [
                    'book_item_id' => null, 'duration_days' => null, 'approved_by' => null, 'approved_at' => null, 'expires_at' => null,
                    'handed_over_at' => null, 'handed_over_by' => null, 'returned_at' => null, 'returned_by' => null,
                ];
            }

            $loan->fill($changes);

            if (! $loan->isDirty()) {
                return 'nochange';
            }

            $loan->save();

            ActivityLog::record('override_loan', sprintf(
                'Override peminjaman #%d (%s, %s). Sebelum: [%s]. Sesudah: [%s]. Alasan: %s',
                $loan->id,
                $loan->book->title,
                $loan->user->name,
                $before,
                $this->snapshot($loan),
                $data['reason']
            ));

            return 'ok';
        });

        $messages = [
            'duplicate' => 'Gagal: user ini sudah punya peminjaman pending/aktif untuk buku yang sama.',
            'never_approved' => 'Gagal: peminjaman yang belum pernah disetujui tidak bisa dijadikan kadaluarsa.',
            'past' => 'Gagal: tanggal berakhir sudah lewat. Isi "Berakhir pada" dengan waktu di masa depan.',
            'nochange' => 'Tidak ada perubahan yang disimpan.',
            'no_stock' => 'Gagal: tidak ada eksemplar yang bebas untuk buku ini.',
        ];

        if ($result !== 'ok') {
            return back()->withInput()->with('error', $messages[$result]);
        }

        Log::warning('loan.overridden', [
            'loan_id' => $loan->id,
            'status' => $data['status'],
            'reason' => $data['reason'],
            'by' => auth()->id(),
        ]);

        return redirect()->route('manage.loans.index')
            ->with('success', __('Peminjaman #:id berhasil di-override.', ['id' => $loan->id]));
    }

    private function snapshot(Loan $loan): string
    {
        return sprintf(
            'status=%s, durasi=%s, berakhir=%s',
            $loan->status,
            $loan->duration_days ?? '-',
            $loan->expires_at?->translatedFormat('Y-m-d H:i') ?? '-'
        );
    }
}
