<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('survei_jawaban', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('survei_id');
            $table->uuid('pertanyaan_id');
            $table->unsignedTinyInteger('nilai');
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('survei_id')
                  ->references('id')->on('survei')
                  ->cascadeOnDelete();

            $table->foreign('pertanyaan_id')
                  ->references('id')->on('survei_pertanyaan')
                  ->restrictOnDelete();

            $table->unique(['survei_id', 'pertanyaan_id']);
            $table->index(['pertanyaan_id', 'nilai']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survei_jawaban');
    }
};