<?php

use App\Models\Collection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seragamkan kolom AKSES eksemplar ke dua pilihan baku form (Collection::ACCESS_OPTIONS).
 *
 * Hasil impor stock opname berisi ejaan beragam: "Dapat Dipinjem", "Dapat dipinjam", "Tidak Dapat dipinjam",
 * "Hanya Baca di Tempat", atau kosong. Aturan pemetaannya sama dengan Collection::isBorrowableAccess:
 * mengandung "tidak" atau "hanya baca" → "Tidak Dapat Dipinjam", selain itu (termasuk kosong) → "Dapat Dipinjam".
 * Jadi status boleh-tidaknya dipinjam setiap eksemplar tidak berubah, hanya tulisannya yang dirapikan.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Collation kolom tidak membedakan huruf besar-kecil, jadi pembanding memakai BINARY agar
        // "Dapat dipinjam" tetap dianggap berbeda dari "Dapat Dipinjam" dan ikut dirapikan.
        $notBorrowable = function ($query) {
            $query->where(function ($q) {
                foreach (Collection::ACCESS_NOT_BORROWABLE_KEYWORDS as $keyword) {
                    $q->orWhereRaw('LOWER(access_type) LIKE ?', ['%' . $keyword . '%']);
                }
            });
        };

        DB::table('collections')
            ->where($notBorrowable)
            ->where(fn ($q) => $q->whereNull('access_type')->orWhereRaw('BINARY access_type <> ?', [Collection::ACCESS_NOT_BORROWABLE]))
            ->update(['access_type' => Collection::ACCESS_NOT_BORROWABLE]);

        DB::table('collections')
            ->where(fn ($q) => $q->whereNull('access_type')->orWhereNot($notBorrowable))
            ->where(fn ($q) => $q->whereNull('access_type')->orWhereRaw('BINARY access_type <> ?', [Collection::ACCESS_BORROWABLE]))
            ->update(['access_type' => Collection::ACCESS_BORROWABLE]);
    }

    /**
     * Ejaan lama tidak disimpan, jadi tidak bisa dikembalikan. Status pinjamnya sendiri tidak berubah,
     * sehingga rollback tidak diperlukan.
     */
    public function down(): void
    {
    }
};
