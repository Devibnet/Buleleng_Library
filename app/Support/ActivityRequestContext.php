<?php

namespace App\Support;

use App\Services\AdminActivityLogger;
use Illuminate\Http\Request;

/**
 * Worker tidak punya HTTP request, padahal log aktivitas mencatat IP, user agent, dan sesi impersonasi.
 * Data itu diambil saat permintaan masuk, lalu disusun ulang menjadi Request tiruan di worker.
 * Token login sengaja tidak ikut disimpan: impersonasi dikenali lewat ID sesinya saja.
 */
class ActivityRequestContext
{
    public static function capture(Request $request): array
    {
        return [
            'ip' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
            'impersonation_session_id' => AdminActivityLogger::resolveActiveImpersonation($request)?->session_id,
        ];
    }

    public static function toRequest(array $context): Request
    {
        $server = [
            'REMOTE_ADDR' => $context['ip'] ?? '127.0.0.1',
            'HTTP_USER_AGENT' => $context['user_agent'] ?? 'queue-worker',
        ];
        if (! empty($context['impersonation_session_id'])) {
            $server['HTTP_X_IMPERSONATION_SESSION'] = $context['impersonation_session_id'];
        }

        return Request::create('/', 'POST', [], [], [], $server);
    }
}
