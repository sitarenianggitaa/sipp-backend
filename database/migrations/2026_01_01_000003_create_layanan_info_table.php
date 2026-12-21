<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('layanan_info', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('kategori_layanan_id');
            $table->string('judul');
            $table->text('deskripsi');
            $table->longText('isi');
            $table->json('syarat');
            $table->string('estimasi_waktu');
            $table->enum('status', ['draft', 'published'])->default('draft');
            $table->uuid('created_by');
            $table->timestamps();
            $table->softDeletes();

            // Sentinel: 'ACTIVE' saat aktif, UUID saat ter-soft-delete.
            $table->string('deleted_marker', 36)->default('ACTIVE');

            $table->foreign('kategori_layanan_id')
                  ->references('id')->on('kategori_layanan')
                  ->restrictOnDelete();

            $table->foreign('created_by')
                  ->references('id')->on('users')
                  ->restrictOnDelete();

            $table->unique(
                ['kategori_layanan_id', 'judul', 'deleted_marker'],
                'uniq_layanan_judul_per_kategori'
            );
            $table->index(['kategori_layanan_id', 'status']);
            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('layanan_info');
    }
};