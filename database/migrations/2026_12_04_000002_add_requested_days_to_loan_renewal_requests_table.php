<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anggota memilih sendiri berapa hari perpanjangan yang diminta (1 sampai lama pinjam di Pengaturan Website).
 * Pengajuan lama yang kosong memakai lama pinjam saat disetujui.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loan_renewal_requests', function (Blueprint $table) {
            $table->unsignedTinyInteger('requested_days')->nullable()->after('due_date_at_request');
        });
    }

    public function down(): void
    {
        Schema::table('loan_renewal_requests', function (Blueprint $table) {
            $table->dropColumn('requested_days');
        });
    }
};
