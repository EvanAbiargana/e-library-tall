<?php

namespace App\Livewire\Loans;

use App\Models\ActivityLog;
use App\Models\Loan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

class Toolbar extends Component
{
    public string $status = '';

    public array $selected = [];

    public int $duration = 7;

    #[On('selection-changed')]
    public function setSelected(array $ids): void
    {
        $this->selected = array_map('intval', $ids);
    }

    public function setStatus(string $status): void
    {
        abort_unless($status === '' || in_array($status, Loan::STATUSES, true), 422);
        $this->status = $status;
        $this->selected = [];
        $this->dispatch('loans-filter', status: $status);
    }

    public function bulkApprove(): void
    {
        $this->authorizeStaff();
        $this->validate(['selected' => ['required', 'array', 'min:1'], 'duration' => ['in:3,7,14']]);

        try {
            [$approved, $skipped] = DB::transaction(function () {
                $approved = 0;
                $skipped = 0;
                $loans = Loan::whereIn('id', $this->selected)->where('status', 'pending')
                    ->orderBy('id')->lockForUpdate()->get();

                foreach ($loans as $loan) {
                    if ($loan->approve(auth()->user(), $this->duration)) {
                        ActivityLog::record('approve_loan', "Menyetujui peminjaman #{$loan->id} ({$this->duration} hari, eksemplar {$loan->bookItem->code})");
                        $approved++;
                    } else {
                        $skipped++;
                    }
                }

                return [$approved, $skipped];
            });
        } catch (Throwable $e) {
            Log::error('loan.bulk_approve_failed', ['error' => $e->getMessage(), 'by' => auth()->id()]);
            session()->now('error', __('Gagal memproses pengajuan terpilih. Silakan coba lagi.'));

            return;
        }

        Log::info('loan.bulk_approved', ['count' => $approved, 'skipped' => $skipped, 'by' => auth()->id()]);

        if ($skipped > 0) {
            session()->now('error', __(':count pengajuan dilewati karena tidak ada eksemplar yang bebas.', ['count' => $skipped]));
        }

        $this->finish();
    }

    public function bulkReject(): void
    {
        $this->authorizeStaff();
        $this->validate(['selected' => ['required', 'array', 'min:1']]);

        try {
            $count = DB::transaction(function () {
                $loans = Loan::whereIn('id', $this->selected)->where('status', 'pending')->lockForUpdate()->get();
                foreach ($loans as $loan) {
                    $loan->update(['status' => 'ditolak']);
                    ActivityLog::record('reject_loan', "Menolak peminjaman #{$loan->id}");
                }

                return $loans->count();
            });
        } catch (Throwable $e) {
            Log::error('loan.bulk_reject_failed', ['error' => $e->getMessage(), 'by' => auth()->id()]);
            session()->now('error', __('Gagal memproses pengajuan terpilih. Silakan coba lagi.'));

            return;
        }

        Log::info('loan.bulk_rejected', ['count' => $count, 'by' => auth()->id()]);
        $this->finish();
    }

    private function authorizeStaff(): void
    {
        abort_unless(in_array(auth()->user()?->role, ['admin', 'petugas'], true), 403);
    }

    private function finish(): void
    {
        $this->selected = [];
        $this->dispatch('loans-reload');
    }

    public function render()
    {
        $counts = Loan::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all();
        $counts[''] = array_sum($counts);

        return view('livewire.loans.toolbar', [
            'counts' => $counts,
            'tabs' => ['' => 'Semua', 'pending' => 'Pending', 'aktif' => 'Aktif', 'kadaluarsa' => 'Kadaluarsa', 'ditolak' => 'Ditolak', 'dibatalkan' => 'Dibatalkan'],
        ]);
    }
}
