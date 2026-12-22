<?php

namespace App\Mail;

use App\Models\Member;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Dikirim queue worker setelah data tersimpan, agar petugas tidak menunggu SMTP.
 * Dienkripsi di antrean karena tautan aktivasi memuat token rahasia.
 */
class MemberActivationMail extends Mailable implements ShouldQueueAfterCommit, ShouldBeEncrypted
{
    use Queueable, SerializesModels;

    /** Gangguan SMTP sementara dicoba ulang: setelah 30 detik, lalu 2 menit. */
    public int $tries = 3;

    public array $backoff = [30, 120];

    public Member $member;
    public string $activationUrl;
    public int $expiresHours;

    /**
     * Create a new message instance.
     */
    public function __construct(Member $member, string $token, int $expiresHours = 24)
    {
        $this->member = $member;
        $this->expiresHours = $expiresHours;

        $frontendUrl = config('app.frontend_url', env('FRONTEND_URL', 'http://localhost:5173'));
        $this->activationUrl = rtrim($frontendUrl, '/') . '/aktivasi-akun?token=' . $token;
    }

    /**
     * Semua percobaan kirim gagal: tandai "Gagal Dikirim" agar petugas melihatnya di Daftar Anggota
     * dan bisa mengirim ulang, sama seperti saat email dulu dikirim langsung.
     */
    public function failed(?Throwable $exception): void
    {
        Log::error('Email aktivasi gagal dikirim worker: ' . $exception?->getMessage(), ['member_id' => $this->member->id ?? null]);

        $member = isset($this->member->id) ? Member::find($this->member->id) : null;
        if ($member && $member->activation_status === Member::ACTIVATION_STATUS_MENUNGGU_AKTIVASI) {
            $member->update([
                'activation_status'        => Member::ACTIVATION_STATUS_GAGAL_DIKIRIM,
                'activation_failed_reason' => 'Gagal mengirim email: ' . mb_substr((string) $exception?->getMessage(), 0, 400),
            ]);
        }
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Aktivasi Akun Digital Anggota - Perpustakaan Daerah Kabupaten Buleleng (ATLAS)',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.member_activation',
        );
    }
}
