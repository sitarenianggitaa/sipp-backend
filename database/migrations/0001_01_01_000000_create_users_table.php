<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();

            
            $table->string('nip', 50)->unique();
            $table->string('name');
            $table->string('password');

            $table->enum('role', ['superadmin', 'admin', 'operator'])->default('operator');
            $table->uuid('bidang_id')->nullable();
            $table->boolean('is_active')->default(true);

            
            $table->boolean('must_change_password')->default(false);

            $table->timestamp('last_login_at')->nullable();

            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['role', 'is_active']);
            $table->index('deleted_at');

            $table->foreign('bidang_id')
                  ->references('id')->on('bidang')
                  ->nullOnDelete();
        });


        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignUuid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
    }
};