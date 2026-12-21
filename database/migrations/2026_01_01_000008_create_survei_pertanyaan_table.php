<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('survei_pertanyaan', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('periode_id');

        
            $table->string('teks_pertanyaan', 650);

            $table->unsignedInteger('urutan')->default(1);
            $table->boolean('status')->default(true);
            $table->json('dipakai_untuk');
            $table->timestamps();
            $table->softDeletes();

            // Sentinel: 'ACTIVE' saat aktif, UUID saat ter-soft-delete.
            $table->string('deleted_marker', 36)->default('ACTIVE');

            $table->foreign('periode_id')
                  ->references('id')->on('periode_survei')
                  ->cascadeOnDelete();

            $table->unique(
                ['periode_id', 'urutan', 'deleted_marker'],
                'uniq_pertanyaan_urutan'
            );

            $table->unique(
                ['periode_id', 'teks_pertanyaan', 'deleted_marker'],
                'uniq_pertanyaan_teks'
            );

            $table->index(['periode_id', 'urutan']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survei_pertanyaan');
    }
};