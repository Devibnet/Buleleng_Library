<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Catalog;
use App\Models\Collection;
use App\Models\Loan;
use App\Models\Member;
use App\Services\PopularCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * DDC Class Definitions
     */
    protected array $ddcClasses = [
        '000' => ['name' => 'Karya Umum, Komputer & Informasi', 'color' => '#A855F7'],
        '100' => ['name' => 'Filsafat & Psikologi', 'color' => '#EC4899'],
        '200' => ['name' => 'Agama & Teologi', 'color' => '#3B82F6'],
        '300' => ['name' => 'Ilmu Sosial, Pendidikan & Hukum', 'color' => '#14B8A6'],
        '400' => ['name' => 'Bahasa & Linguistik', 'color' => '#06B6D4'],
        '500' => ['name' => 'Sains Murni & Matematika', 'color' => '#F59E0B'],
        '600' => ['name' => 'Teknologi & Terapan', 'color' => '#EAB308'],
        '700' => ['name' => 'Kesenian, Hiburan & Rekreasi', 'color' => '#84CC16'],
        '800' => ['name' => 'Sastra, Puisi & Bahasa', 'color' => '#6366F1'],
        '900' => ['name' => 'Sejarah, Biografi & Geografi', 'color' => '#F97316'],
    ];

    /**
     * Get aggregated Dashboard data from the database.
     */
    public function index(): JsonResponse
    {
        // 1. Core Summary Statistics
        $totalCatalogs = Catalog::count();
        $thisMonthCatalogs = Catalog::whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->count();
        $isbnVerified = Catalog::whereNotNull('isbn')->where('isbn', '!=', '')->count();

        $totalCollections = Collection::count();
        $availableCollections = Collection::where('availability_status', 'AVAILABLE')
            ->where('is_quarantine', false)
            ->count();
        $borrowedCollections = Collection::where('availability_status', 'BORROWED')->count();

        // Sama dengan jumlah baris di halaman Karantina Koleksi (tanpa menghitung dua kali
        // judul yang eksemplarnya sudah tercantum)
        $totalQuarantine = QuarantineController::countUniqueQuarantine();

        $missingDdc = Catalog::where(function ($q) {
            $q->whereNull('ddc_number')->orWhere('ddc_number', '');
        })->count();

        $digitalCount = Catalog::where(function ($q) {
            $q->where('material_type', 'like', '%digital%')
              ->orWhere('material_type', 'like', '%elektronik%')
              ->orWhere('material_type', 'like', '%e-book%');
        })->count();

        $totalMembers = Member::count();
        // Sirkulasi hari ini = transaksi peminjaman + pengembalian yang benar-benar terjadi hari ini
        // (reservasi yang batal / kedaluwarsa tidak dihitung)
        $todayLoans = Loan::whereDate('loan_date', Carbon::today())
            ->whereIn('status', ['BORROWED', 'RETURNED', 'OVERDUE'])
            ->count();
        $todayReturns = Loan::whereDate('return_date', Carbon::today())
            ->where('status', 'RETURNED')
            ->count();
        $todayCirculation = $todayLoans + $todayReturns;

        // 2. DDC Distribution Calculations
        $allCatalogs = Catalog::select('id', 'ddc_number', 'material_type')->get();
        $ddcCounts = array_fill_keys(array_keys($this->ddcClasses), 0);
        $unclassifiedCount = 0;

        foreach ($allCatalogs as $cat) {
            $ddc = trim((string)$cat->ddc_number);
            // Bersihkan simbol minus atau tanda kurung bila ada
            $cleaned = ltrim($ddc, '-([ ');
            if (strlen($cleaned) >= 1 && ctype_digit($cleaned[0])) {
                $hundredClass = $cleaned[0] . '00';
                if (isset($ddcCounts[$hundredClass])) {
                    $ddcCounts[$hundredClass]++;
                } else {
                    $unclassifiedCount++;
                }
            } else {
                $unclassifiedCount++;
            }
        }

        $ddcItems = [];
        foreach ($this->ddcClasses as $code => $meta) {
            $count = $ddcCounts[$code];
            $pct = $totalCatalogs > 0 ? round(($count / $totalCatalogs) * 100) : 0;
            $ddcItems[] = [
                'code'        => $code,
                'name'        => "{$code} - {$meta['name']}",
                'count'       => $count,
                'percentage'  => $pct,
            ];
        }

        // Urutkan DDC terbesar untuk bar display
        $sortedDdc = $ddcItems;
        usort($sortedDdc, fn($a, $b) => $b['count'] <=> $a['count']);
        $topDdc = array_slice($sortedDdc, 0, 5);

        // 3. Recent Processing & Cataloging Activities
        $recentCatalogs = Catalog::with(['collections'])
            ->latest('id')
            ->take(6)
            ->get()
            ->map(function ($cat) {
                // Katalog yang belum punya eksemplar fisik
                $status = 'Belum Ada Eksemplar';
                if ($cat->is_quarantine) {
                    $status = 'Karantina';
                } elseif (($cat->available_copies ?? 0) > 0 || $cat->collections->count() > 0) {
                    $status = 'OPAC';
                }

                $ddcClean = trim((string) $cat->ddc_number);

                // Hanya data yang benar-benar tercatat; yang kosong tidak diganti nama karangan
                $subtitleParts = array_filter([$cat->author_main, $cat->publisher]);

                return [
                    'id'       => $cat->id,
                    'title'    => $cat->title,
                    'subtitle' => implode(' • ', $subtitleParts),
                    'ddc'      => $ddcClean === '' ? null : $ddcClean,
                    'time'     => $cat->created_at?->format('d/m H:i'),
                    'status'   => $status,
                ];
            });

        // 4. Physical Condition Status
        // Keempat kategori dibuat saling eksklusif agar jumlahnya konsisten:
        // karantina/hilang > dipinjam > rusak (kolom physical_condition) > baik & siap rak.
        $isQuarantineOrLost = function ($q) {
            $q->where('is_quarantine', true)
              ->orWhereIn('availability_status', ['QUARANTINED', 'LOST', 'HILANG']);
        };
        $notQuarantineOrLost = function ($q) {
            $q->where('is_quarantine', false)
              ->whereNotIn('availability_status', ['QUARANTINED', 'LOST', 'HILANG']);
        };
        $isDamaged = function ($q) {
            $q->whereIn('physical_condition', ['Rusak', 'Rusak Ringan', 'Rusak Berat', 'Perlu Perbaikan'])
              ->orWhereIn('availability_status', ['DAMAGED', 'RUSAK', 'BINDING', 'REPAIR']);
        };

        $quarantineOrLostCount = Collection::where($isQuarantineOrLost)->count();
        $physicalBorrowedCount = Collection::where($notQuarantineOrLost)
            ->where('availability_status', 'BORROWED')
            ->count();
        $damagedCount = Collection::where($notQuarantineOrLost)
            ->where('availability_status', '!=', 'BORROWED')
            ->where($isDamaged)
            ->count();
        $goodConditionCount = Collection::where($notQuarantineOrLost)
            ->where('availability_status', 'AVAILABLE')
            ->where(function ($q) {
                $q->whereNull('physical_condition')
                  ->orWhereNotIn('physical_condition', ['Rusak', 'Rusak Ringan', 'Rusak Berat', 'Perlu Perbaikan']);
            })
            ->count();

        // Hitung persentase fisik (1 desimal agar kategori kecil tidak tampil 0%)
        $calcTotalCol = max($totalCollections, 1);
        $pct = fn ($count) => round(($count / $calcTotalCol) * 100, 1);

        $physicalStatus = [
            'good' => [
                'label'      => 'Kondisi Baik & Siap Rak',
                'count'      => $goodConditionCount,
                'percentage' => $pct($goodConditionCount),
            ],
            'borrowed' => [
                'label'      => 'Sedang Dipinjam Pemustaka',
                'count'      => $physicalBorrowedCount,
                'percentage' => $pct($physicalBorrowedCount),
            ],
            'damaged' => [
                'label'      => 'Rusak / Perlu Perbaikan',
                'count'      => $damagedCount,
                'percentage' => $pct($damagedCount),
            ],
            'quarantine_or_lost' => [
                'label'      => 'Karantina / Hilang',
                'count'      => $quarantineOrLostCount,
                'percentage' => $pct($quarantineOrLostCount),
            ],
        ];

        // 5. Top Circulation Books
        // Aturan hitung sama dengan "Paling Sering Dipinjam" di Beranda; bedanya hanya periode (bulan berjalan)
        $topCounts = PopularCatalogService::counts(3, now()->startOfMonth(), now()->endOfMonth());
        $topCatalogs = Catalog::whereIn('id', $topCounts->keys())
            ->get(['id', 'title', 'catalog_call_number', 'ddc_number'])
            ->keyBy('id');

        $topBooks = [];
        $rank = 1;
        foreach ($topCounts as $catalogId => $loanCount) {
            $t = $topCatalogs->get($catalogId);
            if (! $t) {
                continue;
            }
            $topBooks[] = [
                'rank'   => $rank,
                'title'  => $t->title,
                'callNo' => $t->catalog_call_number ?: null,
                'loans'  => "{$loanCount}x Pinjam",
            ];
            $rank++;
        }

        // 6. Problem Members & Circulation Cases Stats (Keranjang Anggota Bermasalah)
        $totalProblemCases = \App\Models\MemberCart::count();
        $activeProblemCases = \App\Models\MemberCart::where('is_resolved', false)->count();
        $uniqueProblemMembers = \App\Models\MemberCart::where('is_resolved', false)->distinct('member_id')->count('member_id');
        $problemMembersAll = \App\Models\MemberCart::distinct('member_id')->count('member_id');

        $problemByCategory = [
            'umum' => \App\Models\MemberCart::where('is_resolved', false)->whereHas('member', function ($q) {
                $q->where(function ($sq) {
                    $sq->whereNull('job_category')
                       ->orWhere('job_category', 'like', '%UMUM%')
                       ->orWhere('job_category', 'like', '%PNS%')
                       ->orWhere('job_category', 'like', '%ASN%')
                       ->orWhere('job_category', 'like', '%SWASTA%');
                });
            })->count(),
            'pelajar' => \App\Models\MemberCart::where('is_resolved', false)->whereHas('member', function ($q) {
                $q->where('job_category', 'like', '%PELAJAR%');
            })->count(),
            'mahasiswa' => \App\Models\MemberCart::where('is_resolved', false)->whereHas('member', function ($q) {
                $q->where('job_category', 'like', '%MAHASISWA%');
            })->count(),
        ];

        return response()->json([
            'success' => true,
            'message' => 'Data Dashboard Admin berhasil dimuat.',
            'data'    => [
                'stats' => [
                    'total_catalogs'          => $totalCatalogs,
                    'new_catalogs_this_month' => $thisMonthCatalogs,
                    'isbn_verified'           => $isbnVerified,
                    'total_collections'       => $totalCollections,
                    'available_collections'   => $availableCollections,
                    'borrowed_collections'    => $borrowedCollections,
                    'total_quarantine'        => $totalQuarantine,
                    'missing_ddc'             => $missingDdc,
                    'digital_count'           => $digitalCount,
                    'total_members'           => $totalMembers,
                    'today_circulation'       => $todayCirculation,
                    'problem_cases'           => $totalProblemCases,
                    'active_problem_cases'    => $activeProblemCases,
                    'unique_problem_members'  => $uniqueProblemMembers,
                    'problem_members_all'     => $problemMembersAll,
                    'problem_by_category'     => $problemByCategory,
                ],
                'ddc' => [
                    'all' => $ddcItems,
                    'top' => $topDdc,
                ],
                'recent_activities' => $recentCatalogs,
                'physical_status'   => $physicalStatus,
                'top_books'         => $topBooks,
                'problem_stats'     => [
                    'total_cases'            => $totalProblemCases,
                    'active_cases'           => $activeProblemCases,
                    'unique_members'         => $uniqueProblemMembers,
                    'by_category'            => $problemByCategory,
                ],
            ],
        ], 200);
    }

    /**
     * Scan Barcode / RFID / Item Number / Member No
     */
    public function scan(Request $request): JsonResponse
    {
        $code = trim($request->input('code', ''));

        if (empty($code)) {
            return response()->json([
                'success' => false,
                'message' => 'Kode barcode tidak boleh kosong.',
            ], 422);
        }

        // 1. Cek pada data Eksemplar Koleksi
        $collection = Collection::with('catalog')
            ->where('barcode_no', $code)
            ->orWhere('item_number', $code)
            ->orWhere('rfid_no', $code)
            ->first();

        if ($collection) {
            $catalog = $collection->catalog;
            $location = $collection->room_location_code ?: null;
            $statusText = $collection->is_quarantine ? 'Dalam Karantina' : match ($collection->availability_status) {
                'AVAILABLE'                                     => 'Tersedia di Rak',
                'BORROWED'                                      => 'Sedang Dipinjam',
                'PENDING_CHECK', 'READY_FOR_PICKUP', 'RESERVED' => 'Direservasi',
                \App\Models\Collection::STATUS_MISSING          => 'Perlu Dicari',
                'MAINTENANCE'                                   => 'Dalam Perawatan',
                'QUARANTINED'                                   => 'Dalam Karantina',
                'LOST'                                          => 'Hilang',
                default                                         => "Status: {$collection->availability_status}",
            };

            return response()->json([
                'success' => true,
                'type'    => 'collection',
                'message' => "Eksemplar \"{$catalog?->title}\" terdeteksi.",
                'data'    => [
                    'title'         => $catalog?->title,
                    'author'        => $catalog?->author_main,
                    'barcode_no'    => $collection->barcode_no,
                    'call_number'   => $collection->exemplar_call_number ?: $catalog?->catalog_call_number,
                    'location'      => $location,
                    'status'        => $statusText,
                    'is_quarantine' => (bool)$collection->is_quarantine,
                    'catalog_id'    => $catalog?->id,
                    'collection_id' => $collection->id,
                ],
            ], 200);
        }

        // 2. Cek pada data Anggota Perpustakaan
        $member = Member::where('member_no', $code)
            ->orWhere('phone_number', $code)
            ->orWhere('email', $code)
            ->first();

        if ($member) {
            return response()->json([
                'success' => true,
                'type'    => 'member',
                'message' => "Anggota \"{$member->name}\" ({$member->member_no}) terdeteksi.",
                'data'    => [
                    'name'        => $member->name,
                    'member_no'   => $member->member_no,
                    'institution' => $member->institution_name,
                    'category'    => $member->job_category,
                    'member_id'   => $member->id,
                ],
            ], 200);
        }

        return response()->json([
            'success' => false,
            'message' => "Barcode atau nomor identitas \"{$code}\" tidak ditemukan dalam database.",
        ], 404);
    }

    /**
     * Trigger synchronization and count recalibration
     */
    public function sync(): JsonResponse
    {
        $catalogs = Catalog::all();
        foreach ($catalogs as $cat) {
            $total = Collection::where('catalog_id', $cat->id)->count();
            $available = Collection::where('catalog_id', $cat->id)
                ->where('availability_status', 'AVAILABLE')
                ->where('is_quarantine', false)
                ->count();

            $cat->update([
                'total_copies'     => $total,
                'available_copies' => $available,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Sinkronisasi data database DAPD Buleleng selesai! Jumlah eksemplar & ketersediaan berhasil diperbarui.',
        ], 200);
    }
}
