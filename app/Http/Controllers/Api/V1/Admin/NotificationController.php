<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\Member;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Ringkasan tugas tertunda untuk lonceng notifikasi dan badge sidebar admin.
 *
 * Tidak ada tabel notifikasi: setiap angka dihitung langsung dari data, jadi notifikasi
 * hilang sendiri begitu tugasnya diselesaikan. Operator hanya menerima jenis sirkulasi,
 * sesuai menu yang bisa ia buka. Karantina dan Keranjang Bermasalah sengaja tidak dihitung
 * (keputusan pemilik): isinya kasus yang ditangani lama, bukan tugas baru, dan angkanya akan
 * menenggelamkan notifikasi lain.
 */
class NotificationController extends Controller
{
    private const CIRCULATION_ONLY_ROLES = ['operator'];

    /**
     * GET /api/v1/admin/notifications/summary
     */
    public function summary(Request $request): JsonResponse
    {
        $role = strtolower((string) $request->user()?->role);
        $circulationOnly = in_array($role, self::CIRCULATION_ONLY_ROLES, true);
        $today = now()->toDateString();

        $activeLoans = fn () => Loan::whereIn('status', [Loan::STATUS_BORROWED, Loan::STATUS_OVERDUE]);

        $items = [
            [
                'key'   => 'reservations_pending',
                'count' => Loan::whereNotNull('reservation_code')->where('status', Loan::STATUS_PENDING_CHECK)->count(),
                'path'  => '/admin/sirkulasi/reservasi',
                'latest_at' => Loan::whereNotNull('reservation_code')->where('status', Loan::STATUS_PENDING_CHECK)->max('created_at'),
            ],
            [
                'key'   => 'loans_overdue',
                'count' => $activeLoans()->whereNotNull('due_date')->where('due_date', '<', $today)->count(),
                'path'  => '/admin/sirkulasi/daftar?tab=overdue',
                'latest_at' => null,
            ],
            [
                'key'   => 'renewals_pending',
                'count' => $activeLoans()->whereHas('pendingRenewalRequest')->count(),
                'path'  => '/admin/sirkulasi/daftar?tab=renewal',
                'latest_at' => null,
            ],
        ];

        if (! $circulationOnly) {
            $items[] = [
                'key'   => 'members_pending_verification',
                'count' => Member::where('status', Member::STATUS_PENDING)->count(),
                'path'  => '/admin/entri-anggota?tab=verifikasi',
                'latest_at' => Member::where('status', Member::STATUS_PENDING)->max('created_at'),
            ];
        }

        $items = array_map(function (array $item) {
            $item['latest_at'] = $item['latest_at'] ? Carbon::parse($item['latest_at'])->toIso8601String() : null;
            return $item;
        }, $items);

        return response()->json([
            'success' => true,
            'data'    => [
                'total' => array_sum(array_column($items, 'count')),
                'items' => $items,
            ],
        ]);
    }
}
