<?php

namespace App\Notifications;

use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReservationAvailable extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Reservation $reservation) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Buku antrean Anda sudah tersedia'))
            ->line(__('":title" sudah bisa Anda pinjam sebelum :date.', [
                'title' => $this->reservation->book?->title,
                'date' => $this->reservation->hold_until?->translatedFormat('d M Y, H:i'),
            ]))
            ->action(__('Buka katalog'), route('home'));
    }
}
