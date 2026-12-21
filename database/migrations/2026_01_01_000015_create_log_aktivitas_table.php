<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('log_aktivitas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('admin_id')->nullable();
            $table->string('admin_name');
            $table->string('admin_role', 20);
            $table->string('action', 100);
            $table->text('description');
            $table->json('data')->nullable();
            $table->timestamps();

            // Soft delete manual (meta-log terpisah di log_penghapusan).
            $table->timestamp('deleted_at')->nullable();
            $table->uuid('deleted_by')->nullable();
            $table->text('deletion_reason')->nullable();

            $table->foreign('admin_id')
                  ->references('id')->on('users')
                  ->restrictOnDelete();

            $table->foreign('deleted_by')
                  ->references('id')->on('users')
                  ->nullOnDelete();

            $table->index(['admin_id', 'created_at']);
            $table->index(['action', 'created_at']);
            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_aktivitas');
    }
};