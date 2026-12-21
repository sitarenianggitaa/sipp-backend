<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengaduan_balasan', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('pengaduan_id');
            $table->enum('penulis_tipe', ['pengadu', 'operator']);
            $table->uuid('penulis_id')->nullable();
            $table->string('penulis_nama');
            $table->text('isi_balasan');
            $table->string('lampiran')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('pengaduan_id')
                  ->references('id')->on('pengaduan')
                  ->cascadeOnDelete();

            $table->foreign('penulis_id')
                  ->references('id')->on('users')
                  ->nullOnDelete();

            $table->index(['pengaduan_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengaduan_balasan');
    }
};