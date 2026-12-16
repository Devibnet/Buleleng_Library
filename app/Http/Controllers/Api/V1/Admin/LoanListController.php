<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Loan;
use App\Models\LoanRenewalRequest;
use App\Services\AdminActivityLogger;
use App\Services\CirculationService;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Modul Daftar Peminjaman:
 * - view=active (bawaan): pinjaman yang sedang berjalan (BORROWED / OVERDUE) beserta batas waktunya.
 * - view=history: riwayat pinjaman yang sudah selesai (RETURNED) beserta tanggal kembali dan keterlambatannya.
 * - Pengajuan perpanjangan dari anggota (tab=renewal) disetujui atau ditolak di sini.
 */
class LoanListController extends Controller
{
    private const ACTIVE_STATUSES = [Loan::STATUS_BORROWED, Loan::STATUS_OVERDUE];

    private const SORTS = [
        'due_asc'     => ['due_date', 'asc'],
        'due_desc'    => ['due_date', 'desc'],
        'loan_desc'   => ['loan_date', 'desc'],
        'loan_asc'    => ['loan_date', 'asc'],
        'return_desc' => ['return_date', 'desc'],
        'return_asc'  => ['return_date', 'asc'],
    ];

    private const DATE_FIELDS = ['loan_date', 'due_date', 'return_date'];

