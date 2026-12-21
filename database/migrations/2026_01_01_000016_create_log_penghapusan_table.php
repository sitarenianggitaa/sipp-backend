<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('log_penghapusan', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('log_id');
            $table->uuid('deleted_by');
            $table->string('deleted_by_name');
            $table->text('reason');
            $table->timestamp('deleted_at')->useCurrent();

            // restrictOnDelete: meta-log adalah bukti audit, tidak boleh
            // hilang implisit saat log induk di-force-delete.
            $table->foreign('log_id')
                  ->references('id')->on('log_aktivitas')
                  ->restrictOnDelete();

            $table->foreign('deleted_by')
                  ->references('id')->on('users')
                  ->restrictOnDelete();

            $table->index('deleted_at');
            $table->index('log_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_penghapusan');
    }
};