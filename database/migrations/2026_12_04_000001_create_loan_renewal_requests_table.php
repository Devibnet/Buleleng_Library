<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengajuan perpanjangan pinjaman oleh anggota dari halaman Pinjaman Saya.
 * Jatuh tempo baru berlaku setelah petugas menyetujuinya di Daftar Peminjaman.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loan_renewal_requests', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('loan_id')->constrained('loans')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->string('status', 20)->default('PENDING');
            $table->date('due_date_at_request');
            $table->date('new_due_date')->nullable();
            $table->foreignId('decided_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('rejection_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['loan_id', 'status']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_renewal_requests');
    }
};
