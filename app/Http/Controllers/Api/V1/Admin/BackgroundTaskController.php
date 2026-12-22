<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\BackgroundTask;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Status proses latar belakang milik petugas yang sedang login. Ditanya berkala oleh frontend
 * sampai status succeeded / failed, lalu ditampilkan sebagai notifikasi.
 */
class BackgroundTaskController extends Controller
{
    /** GET /api/v1/admin/background-tasks/{id} */
    public function show(Request $request, string $id): JsonResponse
    {
        // Petugas hanya bisa melihat proses miliknya sendiri
        $task = BackgroundTask::whereKey($id)->where('admin_id', $request->user()->id)->first();
        if (! $task) {
            return response()->json(['success' => false, 'message' => 'Proses tidak ditemukan.'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $task->payload(),
        ]);
    }
}
