<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_aplikasi', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nama');
            $table->string('logo')->nullable();
            $table->string('deskripsi_singkat');
            $table->string('url', 500);
            $table->unsignedInteger('urutan')->default(1);
            $table->boolean('status')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique('nama');
            $table->index(['status', 'urutan']);
            $table->unique('urutan');
            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_aplikasi');
    }
};