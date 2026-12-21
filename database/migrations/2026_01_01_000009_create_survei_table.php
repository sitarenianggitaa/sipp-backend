<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('survei', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('periode_id');
            $table->uuid('jenis_layanan_survei_id');
            $table->string('nama_pengisi', 255);
            $table->string('no_hp', 20);
            $table->char('jenis_kelamin', 1);
            $table->unsignedTinyInteger('umur');
            $table->string('pendidikan_terakhir', 30);
            $table->date('tanggal_menerima_layanan')->nullable();
            $table->string('pekerjaan', 50)->nullable();
            $table->boolean('is_disabilitas')->default(false);
            $table->string('jenis_disabilitas', 30)->nullable();
            $table->text('saran')->nullable();
            $table->timestamp('submitted_at')->useCurrent();
            $table->timestamps();
            $table->softDeletes();

            // Sentinel: 'ACTIVE' saat aktif, UUID saat ter-soft-delete.
            $table->string('deleted_marker', 36)->default('ACTIVE');

            $table->foreign('periode_id')
                  ->references('id')->on('periode_survei')
                  ->restrictOnDelete();

            $table->foreign('jenis_layanan_survei_id')
                  ->references('id')->on('jenis_layanan_survei')
                  ->restrictOnDelete();

            $table->unique(
                ['periode_id', 'nama_pengisi', 'no_hp', 'jenis_layanan_survei_id', 'deleted_marker'],
                'uniq_responden_per_layanan'
            );

            $table->index('submitted_at');
            $table->index(['periode_id', 'submitted_at']);
            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survei');
    }
};