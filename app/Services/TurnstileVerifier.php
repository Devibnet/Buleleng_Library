<?php

namespace App\Services;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TurnstileVerifier
{
    private const SITEVERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    private const MAX_TOKEN_LENGTH = 2048;

    /**
     * Verifikasi token Cloudflare Turnstile pada request masuk sebelum handler dijalankan.
     * Mengembalikan null jika valid, atau JsonResponse error jika gagal/tidak lengkap.
     */
    public function verifyRequest(Request $request, string $expectedAction): ?JsonResponse
    {
        $errorMessage = $this->verifyMessage($request, $expectedAction);

        return $errorMessage !== null ? $this->forbiddenResponse($errorMessage) : null;
    }

    /**
     * Memeriksa token Cloudflare Turnstile dan mengembalikan pesan error (atau null jika valid).
     */
    public function verifyMessage(Request $request, string $expectedAction): ?string
    {
        $token = $request->input('cf-turnstile-response');
        $secret = (string) config('services.turnstile.secret', '');
        $allowedHostnames = config('services.turnstile.hostnames', []);

        if ($secret === '' || empty($allowedHostnames)) {
            Log::warning('Turnstile verification rejected request because server configuration is incomplete.');

            return 'Verifikasi keamanan belum terkonfigurasi di server.';
        }

        if (! is_string($token) || $token === '' || strlen($token) > self::MAX_TOKEN_LENGTH) {
            return 'Silakan selesaikan verifikasi keamanan (CAPTCHA) terlebih dahulu.';
        }

        try {
            $response = Http::asForm()
                ->timeout(10)
                ->post(self::SITEVERIFY_URL, [
                    'secret' => $secret,
                    'response' => $token,
                    'remoteip' => $request->ip(),
                ]);

            if (! $response->successful()) {
                Log::warning('Turnstile siteverify returned non-2xx status.', [
                    'status' => $response->status(),
                ]);

                return 'Verifikasi keamanan gagal. Silakan muat ulang CAPTCHA dan coba lagi.';
            }

            $result = $response->json();
        } catch (Throwable $e) {
            Log::warning('Turnstile siteverify request failed.', [
                'exception' => $e->getMessage(),
            ]);

            return 'Layanan verifikasi keamanan sedang tidak dapat dijangkau. Silakan coba lagi.';
        }

        $success = ($result['success'] ?? false) === true;
        $action = $result['action'] ?? null;
        $hostname = $result['hostname'] ?? null;

        if (
            ! $success
            || $action !== $expectedAction
            || ! is_string($hostname)
            || ! in_array($hostname, $allowedHostnames, true)
        ) {
            Log::info('Turnstile verification rejected.', [
                'success' => $success,
                'action_matched' => $action === $expectedAction,
                'hostname_allowed' => is_string($hostname) && in_array($hostname, $allowedHostnames, true),
                'error_codes' => $result['error-codes'] ?? [],
            ]);

            return 'Verifikasi keamanan tidak valid atau kedaluwarsa. Silakan ulangi CAPTCHA.';
        }

        return null;
    }

    private function forbiddenResponse(string $message): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => [
                'cf-turnstile-response' => [$message],
            ],
        ], 403);
    }
}
