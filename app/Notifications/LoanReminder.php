<?php

namespace App\Notifications;

use App\Models\BookBatch;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Pengingat buku fisik: kind "due_soon" (jatuh tempo dalam 24 jam) atau "overdue" (sudah terlambat).
 * Dikirim lewat email (queue) dan disimpan di tabel notifications untuk halaman Notifikasi.
 * Teks disusun saat ditampilkan/dikirim lewat message(), jadi mengikuti bahasa yang aktif.
 */
class LoanReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public const KINDS = ['due_soon', 'overdue'];

    public function __construct(
        public readonly int $loanId,
        public readonly string $kind,
        public readonly string $bookTitle,
        public readonly string $dueAt,
        public readonly int $daysLate = 0,
        public readonly int $fine = 0,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'loan_id' => $this->loanId,
            'kind' => $this->kind,
            'book_title' => $this->bookTitle,
            'due_at' => $this->dueAt,
            'days_late' => $this->daysLate,
            'fine' => $this->fine,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $notifiable instanceof User ? $notifiable->name : '';

        return (new MailMessage)
            ->subject(self::subject($this->toArray($notifiable)))
            ->greeting(__('Halo, :name', ['name' => $name]))
            ->line(self::message($this->toArray($notifiable)))
            ->action(__('Lihat pinjaman saya'), route('my-loans.index'));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function subject(array $data): string
    {
        return ($data['kind'] ?? '') === 'overdue'
            ? __('Buku terlambat dikembalikan')
            : __('Pengingat jatuh tempo buku');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function message(array $data): string
    {
        $title = (string) ($data['book_title'] ?? '');
        $due = Carbon::parse((string) ($data['due_at'] ?? now()))->translatedFormat('d M Y, H:i');

        if (($data['kind'] ?? '') === 'overdue') {
            return __('Buku ":title" terlambat :days hari (jatuh tempo :due). Denda sementara: :fine. Segera kembalikan ke perpustakaan.', [
                'title' => $title,
                'days' => (int) ($data['days_late'] ?? 0),
                'due' => $due,
                'fine' => BookBatch::formatRupiah((int) ($data['fine'] ?? 0)),
            ]);
        }

        return __('Buku ":title" jatuh tempo :due. Segera kembalikan ke perpustakaan agar tidak kena denda.', [
            'title' => $title,
            'due' => $due,
        ]);
    }
}