    /**
     * GET /api/v1/admin/circulation/active-loans
     * Query: view (active|history), tab, search, job_category, date, date_field (loan_date|due_date|return_date),
     *        sort, per_page, page
     *        tab untuk view=active: all|overdue|due_today|on_time|renewal; untuk view=history: all|late|on_time
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 10), 5), 100);
        $history = $this->isHistory($request);

        $loans = $this->filteredQuery($request)->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => $history ? 'Riwayat peminjaman selesai berhasil diambil.' : 'Daftar pinjaman aktif berhasil diambil.',
            'view'    => $history ? 'history' : 'active',
            'stats'   => $history ? $this->historyStats() : $this->stats(),
            'data'    => collect($loans->items())->map(fn ($loan) => $this->rowPayload($loan))->values(),
            'meta'    => [
                'current_page' => $loans->currentPage(),
                'last_page'    => $loans->lastPage(),
                'per_page'     => $loans->perPage(),
                'total'        => $loans->total(),
                'from'         => $loans->firstItem(),
                'to'           => $loans->lastItem(),
            ],
        ]);
    }

    /**
     * GET /api/v1/admin/circulation/active-loans/export
     * Filter sama dengan index, ditambah ids[] (opsional, hanya baris terpilih) dan format (csv|json).
     */
    public function export(Request $request): JsonResponse|StreamedResponse
    {
        $history = $this->isHistory($request);
        $query = $this->filteredQuery($request);

        if ($request->filled('ids')) {
            $query->whereIn('loans.id', (array) $request->query('ids'));
        }

        $rows = $query->limit(5000)->get()->map(fn ($loan) => $this->rowPayload($loan));

        if ($request->query('format') === 'json') {
            return response()->json([
                'success' => true,
                'message' => 'Data laporan pinjaman berhasil diambil.',
                'view'    => $history ? 'history' : 'active',
                'stats'   => $history ? $this->historyStats() : $this->stats(),
                'data'    => $rows->values(),
            ]);
        }

        $filename = ($history ? 'riwayat_peminjaman_dapd_buleleng_' : 'daftar_pinjaman_dapd_buleleng_') . date('Ymd_His') . '.csv';

        // Isian teks yang diawali = + - @ diberi ' agar tidak dibaca sebagai rumus saat dibuka di Excel
        $safe = fn ($value) => is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;

        return response()->streamDownload(function () use ($rows, $safe, $history) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            $base = ['No. Peminjaman', 'Barcode', 'No. Panggil', 'Judul', 'Pengarang', 'Peminjam', 'No. Anggota', 'Kategori', 'Instansi', 'Tanggal Pinjam', 'Jatuh Tempo'];
            fputcsv($handle, $history
                ? array_merge($base, ['Tanggal Kembali', 'Status', 'Terlambat (Hari)', 'Perpanjangan', 'Petugas Pengembalian'])
                : array_merge($base, ['Status', 'Selisih Hari', 'Perpanjangan']));

            foreach ($rows as $row) {
                $values = [
                    $row['loan_number'], $row['barcode_no'], $row['call_number'], $row['title'], $row['author'],
                    $row['member']['name'], $row['member']['member_no'], $row['member']['job_category'],
                    $row['member']['institution_name'], $row['loan_date'], $row['due_date'],
                ];
                $values = $history
                    ? array_merge($values, [$row['return_date'], $row['state_label'], $row['late_days'], $row['extension_count'], $row['returned_by']])
                    : array_merge($values, [$row['state_label'], $row['days_left'], $row['extension_count']]);

                fputcsv($handle, array_map($safe, $values));
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * POST /api/v1/admin/circulation/active-loans/sync
     * Menyelaraskan kolom status: BORROWED yang lewat jatuh tempo -> OVERDUE, dan sebaliknya.
     */
    public function sync(): JsonResponse
    {
        $today = now()->toDateString();

        $markedOverdue = Loan::where('status', Loan::STATUS_BORROWED)
            ->whereNotNull('due_date')
            ->where('due_date', '<', $today)
            ->update(['status' => Loan::STATUS_OVERDUE]);

        $restored = Loan::where('status', Loan::STATUS_OVERDUE)
            ->where('due_date', '>=', $today)
            ->update(['status' => Loan::STATUS_BORROWED]);

        return response()->json([
            'success' => true,
            'message' => "Sinkronisasi selesai: {$markedOverdue} pinjaman ditandai terlambat, {$restored} dipulihkan.",
            'data'    => [
                'marked_overdue' => $markedOverdue,
                'restored'       => $restored,
                'stats'          => $this->stats(),
            ],
        ]);
    }

    /**
     * POST /api/v1/admin/circulation/renewal-requests/{id}/approve
     * Jatuh tempo digeser sepanjang lama pinjam di Pengaturan Website, lalu anggota dikirimi email.
     */
    public function approveRenewal(Request $request, int $id, CirculationService $circulation, AdminActivityLogger $logger): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        try {
            $renewal = $circulation->approveRenewalRequest($id, $admin->id);
        } catch (Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $loan = $renewal->loan->load(['member', 'collection.catalog']);
        $dueLabel = $loan->due_date->format('d/m/Y');

        $logger->log(
            $request,
            $admin,
            'loan_renewal_approved',
            $loan->member,
            [
                'barcode_no' => ['from' => null, 'to' => $loan->collection?->barcode_no],
                'due_date'   => ['from' => $renewal->due_date_at_request?->format('d/m/Y'), 'to' => $dueLabel],
            ],
            "Menyetujui pengajuan perpanjangan '{$loan->collection?->catalog?->title}' untuk anggota {$loan->member?->name} hingga {$dueLabel}.",
            null,
            'Layanan Sirkulasi'
        );

        return response()->json([
            'success' => true,
            'message' => "Perpanjangan disetujui. Jatuh tempo baru {$dueLabel}.",
            'data'    => $renewal->payload(),
        ]);
    }

    /**
     * POST /api/v1/admin/circulation/renewal-requests/{id}/reject
     * Body: { reason } — alasan ditampilkan ke anggota di Pinjaman Saya.
     */
    public function rejectRenewal(Request $request, int $id, CirculationService $circulation, AdminActivityLogger $logger): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'required|string|min:5|max:300',
        ], [
            'reason.required' => 'Tulis alasan penolakan agar anggota tahu apa yang harus dilakukan.',
            'reason.min'      => 'Alasan penolakan minimal 5 karakter.',
            'reason.max'      => 'Alasan penolakan maksimal 300 karakter.',
        ]);

        /** @var Admin $admin */
        $admin = $request->user();
        $reason = trim($validated['reason']);

        try {
            $renewal = $circulation->rejectRenewalRequest($id, $admin->id, $reason);
        } catch (Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $loan = $renewal->loan->load(['member', 'collection.catalog']);

        $logger->log(
            $request,
            $admin,
            'loan_renewal_rejected',
            $loan->member,
            [
                'barcode_no' => ['from' => null, 'to' => $loan->collection?->barcode_no],
                'reason'     => ['from' => null, 'to' => $reason],
            ],
            "Menolak pengajuan perpanjangan '{$loan->collection?->catalog?->title}' dari anggota {$loan->member?->name}. Alasan: {$reason}",
            null,
            'Layanan Sirkulasi'
        );

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan perpanjangan ditolak.',
            'data'    => $renewal->payload(),
        ]);
    }

    private function isHistory(Request $request): bool
    {
        return $request->query('view') === 'history';
    }

    private function activeQuery(): Builder
    {
        return Loan::whereIn('loans.status', self::ACTIVE_STATUSES);
    }

    private function historyQuery(): Builder
    {
        return Loan::where('loans.status', Loan::STATUS_RETURNED);
    }

    /**
     * Pinjaman yang dikembalikan setelah jatuh tempo. Dihitung dari tanggal, bukan kolom late_days,
     * karena pinjaman lama bisa tidak menyimpan late_days.
     */
    private function lateReturnCondition(Builder $query): Builder
    {
        return $query->whereNotNull('due_date')->whereNotNull('return_date')->whereColumn('return_date', '>', 'due_date');
    }

    private function filteredQuery(Request $request): Builder
    {
        $today = now()->toDateString();
        $history = $this->isHistory($request);

        $query = $history
            ? $this->historyQuery()->with(['member', 'collection.catalog', 'returnedByAdmin'])
            : $this->activeQuery()->with(['member', 'collection.catalog', 'pendingRenewalRequest']);

        if ($history) {
            match ($request->query('tab', 'all')) {
                'late'    => $this->lateReturnCondition($query),
                'on_time' => $query->where(fn ($q) => $q->whereNull('due_date')->orWhereNull('return_date')->orWhereColumn('return_date', '<=', 'due_date')),
                default   => null,
            };
        } else {
            match ($request->query('tab', 'all')) {
                'overdue'   => $query->where('due_date', '<', $today),
                'due_today' => $query->whereDate('due_date', $today),
                'on_time'   => $query->where('due_date', '>', $today),
                'renewal'   => $query->whereHas('pendingRenewalRequest'),
                default     => null,
            };
        }

        if ($search = trim((string) $request->query('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('loan_number', 'like', "%{$search}%")
                    ->orWhereHas('collection', function ($cq) use ($search) {
                        $cq->where('barcode_no', 'like', "%{$search}%")
                            ->orWhereHas('catalog', fn ($kq) => $kq->where('title', 'like', "%{$search}%"));
                    })
                    ->orWhereHas('member', function ($mq) use ($search) {
                        $mq->where('name', 'like', "%{$search}%")
                            ->orWhere('member_no', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('job_category') && $request->query('job_category') !== 'all') {
            $query->whereHas('member', fn ($mq) => $mq->where('job_category', $request->query('job_category')));
        }

        if ($request->filled('date')) {
            $dateField = in_array($request->query('date_field'), self::DATE_FIELDS, true) ? $request->query('date_field') : 'loan_date';
            // Pinjaman aktif belum punya tanggal kembali
            if ($dateField === 'return_date' && ! $history) {
                $dateField = 'loan_date';
            }
            $query->whereDate($dateField, $request->query('date'));
        }

        $defaultSort = $history ? 'return_desc' : 'due_asc';
        $sortKey = $request->query('sort', $defaultSort);
        if (! $history && str_starts_with((string) $sortKey, 'return_')) {
            $sortKey = $defaultSort;
        }
        [$column, $direction] = self::SORTS[$sortKey] ?? self::SORTS[$defaultSort];

        return $query->orderBy($column, $direction)->orderBy('loans.id', 'desc');
    }

    private function stats(): array
    {
        $today = now()->toDateString();

        $total = $this->activeQuery()->count();
        $overdue = $this->activeQuery()->where('due_date', '<', $today)->count();
        $dueToday = $this->activeQuery()->whereDate('due_date', $today)->count();
        $onTime = $this->activeQuery()->where('due_date', '>', $today)->count();

        return [
            'total'      => $total,
            'on_time'    => $onTime,
            'due_today'  => $dueToday,
            'overdue'    => $overdue,
            // Pinjaman aktif yang dipinjam hari ini (yang sudah kembali tidak dihitung)
            'new_today'  => $this->activeQuery()->whereDate('loan_date', $today)->count(),
            'renewal_pending' => $this->activeQuery()->whereHas('pendingRenewalRequest')->count(),
            // Jumlah riwayat, untuk tombol tampilan "Riwayat selesai"
            'history_total' => $this->historyQuery()->count(),
        ];
    }

    private function historyStats(): array
    {
        $total = $this->historyQuery()->count();
        $late = $this->lateReturnCondition($this->historyQuery())->count();

        return [
            'total'          => $total,
            'late'           => $late,
            'on_time'        => $total - $late,
            'returned_today' => $this->historyQuery()->whereDate('return_date', now()->toDateString())->count(),
            'active_total'   => $this->activeQuery()->count(),
        ];
    }

    private function rowPayload(Loan $loan): array
    {
        $collection = $loan->collection;
        $catalog = $collection?->catalog;
        $member = $loan->member;
        $returned = $loan->status === Loan::STATUS_RETURNED;

        $today = now()->startOfDay();
        $daysLeft = $loan->due_date ? (int) $today->diffInDays($loan->due_date->copy()->startOfDay(), false) : null;

        $lateDays = 0;
        if ($returned && $loan->due_date && $loan->return_date) {
            $lateDays = max(0, (int) $loan->due_date->copy()->startOfDay()->diffInDays($loan->return_date->copy()->startOfDay(), false));
        }

        [$state, $stateLabel] = match (true) {
            $returned && $lateDays > 0 => ['returned_late', 'Dikembalikan Terlambat'],
            $returned                  => ['returned', 'Dikembalikan Tepat Waktu'],
            $daysLeft === null         => ['unknown', 'Tanpa Jatuh Tempo'],
            $daysLeft < 0              => ['overdue', 'Terlambat'],
            $daysLeft === 0            => ['due_today', 'Jatuh Tempo Hari Ini'],
            default                    => ['on_time', 'Tepat Waktu'],
        };

        return [
            'loan_id'         => $loan->id,
            'loan_number'     => $loan->loan_number,
            'status'          => $loan->status,
            'barcode_no'      => $collection?->barcode_no,
            'ddc_number'      => $catalog?->ddc_number,
            'call_number'     => $collection?->exemplar_call_number ?: $catalog?->catalog_call_number,
            'title'           => $catalog?->title,
            'author'          => $catalog?->author_main ?: $catalog?->author_corporate,
            'publisher'       => $catalog?->publisher,
            'publish_year'    => $catalog?->publish_year,
            'member'          => [
                'id'               => $member?->id,
                'name'             => $member?->name,
                'member_no'        => $member?->member_no,
                'job_category'     => $member?->job_category,
                'institution_name' => $member?->institution_name,
                'phone_number'     => $member?->phone_number,
            ],
            'loan_date'       => $loan->loan_date?->toDateString(),
            'due_date'        => $loan->due_date?->toDateString(),
            'return_date'     => $loan->return_date?->toDateString(),
            'extension_count' => (int) $loan->extension_count,
            'renewal_request' => $loan->relationLoaded('pendingRenewalRequest') ? $loan->pendingRenewalRequest?->payload() : null,
            'days_left'       => $returned ? null : $daysLeft,
            'late_days'       => $lateDays,
            'returned_by'     => $returned ? $loan->returnedByAdmin?->name : null,
            'state'           => $state,
            'state_label'     => $stateLabel,
        ];
    }
}
