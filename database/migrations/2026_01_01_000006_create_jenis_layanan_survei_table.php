<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jenis_layanan_survei', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nama_jenis', 255);
            $table->unsignedInteger('urutan')->default(1);
            $table->boolean('status')->default(true);
            $table->timestamps();
            $table->softDeletes();

            // Sentinel: 'ACTIVE' saat aktif, UUID saat ter-soft-delete.
            $table->string('deleted_marker', 36)->default('ACTIVE');

            $table->unique(['nama_jenis', 'deleted_marker'], 'uniq_jenis_nama');
            $table->index(['status', 'urutan']);
            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jenis_layanan_survei');
    }
};