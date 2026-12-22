<?php

namespace App\Jobs;

use App\Models\Admin;
use App\Services\MemberVerificationService;
use Illuminate\Http\Request;

/** Tolak pendaftar (dan hapus akunnya bila belum punya riwayat pinjam) di latar belakang. */
class RejectMemberVerificationJob extends AdminBackgroundJob
{
    public function __construct(
        string $taskId,
        int $adminId,
        array $requestContext,
        public int $memberId,
        public string $reason,
    ) {
        parent::__construct($taskId, $adminId, $requestContext);
    }

    protected function process(Admin $admin, Request $request): array
    {
        $message = app(MemberVerificationService::class)->reject($this->memberId, $this->reason, $admin, $request);

        return [$message, ['member_id' => $this->memberId]];
    }
}
