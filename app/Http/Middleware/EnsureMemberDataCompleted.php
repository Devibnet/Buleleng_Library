<?php

namespace App\Http\Middleware;

use App\Models\Member;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Layanan Mandiri (Reservasi, Pinjaman, Favorit) hanya untuk anggota yang sudah mengisi Form Data Diri.
 * Pendaftar Google sudah punya akun dan token sebelum mengisi form, jadi pemeriksaannya harus di server.
 */
class EnsureMemberDataCompleted
{
    public function handle(Request $request, Closure $next): Response
    {
        $member = $request->user();
        if (! $member instanceof Member) {
            $member = Auth::guard('member')->user();
        }

        // Tamu dan akun petugas ditangani oleh guard / controller masing-masing
        if (! $member instanceof Member || $member->hasCompletedRegistration()) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return self::incompleteResponse();
        }

        return redirect(rtrim(env('FRONTEND_URL', 'http://localhost:5173'), '/') . '/form-data-diri');
    }

    public static function incompleteResponse(): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'success' => false,
            'code'    => 'REGISTRATION_INCOMPLETE',
            'message' => Member::REGISTRATION_INCOMPLETE_MESSAGE,
        ], 403);
    }
}
