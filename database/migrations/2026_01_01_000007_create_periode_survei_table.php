<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('periode_survei', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nama', 100);
            $table->unsignedSmallInteger('tahun');
            $table->unsignedTinyInteger('triwulan');
            $table->date('tanggal_mulai');
            $table->date('tanggal_selesai');
            $table->enum('status', ['aktif', 'nonaktif'])->default('nonaktif');
            $table->timestamps();
            $table->softDeletes();

            // Sentinel: 'ACTIVE' saat aktif, UUID saat ter-soft-delete.
            $table->string('deleted_marker', 36)->default('ACTIVE');

            $table->unique(
                ['tahun', 'triwulan', 'deleted_marker'],
                'uniq_periode_tahun_triwulan'
            );
            $table->index(['status', 'deleted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('periode_survei');
    }
};