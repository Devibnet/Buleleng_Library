<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Kode verifikasi email untuk pendaftar baru. Dikirim queue worker;
 * isi antrean dienkripsi karena memuat kode rahasia.
 */
class MemberEmailVerificationCodeMail extends Mailable implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable;

    /** Kode berlaku singkat, jadi percobaan ulang SMTP juga dibuat cepat. */
    public int $tries = 3;

    public array $backoff = [5, 20];

    public function __construct(public string $code, public int $expiresMinutes)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "{$this->code} adalah kode verifikasi pendaftaran ATLAS",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.member_email_verification',
        );
    }
}
