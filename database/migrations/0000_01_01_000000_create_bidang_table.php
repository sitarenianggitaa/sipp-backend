<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bidang', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nama_bidang');
            $table->text('deskripsi')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->string('deleted_marker', 36)->default('ACTIVE');
            $table->unique(['nama_bidang', 'deleted_marker'], 'uniq_bidang_nama');

            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bidang');
    }
};