<?php

namespace Tests\Feature;

use App\Mail\MemberEmailVerificationCodeMail;
use App\Models\Member;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Verifikasi email sebelum wizard data diri (pendaftaran dengan email, bukan Google). */
class MemberEmailVerificationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config([
            'services.turnstile.secret'    => 'test-turnstile-secret',
            'services.turnstile.hostnames' => ['localhost'],
        ]);
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success'  => true,
                'action'   => 'register',
                'hostname' => 'localhost',
            ], 200),
        ]);
    }

    private function freshEmail(): string
    {
        return 'calon_' . Str::lower(Str::random(10)) . '@example.com';
    }

    /** Kirim kode dan ambil kode itu dari email yang masuk antrean. */
    private function requestCode(string $email): string
    {
        $this->postJson('/api/v1/auth/member/email-verification/send', ['email' => $email])
            ->assertOk()
            ->assertJsonPath('data.resend_after', 60);

        $code = null;
        Mail::assertQueued(MemberEmailVerificationCodeMail::class, function ($mail) use ($email, &$code) {
            if (! $mail->hasTo($email)) {
                return false;
            }
            $code = $mail->code;

            return true;
        });

        return (string) $code;
    }

    private function registrationPayload(string $email, ?string $token): array
    {
        return array_filter([
            'email'                    => $email,
            'email_verification_token' => $token,
            'password'                 => 'Rahasia123!',
            'name'                     => 'Calon Anggota',
            'nik'                      => '510801' . random_int(1000000000, 9999999999),
            'identity_document_type'   => 'ktp',
            'verification_mode'        => 'counter',
            'counter_agreement'        => '1',
            'job_category'             => 'UMUM',
            'data_consent'             => '1',
            'cf-turnstile-response'    => 'valid-register-token',
        ], fn ($value) => $value !== null);
    }

    public function test_code_is_queued_encrypted_and_correct_code_returns_token(): void
    {
        $email = $this->freshEmail();
        $code = $this->requestCode($email);

        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertContains(
            \Illuminate\Contracts\Queue\ShouldBeEncrypted::class,
            class_implements(MemberEmailVerificationCodeMail::class)
        );

        $this->postJson('/api/v1/auth/member/email-verification/verify', ['email' => strtoupper($email), 'code' => $code])
            ->assertOk()
            ->assertJsonStructure(['data' => ['verification_token', 'expires_in']]);
    }

    public function test_wrong_code_counts_down_and_cancels_after_five_attempts(): void
    {
        $email = $this->freshEmail();
        $code = $this->requestCode($email);
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 1; $i <= 4; $i++) {
            $this->postJson('/api/v1/auth/member/email-verification/verify', ['email' => $email, 'code' => $wrong])
                ->assertStatus(422)
                ->assertJsonPath('errors.code.0', 'Kode salah. Sisa ' . (5 - $i) . ' kali percobaan.');
        }

        $this->postJson('/api/v1/auth/member/email-verification/verify', ['email' => $email, 'code' => $wrong])
            ->assertStatus(422);

        // Setelah 5 kali salah, kode yang benar pun sudah tidak berlaku
        $this->postJson('/api/v1/auth/member/email-verification/verify', ['email' => $email, 'code' => $code])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_resend_is_blocked_during_cooldown(): void
    {
        $email = $this->freshEmail();
        $this->requestCode($email);

        $this->postJson('/api/v1/auth/member/email-verification/send', ['email' => $email])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_registered_email_cannot_request_code(): void
    {
        $email = $this->freshEmail();
        Member::create([
            'member_no'   => Member::generateAtlasMemberNo(),
            'name'        => 'Anggota Lama',
            'email'       => $email,
            'password'    => Hash::make('Rahasia123!'),
            'job_category' => 'UMUM',
            'status'      => 'Aktif Bebas Pustaka',
        ]);

        $this->postJson('/api/v1/auth/member/email-verification/send', ['email' => strtoupper($email)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
        Mail::assertNothingQueued();
    }

    public function test_new_email_registration_requires_valid_token_and_token_is_single_use(): void
    {
        $email = $this->freshEmail();

        $this->postJson('/api/v1/auth/member/register', $this->registrationPayload($email, null))
            ->assertStatus(422)
            ->assertJsonValidationErrors('email_verification_token');

        // Token milik email lain ditolak
        $otherEmail = $this->freshEmail();
        $otherCode = $this->requestCode($otherEmail);
        $otherToken = $this->postJson('/api/v1/auth/member/email-verification/verify', ['email' => $otherEmail, 'code' => $otherCode])
            ->json('data.verification_token');
        $this->postJson('/api/v1/auth/member/register', $this->registrationPayload($email, $otherToken))
            ->assertStatus(422)
            ->assertJsonValidationErrors('email_verification_token');

        $code = $this->requestCode($email);
        $token = $this->postJson('/api/v1/auth/member/email-verification/verify', ['email' => $email, 'code' => $code])
            ->json('data.verification_token');

        $this->postJson('/api/v1/auth/member/register', $this->registrationPayload($email, $token))
            ->assertCreated();
        $this->assertDatabaseHas('members', ['email' => $email]);

        // Dipakai lagi untuk email lain yang belum terdaftar: ditolak karena token sudah habis
        $this->postJson('/api/v1/auth/member/register', $this->registrationPayload($this->freshEmail(), $token))
            ->assertStatus(422)
            ->assertJsonValidationErrors('email_verification_token');
    }
}
