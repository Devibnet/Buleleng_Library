<?php

namespace App\Jobs;

use App\Exceptions\BackgroundTaskRejected;
use App\Models\Admin;
use App\Models\BackgroundTask;
use App\Support\ActivityRequestContext;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Dasar proses latar belakang yang dimulai petugas. Worker menjalankan process(), lalu hasilnya
 * dicatat di tabel background_tasks agar frontend bisa menampilkan notifikasi berhasil/gagal.
 *
 * Isi antrean dienkripsi (ShouldBeEncrypted) karena bisa memuat data pribadi, mis. NIK hasil koreksi petugas.
 */
abstract class AdminBackgroundJob implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable;

    /** Gangguan sementara (mis. database sibuk) dicoba ulang; penolakan aturan bisnis tidak. */
    public int $tries = 3;

    public array $backoff = [5, 20];

    public function __construct(
        public string $taskId,
        public int $adminId,
        public array $requestContext,
    ) {
        // Antrean baru diisi setelah transaksi database pemanggil selesai
        $this->afterCommit();
    }

    /**
     * Kerjakan prosesnya. Kembalikan [pesan untuk petugas, data hasil].
     * Lempar BackgroundTaskRejected bila aturan bisnis menolak.
     *
     * @return array{0: string, 1: array}
     */
    abstract protected function process(Admin $admin, Request $request): array;

    public function handle(): void
    {
        $task = BackgroundTask::find($this->taskId);
        if (! $task || $task->isFinished()) {
            return;
        }

        $admin = Admin::find($this->adminId);
        if (! $admin) {
            $this->finish($task, BackgroundTask::STATUS_FAILED, 'Akun petugas yang memulai proses ini sudah tidak ada.');

            return;
        }

        $task->update(['status' => BackgroundTask::STATUS_PROCESSING]);

        try {
            [$message, $result] = $this->process($admin, ActivityRequestContext::toRequest($this->requestContext));
        } catch (BackgroundTaskRejected $e) {
            $this->finish($task, BackgroundTask::STATUS_FAILED, $e->getMessage());

            return;
        } catch (ValidationException $e) {
            $this->finish($task, BackgroundTask::STATUS_FAILED, collect($e->errors())->flatten()->first() ?? $e->getMessage());

            return;
        }

        $this->finish($task, BackgroundTask::STATUS_SUCCEEDED, $message, $result);
    }

    /** Dipanggil Laravel setelah semua percobaan ulang habis. */
    public function failed(?Throwable $exception): void
    {
        Log::error('Proses latar belakang gagal: ' . static::class, [
            'task_id' => $this->taskId,
            'error' => $exception?->getMessage(),
        ]);

        $task = BackgroundTask::find($this->taskId);
        if ($task && ! $task->isFinished()) {
            $this->finish($task, BackgroundTask::STATUS_FAILED, 'Terjadi gangguan di server saat memproses. Data belum tersimpan, silakan coba lagi.');
        }
    }

    private function finish(BackgroundTask $task, string $status, string $message, array $result = []): void
    {
        $task->update([
            'status' => $status,
            'message' => $message,
            'result' => $result ?: null,
            'finished_at' => now(),
        ]);
    }
}
