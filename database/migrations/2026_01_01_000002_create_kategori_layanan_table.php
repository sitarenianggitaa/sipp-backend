<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kategori_layanan', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nama_kategori');
            $table->unsignedInteger('urutan')->default(1);
            $table->timestamps();
            $table->softDeletes();

            // Sentinel: 'ACTIVE' saat aktif, UUID saat ter-soft-delete.
            $table->string('deleted_marker', 36)->default('ACTIVE');

            $table->unique(['nama_kategori', 'deleted_marker'], 'uniq_kategori_layanan_nama');
            $table->index('urutan');
            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kategori_layanan');
    }
};