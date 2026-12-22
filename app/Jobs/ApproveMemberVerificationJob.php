<?php

namespace App\Jobs;

use App\Models\Admin;
use App\Services\MemberVerificationService;
use Illuminate\Http\Request;

/** Terima pendaftar (verifikasi tatap muka) di latar belakang. Nomor kartu terenkripsi di antrean. */
class ApproveMemberVerificationJob extends AdminBackgroundJob
{
    public function __construct(
        string $taskId,
        int $adminId,
        array $requestContext,
        public int $memberId,
        public ?string $typedNumber,
    ) {
        parent::__construct($taskId, $adminId, $requestContext);
    }

    protected function process(Admin $admin, Request $request): array
    {
        $message = app(MemberVerificationService::class)->approve($this->memberId, $this->typedNumber, $admin, $request);

        return [$message, ['member_id' => $this->memberId]];
    }
}
