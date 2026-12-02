<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Locker;
use App\Models\LockerLoan;
use App\Models\Member;
use App\Services\AdminActivityLogger;
use App\Services\LockerScheduleService;
use App\Services\LockerService;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Modul Peminjaman Loker Penitipan (Loket Ruang Baca) untuk Dashboard Admin SPA.
 * Alur: identifikasi anggota -> scan / pilih kunci loker -> konfirmasi & serahkan kunci.
 */
class LockerDeskController extends Controller
{
    private const ACTIVE_STATUSES = ['BORROWED', 'ACTIVE'];

    public function __construct(
        protected LockerService $lockerService,
        protected LockerScheduleService $scheduleService
    ) {
    }

    /**
     * GET /api/v1/admin/lockers/desk/member?code=...
     */
    public function member(Request $request): JsonResponse
    {
        $request->validate(['code' => 'required|string']);
        $code = trim($request->query('code'));

        $member = Member::where('member_no', $code)
            ->orWhere(fn ($q) => $q->whereIdentityNumber($code))
            ->orWhere('email', $code)
            ->first();

        if (! $member) {
            return response()->json([
                'success' => false,
                'message' => "Anggota dengan nomor '{$code}' tidak ditemukan.",
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Data anggota berhasil diambil.',
            'data'    => $this->memberPayload($member),
        ]);
    }

    /**
     * GET /api/v1/admin/lockers/desk/lockers
     * Daftar seluruh loker beserta statusnya (untuk pilihan cepat tanpa scan).
     */
    public function lockers(): JsonResponse
    {
        $lockers = Locker::orderBy('locker_code')->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar loker berhasil diambil.',
            'data'    => [
                'lockers' => $lockers->map(fn ($locker) => $this->lockerPayload($locker))->values(),
                'summary' => [
                    'total'     => $lockers->count(),
                    'available' => $lockers->where('status', 'AVAILABLE')->count(),
                ],
                'service' => $this->serviceTimes(),
            ],
        ]);
    }

    /**
     * GET /api/v1/admin/lockers/desk/locker?code=...
     */
    public function locker(Request $request): JsonResponse
    {
        $request->validate(['code' => 'required|string']);
        $code = trim($request->query('code'));

        $locker = Locker::where('locker_code', $code)->first();

        if (! $locker) {
            return response()->json([
                'success' => false,
                'message' => "Loker dengan kode '{$code}' tidak ditemukan.",
            ], 404);
        }

        if ($locker->status !== 'AVAILABLE') {
            return response()->json([
                'success' => false,
                'message' => "Loker {$locker->locker_code} sedang tidak tersedia (Status: {$locker->status}).",
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Loker tersedia.',
            'data'    => $this->lockerPayload($locker),
        ]);
    }

    /**
     * POST /api/v1/admin/lockers/desk/borrow
     * Body: { member_no, locker_code, deposit_type }
     */
    public function borrow(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'member_no'    => 'required|string',
            'locker_code'  => 'required|string',
            'deposit_type' => 'nullable|string|max:100',
        ], [
            'member_no.required'   => 'Identifikasi anggota terlebih dahulu.',
            'locker_code.required' => 'Pilih atau scan kunci loker terlebih dahulu.',
        ]);

        try {
            $loan = $this->lockerService->borrowLocker(
                $validated['member_no'],
                $validated['locker_code'],
                $validated['deposit_type'] ?? 'KTP',
                $request->user()?->id
            );
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $loan->load(['member', 'locker', 'processedByAdmin']);

        $admin = $request->user();
        if ($admin instanceof Admin) {
            app(AdminActivityLogger::class)->log(
                $request,
                $admin,
                'locker_borrowed',
                $loan->member,
                [
                    'locker_number' => ['from' => null, 'to' => $loan->locker?->locker_code],
                    'deposit_type'  => ['from' => null, 'to' => $loan->deposit_type],
                ],
                "Peminjaman kunci loker {$loan->locker?->locker_code} untuk {$loan->member?->name} ({$loan->member?->member_no}).",
                null,
                'Loker Penitipan'
            );
        }

        return response()->json([
            'success' => true,
            'message' => "Kunci loker {$loan->locker->locker_code} diserahkan kepada {$loan->member->name}. No. Transaksi: {$loan->loan_number}.",
            'data'    => [
                'loan_number'  => $loan->loan_number,
                'deposit_type' => $loan->deposit_type,
                'borrow_date'  => $loan->borrow_date?->toIso8601String(),
                'processed_by' => $loan->processedByAdmin?->name,
                'member'       => $this->memberPayload($loan->member),
                'locker'       => $this->lockerPayload($loan->locker),
                'service'      => $this->serviceTimes(),
            ],
        ], 201);
    }

    /**
     * GET /api/v1/admin/lockers/desk/active
     * Daftar seluruh peminjaman loker yang sedang aktif untuk diproses pengembaliannya.
     */
    public function activeLoans(): JsonResponse
    {
        $service = $this->serviceTimes();
        $loans = LockerLoan::with(['member', 'locker'])
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->orderBy('borrow_date')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar loker yang sedang dipinjam berhasil diambil.',
            'data'    => [
                'active_loans' => $loans->map(fn (LockerLoan $loan) => $this->activeLoanPayload($loan))->values(),
                'total_active' => $loans->count(),
                'service'      => $service,
            ],
        ]);
    }

    /**
     * GET /api/v1/admin/lockers/desk/return-lookup?code=...
     * Cari peminjaman loker aktif berdasarkan kode loker, nomor transaksi, nomor anggota, NIK, atau email.
     */
    public function returnLookup(Request $request): JsonResponse
    {
        $request->validate(['code' => 'required|string']);
        $code = trim((string) $request->query('code'));

        $loan = $this->findActiveLoan($code);

        if (! $loan) {
            return response()->json([
                'success' => false,
                'message' => "Tidak ada peminjaman loker aktif untuk kode atau anggota '{$code}'.",
            ], 404);
        }

        $service = $this->serviceTimes();

        return response()->json([
            'success' => true,
            'message' => 'Data peminjaman loker aktif ditemukan.',
            'data'    => [
                'loan'    => $this->activeLoanPayload($loan),
                'service' => $service,
            ],
        ]);
    }

    /**
     * POST /api/v1/admin/lockers/desk/return
     * Body: { locker_code | code, violation_note? }
     */
    public function returnLocker(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'locker_code'    => 'required_without:code|nullable|string',
            'code'           => 'required_without:locker_code|nullable|string',
            'violation_note' => 'nullable|string|max:500',
        ], [
            'locker_code.required_without' => 'Pilih atau scan kunci loker terlebih dahulu.',
            'code.required_without'        => 'Pilih atau scan kunci loker terlebih dahulu.',
        ]);

        $identifier = trim((string) ($validated['locker_code'] ?? $validated['code'] ?? ''));

        try {
            $loan = $this->lockerService->returnLocker(
                $identifier,
                $validated['violation_note'] ?? null,
                $request->user()?->id
            );
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $loan->load(['member', 'locker', 'processedByAdmin']);

        $admin = $request->user();
        if ($admin instanceof Admin) {
            $summary = "Pengembalian kunci loker {$loan->locker?->locker_code} dari {$loan->member?->name} ({$loan->member?->member_no})."
                . ($loan->violation_note ? " Catatan kendala: {$loan->violation_note}" : '');
            app(AdminActivityLogger::class)->log(
                $request,
                $admin,
                'locker_returned',
                $loan->member,
                [
                    'locker_number'  => ['from' => $loan->locker?->locker_code, 'to' => 'AVAILABLE'],
                    'violation_note' => ['from' => null, 'to' => $loan->violation_note],
                ],
                $summary,
                null,
                'Loker Penitipan'
            );
        }

        return response()->json([
            'success' => true,
            'message' => "Kunci loker {$loan->locker?->locker_code} telah dikembalikan oleh {$loan->member?->name}.",
            'data'    => [
                'loan_number'    => $loan->loan_number,
                'status'         => $loan->status,
                'borrow_date'    => $loan->borrow_date?->toIso8601String(),
                'return_date'    => $loan->return_date?->toIso8601String(),
                'violation_note' => $loan->violation_note,
                'member'         => $this->memberPayload($loan->member),
                'locker'         => $this->lockerPayload($loan->locker),
                'service'        => $this->serviceTimes(),
            ],
        ]);
    }

    /**
     * GET /api/v1/admin/lockers/desk/schedule
     * Jadwal jam operasional loker per hari beserta status layanan hari ini.
     */
    public function schedule(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Jadwal operasional loker berhasil diambil.',
            'data'    => [
                'schedule' => $this->scheduleService->getSchedule(),
                'service'  => $this->scheduleService->serviceTimes(),
            ],
        ]);
    }

    /**
     * PUT /api/v1/admin/lockers/desk/schedule
     * Simpan perubahan jam operasional loker per hari (Senin-Minggu).
     */
    public function updateSchedule(Request $request): JsonResponse
    {
        $dayKeys = array_keys(LockerScheduleService::DAY_LABELS);
        $rules = ['schedule' => 'required|array'];

        foreach ($dayKeys as $day) {
            $rules["schedule.{$day}"] = 'required|array';
            $rules["schedule.{$day}.is_open"] = 'required|boolean';
            $rules["schedule.{$day}.open_time"] = ['required', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/'];
            $rules["schedule.{$day}.close_time"] = ['required', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/'];
        }

        $validated = $request->validate($rules, [
            'schedule.required' => 'Data jadwal operasional wajib disertakan.',
        ]);

        foreach ($dayKeys as $day) {
            $item = $validated['schedule'][$day];
            if ($item['is_open'] && $item['close_time'] <= $item['open_time']) {
                $dayLabel = LockerScheduleService::DAY_LABELS[$day];

                return response()->json([
                    'success' => false,
                    'message' => "Jam tutup hari {$dayLabel} harus lebih akhir daripada jam buka.",
                    'errors'  => [
                        "schedule.{$day}.close_time" => ["Jam tutup hari {$dayLabel} harus setelah {$item['open_time']}."],
                    ],
                ], 422);
            }
        }

        $saved = $this->scheduleService->saveSchedule($validated['schedule']);

        $admin = $request->user();
        if ($admin instanceof Admin) {
            app(AdminActivityLogger::class)->log(
                $request,
                $admin,
                'locker_schedule_updated',
                $admin,
                [],
                'Memperbarui jadwal jam operasional layanan loker penitipan.',
                null,
                'Loker Penitipan'
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Jam operasional loker berhasil disimpan.',
            'data'    => [
                'schedule' => $saved,
                'service'  => $this->scheduleService->serviceTimes(),
            ],
        ]);
    }

    private function findActiveLoan(string $code): ?LockerLoan
    {
        return LockerLoan::with(['member', 'locker'])
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->where(function ($q) use ($code) {
                $q->where('loan_number', $code)
                    ->orWhereHas('locker', fn ($lq) => $lq->where('locker_code', $code))
                    ->orWhereHas('member', function ($mq) use ($code) {
                        $mq->where('member_no', $code)
                            ->orWhere('email', $code)
                            ->orWhere(fn ($iq) => $iq->whereIdentityNumber($code));
                    });
            })
            ->latest('id')
            ->first();
    }

    private function activeLoanPayload(LockerLoan $loan): array
    {
        $isOverdue = $loan->borrow_date
            ? $this->scheduleService->isLoanOverdue(Carbon::parse($loan->borrow_date))
            : false;

        return [
            'loan_number' => $loan->loan_number,
            'borrow_date' => $loan->borrow_date?->toIso8601String(),
            'is_overdue'  => $isOverdue,
            'locker'      => $loan->locker ? $this->lockerPayload($loan->locker) : null,
            'member'      => $loan->member ? [
                'id'               => $loan->member->id,
                'member_no'        => $loan->member->member_no,
                'name'             => $loan->member->name,
                'job_category'     => $loan->member->job_category,
                'institution_name' => $loan->member->institution_name,
            ] : null,
        ];
    }

    private function memberPayload(Member $member): array
    {
        $activeLoan = LockerLoan::with('locker')
            ->where('member_id', $member->id)
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->latest('id')
            ->first();

        return [
            'id'               => $member->id,
            'member_no'        => $member->member_no,
            'name'             => $member->name,
            'job_category'     => $member->job_category,
            'institution_name' => $member->institution_name,
            'status'           => $member->status ?: 'Aktif Bebas Pustaka',
            'active_locker'    => $activeLoan ? [
                'loan_number' => $activeLoan->loan_number,
                'locker_code' => $activeLoan->locker?->locker_code,
                'borrow_date' => $activeLoan->borrow_date?->toIso8601String(),
            ] : null,
            'eligible'         => $activeLoan === null,
            'block_reason'     => $activeLoan
                ? "Anggota masih memegang kunci loker {$activeLoan->locker?->locker_code} (No. {$activeLoan->loan_number}). Kembalikan terlebih dahulu."
                : null,
        ];
    }

    private function lockerPayload(Locker $locker): array
    {
        preg_match('/(\d+)\s*$/', $locker->locker_code, $matches);

        return [
            'id'          => $locker->id,
            'locker_code' => $locker->locker_code,
            'number'      => isset($matches[1]) ? (int) $matches[1] : null,
            'status'      => $locker->status,
        ];
    }

    private function serviceTimes(): array
    {
        return $this->scheduleService->serviceTimes();
    }
}
