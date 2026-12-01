<?php

namespace App\Services;

use App\Models\Loan;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection as SupportCollection;

/**
 * Satu aturan "koleksi paling sering dipinjam" untuk Beranda publik dan Dashboard admin,
 * supaya kedua daftar hanya berbeda pada periode, bukan pada cara menghitung.
 *
 * Aturan:
 * - Dihitung per judul katalog (semua eksemplar satu judul dijumlahkan).
 * - Hanya peminjaman yang benar-benar terjadi: dipinjam, dikembalikan, terlambat, hilang.
 *   Reservasi yang batal / kedaluwarsa / belum diambil tidak dihitung.
 * - Judul yang sedang dikarantina tidak ikut.
 * - Jumlah sama: judul yang lebih baru (id lebih besar) di atas, agar urutan tetap stabil.
 */
class PopularCatalogService
{
    public const COUNTED_STATUSES = [
        Loan::STATUS_BORROWED,
        Loan::STATUS_RETURNED,
        Loan::STATUS_OVERDUE,
        Loan::STATUS_LOST,
    ];

    /**
     * @param  int  $limit  jumlah judul teratas
     * @param  CarbonInterface|null  $from  awal periode berdasarkan tanggal pinjam (null = sepanjang waktu)
     * @param  CarbonInterface|null  $to  akhir periode berdasarkan tanggal pinjam
     * @return SupportCollection<int, int> catalog_id => jumlah peminjaman, sudah terurut
     */
    public static function counts(int $limit, ?CarbonInterface $from = null, ?CarbonInterface $to = null): SupportCollection
    {
        return Loan::query()
            ->join('collections', 'loans.collection_id', '=', 'collections.id')
            ->join('catalogs', 'collections.catalog_id', '=', 'catalogs.id')
            ->where('catalogs.is_quarantine', false)
            ->whereIn('loans.status', self::COUNTED_STATUSES)
            ->when($from, fn ($q) => $q->where('loans.loan_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('loans.loan_date', '<=', $to))
            ->groupBy('collections.catalog_id')
            ->selectRaw('collections.catalog_id as catalog_id, COUNT(loans.id) as total')
            ->orderByDesc('total')
            ->orderByDesc('collections.catalog_id')
            ->limit($limit)
            ->pluck('total', 'catalog_id')
            ->map(fn ($total) => (int) $total);
    }
}
