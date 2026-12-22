<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\EmailVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tahap verifikasi email pada pendaftaran anggota dengan email (bukan Google).
 * Lihat EmailVerificationService untuk aturan kode dan token.
 */
class EmailVerificationController extends Controller
{
    // Sama dengan aturan email di MemberRegisterController::registerApi
    private const EMAIL_RULE = ['required', 'string', 'email', 'max:255', 'regex:/^[A-Za-z0-9._%+-]+@[A-Za-z0-9-]{2,}(\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}$/'];

    private const EMAIL_MESSAGES = [
        'email.required' => 'Email wajib diisi.',
        'email.email'    => 'Format email tidak valid. Contoh: nama@domain.com',
        'email.regex'    => 'Format email tidak valid. Contoh: nama@domain.com',
    ];

    public function __construct(private readonly EmailVerificationService $verifier)
    {
    }

    /** POST /auth/member/email-verification/send */
    public function send(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => self::EMAIL_RULE], self::EMAIL_MESSAGES);

        $this->verifier->send($data['email']);

        return response()->json([
            'success' => true,
            'message' => 'Kode verifikasi dikirim. Periksa kotak masuk atau folder spam email Anda.',
            'data'    => [
                'resend_after' => EmailVerificationService::RESEND_COOLDOWN_SECONDS,
                'expires_in'   => EmailVerificationService::CODE_TTL_MINUTES * 60,
            ],
        ]);
    }

    /** POST /auth/member/email-verification/verify */
    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => self::EMAIL_RULE,
            'code'  => ['required', 'digits:6'],
        ], [
            ...self::EMAIL_MESSAGES,
            'code.required' => 'Masukkan 6 angka kode verifikasi.',
            'code.digits'   => 'Kode verifikasi terdiri dari 6 angka.',
        ]);

        $token = $this->verifier->verify($data['email'], $data['code']);

        return response()->json([
            'success' => true,
            'message' => 'Email terverifikasi.',
            'data'    => [
                'verification_token' => $token,
                'expires_in'         => EmailVerificationService::TOKEN_TTL_MINUTES * 60,
            ],
        ]);
    }
}
