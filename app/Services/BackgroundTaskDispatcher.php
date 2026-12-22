<?php

namespace App\Services;

use App\Jobs\AdminBackgroundJob;
use App\Models\Admin;
use App\Models\BackgroundTask;
use App\Support\ActivityRequestContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pintu masuk proses latar belakang: catat task, masukkan job ke antrean, lalu jawab 202 seketika.
 */
class BackgroundTaskDispatcher
{
    /**
     * @param  callable(string $taskId, int $adminId, array $context): AdminBackgroundJob  $makeJob
     */
    public function accept(Request $request, string $type, string $label, string $acceptedMessage, callable $makeJob): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        $task = BackgroundTask::create([
            'admin_id' => $admin->id,
            'type' => $type,
            'label' => mb_substr($label, 0, 255),
            'status' => BackgroundTask::STATUS_QUEUED,
        ]);

        dispatch($makeJob($task->id, $admin->id, ActivityRequestContext::capture($request)));

        return response()->json([
            'success' => true,
            'queued' => true,
            'message' => $acceptedMessage,
            'data' => $task->payload(),
        ], 202);
    }
}
