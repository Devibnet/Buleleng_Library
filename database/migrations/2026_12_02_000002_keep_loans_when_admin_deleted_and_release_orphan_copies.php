<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1. Menghapus akun petugas tidak lagi ikut menghapus pinjaman yang pernah dicatatnya.
 *    Sebelumnya loans.created_by_user_id memakai ON DELETE CASCADE, sehingga pinjaman aktif ikut hilang
 *    dan eksemplarnya tertinggal berstatus "dipinjam" tanpa catatan pinjaman. Sekarang SET NULL,
 *    sama seperti returned_by_user_id.
 *
 * 2. Eksemplar yang berstatus sirkulasi tanpa transaksi yang memegangnya dikembalikan ke rak:
 *    - BORROWED tanpa pinjaman BORROWED/OVERDUE
 *    - PENDING_CHECK / READY_FOR_PICKUP / RESERVED tanpa reservasi aktif berstatus sama
 *    Contoh yang ditemukan 2 Desember 2026: BC-20261120-45483 ("The Buku Seajrah"), diubah menjadi
 *    "dipinjam" lewat form edit eksemplar sebelum form itu dijaga (commit ed9ae12, 25 November 2026).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropForeign('loans_created_by_user_id_foreign');
            $table->foreign('created_by_user_id')->references('id')->on('admins')->nullOnDelete();
        });

        $holders = [
            'BORROWED'         => ['BORROWED', 'OVERDUE'],
            'PENDING_CHECK'    => ['PENDING_CHECK'],
            'READY_FOR_PICKUP' => ['READY_FOR_PICKUP'],
            'RESERVED'         => ['RESERVED'],
        ];

        $catalogIds = [];
        foreach ($holders as $collectionStatus => $loanStatuses) {
            $orphans = DB::table('collections as c')
                ->where('c.availability_status', $collectionStatus)
                ->whereNotExists(fn ($q) => $q->from('loans as l')
                    ->whereColumn('l.collection_id', 'c.id')
                    ->whereIn('l.status', $loanStatuses))
                ->get(['c.id', 'c.catalog_id']);

            if ($orphans->isEmpty()) {
                continue;
            }

            DB::table('collections')
                ->whereIn('id', $orphans->pluck('id'))
                ->update(['availability_status' => 'AVAILABLE', 'updated_at' => now()]);

            $catalogIds = array_merge($catalogIds, $orphans->pluck('catalog_id')->all());
        }

        // Hitung ulang stok katalog yang eksemplarnya berubah (aturan sama dengan Catalog::recalculateCopies)
        foreach (array_unique(array_filter($catalogIds)) as $catalogId) {
            $total = DB::table('collections')->where('catalog_id', $catalogId)->count();
            $available = DB::table('collections')
                ->where('catalog_id', $catalogId)
                ->where('availability_status', 'AVAILABLE')
                ->where('is_quarantine', false)
                ->where(fn ($q) => $q->whereNull('physical_condition')
                    ->orWhereNotIn('physical_condition', ['Rusak', 'Rusak Ringan', 'Rusak Berat', 'Hilang']))
                ->count();

            DB::table('catalogs')->where('id', $catalogId)->update([
                'total_copies'     => $total,
                'available_copies' => $available,
            ]);
        }
    }

    public function down(): void
    {
        // Eksemplar yang sudah dikembalikan ke rak tidak dibuat "dipinjam" lagi
        Schema::table('loans', function (Blueprint $table) {
            $table->dropForeign('loans_created_by_user_id_foreign');
            $table->foreign('created_by_user_id')->references('id')->on('admins')->cascadeOnDelete();
        });
    }
};
