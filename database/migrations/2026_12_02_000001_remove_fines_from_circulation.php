<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DAPD Buleleng tidak memberlakukan sanksi denda (dikonfirmasi lewat wawancara, 2 Desember 2026).
 * Sanksi yang berlaku hanya pembekuan hak pinjam sampai kasus selesai.
 *
 * Migrasi ini menghapus seluruh jejak denda:
 * - kolom loans.fine_amount, member_carts.fine_amount, member_carts.paid_amount
 * - pengaturan fine_per_day
 * - jenis kasus DENDA_MENUMPUK (menjadi TELAT)
 * - catatan pembayaran cicilan di riwayat tindak lanjut dan teks kasus yang menyebut nominal denda
 *
 * Nominal denda dan cicilan lama tidak bisa dikembalikan oleh down().
 */
return new class extends Migration
{
    // Kalimat lama (data contoh seeder) dan penggantinya
    private const TEXT_REPLACEMENTS = [
        ' Tarif denda: Rp 1.000/hari per buku.' => '',
        ' atau membayar biaya ganti rugi Rp 145.000' => '',
        ' Biaya perbaikan jilid ulang dan denda kerusakan Rp 75.000.' => ' Anggota diminta mengganti buku.',
        '3 Koleksi Buku Balik Terlambat, denda tertunggak belum lunas kasir. Telah disepakati skema cicilan 3 tahap.' => '3 koleksi buku belum dikembalikan setelah jatuh tempo.',
        'Sisa cicilan: Rp 118.000' => 'Menunggu buku dikembalikan',
        'Cicilan 1: Rp 50.000' => 'Terlambat',
        'Cicilan ganti rugi berjalan' => 'Menunggu buku pengganti',
    ];

    public function up(): void
    {
        DB::table('member_carts')->where('problem_type', 'DENDA_MENUMPUK')->update(['problem_type' => 'TELAT']);

        foreach (['description', 'action_notes', 'late_duration_text'] as $column) {
            foreach (self::TEXT_REPLACEMENTS as $old => $new) {
                DB::table('member_carts')
                    ->where($column, 'like', '%' . $old . '%')
                    ->update([$column => DB::raw('REPLACE(' . $column . ', ' . DB::getPdo()->quote($old) . ', ' . DB::getPdo()->quote($new) . ')')]);
            }
        }

        // Riwayat tindak lanjut: buang entri pembayaran cicilan dan kunci payment_made
        DB::table('member_carts')->whereNotNull('followup_history')->orderBy('id')->each(function ($cart) {
            $history = json_decode($cart->followup_history, true);
            if (! is_array($history)) {
                return;
            }

            $cleaned = collect($history)
                ->reject(fn ($entry) => ! empty($entry['payment_made'])
                    || preg_match('/cicilan/i', ($entry['action'] ?? '') . ' ' . ($entry['notes'] ?? '')))
                ->map(fn ($entry) => collect($entry)->except('payment_made')->all())
                ->values()
                ->all();

            if ($cleaned !== $history) {
                DB::table('member_carts')->where('id', $cart->id)->update(['followup_history' => json_encode($cleaned)]);
            }
        });

        // Salinan kasus pada identitas yang dikunci juga tidak menyimpan nominal denda
        if (Schema::hasTable('locked_identity_numbers')) {
            DB::table('locked_identity_numbers')->whereNotNull('cases')->orderBy('id')->each(function ($lock) {
                $cases = json_decode($lock->cases, true);
                if (! is_array($cases)) {
                    return;
                }
                $cleaned = array_map(fn ($c) => is_array($c) ? collect($c)->except(['fine_amount', 'paid_amount'])->all() : $c, $cases);
                if ($cleaned !== $cases) {
                    DB::table('locked_identity_numbers')->where('id', $lock->id)->update(['cases' => json_encode($cleaned)]);
                }
            });
        }

        DB::table('settings')->where('key', 'fine_per_day')->delete();

        if (Schema::hasColumn('loans', 'fine_amount')) {
            Schema::table('loans', fn (Blueprint $table) => $table->dropColumn('fine_amount'));
        }

        $cartColumns = array_values(array_filter(['fine_amount', 'paid_amount'], fn ($c) => Schema::hasColumn('member_carts', $c)));
        if ($cartColumns) {
            Schema::table('member_carts', fn (Blueprint $table) => $table->dropColumn($cartColumns));
        }
    }

    public function down(): void
    {
        // Kolom dikembalikan kosong (0); nominal lama tidak tersimpan lagi
        if (! Schema::hasColumn('loans', 'fine_amount')) {
            Schema::table('loans', fn (Blueprint $table) => $table->decimal('fine_amount', 12, 2)->default(0));
        }
        if (! Schema::hasColumn('member_carts', 'fine_amount')) {
            Schema::table('member_carts', fn (Blueprint $table) => $table->decimal('fine_amount', 12, 2)->default(0)->after('description'));
        }
        if (! Schema::hasColumn('member_carts', 'paid_amount')) {
            Schema::table('member_carts', fn (Blueprint $table) => $table->decimal('paid_amount', 12, 2)->default(0)->after('fine_amount'));
        }
    }
};
