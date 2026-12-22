<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Status proses latar belakang (queue worker) yang dimulai petugas, mis. simpan katalog atau
 * terima/tolak pendaftar. Frontend menanyakan status ini untuk menampilkan notifikasi akhir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('background_tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->string('type', 60);
            $table->string('label', 255);
            $table->string('status', 20)->default('queued'); // queued | processing | succeeded | failed
            $table->text('message')->nullable();
            $table->json('result')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['admin_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('background_tasks');
    }
};
