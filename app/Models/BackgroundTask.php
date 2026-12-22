<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu proses latar belakang milik seorang petugas. Dibuat saat permintaan diterima (status queued),
 * lalu diperbarui oleh worker hingga succeeded atau failed.
 */
class BackgroundTask extends Model
{
    use HasUuids;

    public const STATUS_QUEUED = 'queued';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_SUCCEEDED = 'succeeded';
    public const STATUS_FAILED = 'failed';

    protected $fillable = ['admin_id', 'type', 'label', 'status', 'message', 'result', 'finished_at'];

    protected function casts(): array
    {
        return [
            'result' => 'array',
            'finished_at' => 'datetime',
        ];
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::STATUS_SUCCEEDED, self::STATUS_FAILED], true);
    }

    public function payload(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'label' => $this->label,
            'status' => $this->status,
            'message' => $this->message,
            'result' => $this->result,
            'created_at' => $this->created_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
        ];
    }
}
