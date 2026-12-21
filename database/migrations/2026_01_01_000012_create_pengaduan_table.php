<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengaduan', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kode_tiket', 30)->unique();
            $table->uuid('kategori_id');
            $table->text('isi_pengaduan');
            $table->string('lampiran')->nullable();

            $table->enum('status', [
                'baru', 'baru_diteruskan', 'diproses',
                'menunggu_konfirmasi', 'selesai',
            ])->default('baru');

            $table->boolean('sudah_dilihat')->default(false);

            $table->uuid('operator_id')->nullable();
            $table->uuid('bidang_id')->nullable();
            $table->timestamp('diteruskan_pada')->nullable();

            $table->timestamp('menunggu_konfirmasi_sejak')->nullable();
            $table->enum('status_kepuasan', ['puas', 'tidak_puas'])->nullable();
            $table->text('alasan_tidak_puas')->nullable();
            $table->timestamp('kepuasan_diisi_pada')->nullable();

            $table->timestamp('diselesaikan_pada')->nullable();

            // feedback = pengadu feedback; auto_baru/auto_konfirmasi = timeout.
            $table->enum('close_type', [
                'feedback', 'auto_baru', 'auto_konfirmasi',
            ])->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->foreign('kategori_id')
                  ->references('id')->on('kategori_pengaduan')
                  ->restrictOnDelete();

            $table->foreign('operator_id')
                  ->references('id')->on('users')
                  ->restrictOnDelete();

            $table->foreign('bidang_id')
                  ->references('id')->on('bidang')
                  ->nullOnDelete();

            $table->index(['status', 'created_at']);
            $table->index(['operator_id', 'status']);
            $table->index(['operator_id', 'sudah_dilihat']);
            $table->index('created_at');
            $table->index('close_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengaduan');
    }
};