<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dokumen_pelayanan', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('layanan_info_id');
            $table->enum('jenis', ['SOP', 'Standar Pelayanan', 'Maklumat Pelayanan']);
            $table->string('nama_file');
            $table->string('path_file');
            $table->unsignedBigInteger('jumlah_unduhan')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('layanan_info_id')
                  ->references('id')->on('layanan_info')
                  ->cascadeOnDelete();

            $table->index('jenis');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dokumen_pelayanan');
    }
};