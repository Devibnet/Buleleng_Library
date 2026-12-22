<?php

namespace App\Mail;

use App\Models\Loan;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Dikirim queue worker setelah data tersimpan, agar petugas tidak menunggu SMTP. */
class ReservationReadyForPickupMail extends Mailable implements ShouldQueueAfterCommit, ShouldBeEncrypted
{
    use Queueable, SerializesModels;

    /** Gangguan SMTP sementara dicoba ulang: setelah 30 detik, lalu 2 menit. */
    public int $tries = 3;

    public array $backoff = [30, 120];

    public Loan $loan;

    /**
     * Create a new message instance.
     */
    public function __construct(Loan $loan)
    {
        $this->loan = $loan;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $code = $this->loan->reservation_code ?? 'RSV';

        return new Envelope(
            subject: "Buku Reservasi Siap Diambil di Loket ({$code}) - Perpustakaan Daerah Buleleng",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.reservation_ready_for_pickup',
        );
    }
}
