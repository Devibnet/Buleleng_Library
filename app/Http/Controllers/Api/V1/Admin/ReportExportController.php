<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminActivityLogger;
use App\Services\ReportExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Halaman Laporan & Statistik: pratinjau dan data lengkap per jenis laporan; PDF (judul + tabel) disusun di browser.
 */
class ReportExportController extends Controller
{
    public function __construct(private readonly ReportExportService $reports)
    {
    }

    /** GET /api/v1/admin/report-exports/options */
    public function options(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Pilihan filter laporan berhasil dimuat.',
            'data'    => $this->reports->options(),
        ]);
    }

    /** GET /api/v1/admin/report-exports/{type} — jumlah data dan 10 baris pertama sesuai filter. */
    public function preview(Request $request, string $type): JsonResponse
    {
        $report = $this->reports->build($type, $request->query(), ReportExportService::PREVIEW_ROWS);

        return response()->json([
            'success' => true,
            'message' => 'Pratinjau laporan berhasil dimuat.',
            'data'    => $report + ['max_rows' => ReportExportService::MAX_ROWS],
        ]);
    }

    /**
     * GET /api/v1/admin/report-exports/{type}/data — seluruh baris sesuai filter (maks. MAX_ROWS)
     * untuk disusun menjadi PDF di browser. Dompdf di server terlalu lambat untuk ribuan baris.
     */
    public function data(Request $request, string $type, AdminActivityLogger $logger): JsonResponse
    {
        $count = $this->reports->build($type, $request->query(), 0);

        // Filter tanpa data tetap boleh dicetak: PDF berisi judul, filter, dan keterangan "Data tidak tersedia"
        if ($count['total'] > ReportExportService::MAX_ROWS) {
            return response()->json([
                'success' => false,
                'message' => 'Data terlalu banyak (' . number_format($count['total'], 0, ',', '.') . ' baris). '
                    . 'Persempit filter agar maksimal ' . number_format(ReportExportService::MAX_ROWS, 0, ',', '.') . ' baris per PDF.',
            ], 422);
        }

        $report = $count['total'] === 0 ? $count : $this->reports->build($type, $request->query());
        $report['printed_at'] = now()->locale('id')->translatedFormat('d F Y, H:i');

        $admin = $request->user();
        $name = trim((string) ($admin->name ?? ''));
        $username = trim((string) ($admin->username ?? ''));
        $report['printed_by'] = match (true) {
            $name !== '' && $username !== '' => "{$name} ({$username})",
            $name !== '' => $name,
            $username !== '' => $username,
            default => 'Admin',
        };

        $logger->log(
            $request,
            $request->user(),
            'report_exported',
            null,
            [],
            "Mengekspor {$report['title']} ({$report['total']} baris). {$report['filter_summary']}",
            null,
            'Laporan & Statistik'
        );

        return response()->json([
            'success' => true,
            'message' => 'Data laporan siap dicetak.',
            'data'    => $report,
        ]);
    }
}
