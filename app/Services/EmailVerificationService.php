<?php

namespace App\Services;

use App\Mail\MemberEmailVerificationCodeMail;
use App\Models\Member;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Verifikasi email pendaftar sebelum mengisi data diri.
 *
 * Alurnya: kirim kode 6 angka ke email, pendaftar mengetik kode itu, lalu menerima token verifikasi
 * yang wajib ikut dikirim saat pendaftaran. Semua disimpan di cache, bukan tabel:
 * - kunci cache memakai hash email, jadi alamat email tidak tertulis apa adanya;
 * - kode disimpan sebagai HMAC, tidak bisa dibaca dari cache;
 * - token hanya berlaku untuk email yang diverifikasi dan habis setelah dipakai mendaftar.
 */
class EmailVerificationService
{
    public const CODE_TTL_MINUTES = 10;

    public const RESEND_COOLDOWN_SECONDS = 60;

    public const MAX_ATTEMPTS = 5;

    public const MAX_SENDS_PER_HOUR = 5;

    /** Cukup untuk mengisi seluruh wizard data diri tanpa terburu-buru. */
    public const TOKEN_TTL_MINUTES = 120;

    public static function normalize(?string $email): string
    {
        return strtolower(trim((string) $email));
    }

    /**
     * Kirim kode baru. Kode lama otomatis tidak berlaku lagi.
     *
     * @throws ValidationException email sudah terdaftar, atau terlalu sering meminta kode
     */
    public function send(string $email): void
    {
        $email = self::normalize($email);
        $key = $this->emailKey($email);

        if (Member::whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages([
                'email' => 'Email ini sudah terdaftar sebagai anggota perpustakaan. Silakan masuk dengan email tersebut.',
            ]);
        }

        $cooldownUntil = (int) Cache::get("email-verify:cooldown:{$key}", 0);
        if ($cooldownUntil > now()->timestamp) {
            $wait = $cooldownUntil - now()->timestamp;
            throw ValidationException::withMessages([
                'email' => "Kode baru bisa diminta lagi dalam {$wait} detik.",
            ]);
        }

        $sends = (int) Cache::get("email-verify:sends:{$key}", 0);
        if ($sends >= self::MAX_SENDS_PER_HOUR) {
            throw ValidationException::withMessages([
                'email' => 'Kode untuk email ini sudah terlalu sering diminta. Coba lagi satu jam lagi.',
            ]);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = now()->addMinutes(self::CODE_TTL_MINUTES);

        Cache::put("email-verify:code:{$key}", [
            'hash'       => $this->hashCode($code),
            'attempts'   => 0,
            'expires_at' => $expiresAt->timestamp,
        ], $expiresAt);
        Cache::put("email-verify:sends:{$key}", $sends + 1, now()->addHour());
        $cooldownUntil = now()->addSeconds(self::RESEND_COOLDOWN_SECONDS);
        Cache::put("email-verify:cooldown:{$key}", $cooldownUntil->timestamp, $cooldownUntil);

        // Masuk antrean (queue worker); isi antrean dienkripsi karena memuat kode
        Mail::to($email)->send(new MemberEmailVerificationCodeMail($code, self::CODE_TTL_MINUTES));
    }

    /**
     * Cocokkan kode. Bila benar, kembalikan token verifikasi untuk dikirim bersama pendaftaran.
     *
     * @throws ValidationException kode salah, kedaluwarsa, atau sudah salah terlalu sering
     */
    public function verify(string $email, string $code): string
    {
        $key = $this->emailKey(self::normalize($email));
        $codeKey = "email-verify:code:{$key}";
        $entry = Cache::get($codeKey);

        if (! is_array($entry) || ($entry['expires_at'] ?? 0) <= now()->timestamp) {
            Cache::forget($codeKey);
            throw ValidationException::withMessages([
                'code' => 'Kode sudah tidak berlaku. Tekan "Kirim ulang kode" untuk mendapatkan kode baru.',
            ]);
        }

        if (! hash_equals($entry['hash'], $this->hashCode($code))) {
            $attempts = (int) $entry['attempts'] + 1;
            if ($attempts >= self::MAX_ATTEMPTS) {
                Cache::forget($codeKey);
                throw ValidationException::withMessages([
                    'code' => 'Kode salah ' . self::MAX_ATTEMPTS . ' kali. Kode ini dibatalkan; minta kode baru.',
                ]);
            }
            Cache::put($codeKey, [...$entry, 'attempts' => $attempts], Carbon::createFromTimestamp($entry['expires_at']));
            $left = self::MAX_ATTEMPTS - $attempts;
            throw ValidationException::withMessages([
                'code' => "Kode salah. Sisa {$left} kali percobaan.",
            ]);
        }

        Cache::forget($codeKey);
        $token = Str::random(64);
        Cache::put($this->tokenKey($token), $key, now()->addMinutes(self::TOKEN_TTL_MINUTES));

        return $token;
    }

    /** Token verifikasi masih berlaku dan memang milik email ini. */
    public function isVerified(?string $email, ?string $token): bool
    {
        if (! is_string($token) || $token === '') {
            return false;
        }

        $stored = Cache::get($this->tokenKey($token));

        return is_string($stored) && hash_equals($stored, $this->emailKey(self::normalize($email)));
    }

    /** Token dipakai sekali: dibuang setelah akun dibuat. */
    public function consume(?string $token): void
    {
        if (is_string($token) && $token !== '') {
            Cache::forget($this->tokenKey($token));
        }
    }

    private function emailKey(string $normalizedEmail): string
    {
        return hash('sha256', $normalizedEmail);
    }

    private function tokenKey(string $token): string
    {
        return 'email-verify:token:' . hash('sha256', $token);
    }

    private function hashCode(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
