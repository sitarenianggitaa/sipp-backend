<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kategori_pengaduan', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nama_kategori', 255);
            $table->unsignedInteger('urutan')->default(1);
            $table->uuid('bidang_id');
            $table->timestamps();
            $table->softDeletes();

            // Sentinel: 'ACTIVE' saat aktif, UUID saat ter-soft-delete.
            $table->string('deleted_marker', 36)->default('ACTIVE');

            $table->foreign('bidang_id')
                  ->references('id')->on('bidang')
                  ->restrictOnDelete();

            $table->unique(['nama_kategori', 'deleted_marker'], 'uniq_kategori_nama');
            $table->index(['bidang_id', 'urutan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kategori_pengaduan');
    }
};