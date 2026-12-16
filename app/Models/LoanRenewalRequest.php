<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoanRenewalRequest extends Model
{
    public const STATUS_PENDING = 'PENDING';
    public const STATUS_APPROVED = 'APPROVED';
    public const STATUS_REJECTED = 'REJECTED';
    /** Pinjaman selesai (dikembalikan/hilang) sebelum petugas memutuskan. */
    public const STATUS_CANCELLED = 'CANCELLED';

    protected $table = 'loan_renewal_requests';

    protected $fillable = [
        'loan_id',
        'member_id',
        'status',
        'due_date_at_request',
        'requested_days',
        'new_due_date',
        'decided_by_admin_id',
        'decided_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'due_date_at_request' => 'date',
            'requested_days'      => 'integer',
            'new_due_date'        => 'date',
            'decided_at'          => 'datetime',
        ];
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class, 'loan_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    public function decidedByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'decided_by_admin_id');
    }

    public function payload(): array
    {
        return [
            'id'               => $this->id,
            'status'           => $this->status,
            'requested_at'     => $this->created_at?->toIso8601String(),
            'requested_days'   => $this->requested_days,
            'decided_at'       => $this->decided_at?->toIso8601String(),
            'new_due_date'     => $this->new_due_date?->toDateString(),
            'rejection_reason' => $this->rejection_reason,
        ];
    }
}
