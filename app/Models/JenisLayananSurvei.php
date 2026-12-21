<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class JenisLayananSurvei extends Model
{
    use HasUuids, SoftDeletes;

    protected $table = 'jenis_layanan_survei';

    protected $fillable = ['nama_jenis', 'urutan', 'status'];

    protected function casts(): array
    {
        return [
            'urutan' => 'integer',
            'status' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Auto-fill urutan kalau tidak dikirim.
        static::creating(function (JenisLayananSurvei $j) {
            if ($j->urutan === null) {
                $j->urutan = ((int) static::max('urutan')) + 1;
            }
        });

        // Sentinel: 'ACTIVE' → UUID saat soft delete.
        static::deleting(function (JenisLayananSurvei $j) {
            if ($j->isForceDeleting()) return;

            if ($j->deleted_marker === 'ACTIVE') {
                $j->deleted_marker = (string) Str::uuid();
                $j->saveQuietly();
            }
        });

        static::restoring(function (JenisLayananSurvei $j) {
            $conflict = static::where('nama_jenis', $j->nama_jenis)
                ->where('deleted_marker', 'ACTIVE')
                ->where('id', '!=', $j->id)
                ->exists();

            if ($conflict) {
                throw new \RuntimeException(
                    "Tidak bisa restore: nama '{$j->nama_jenis}' sudah dipakai."
                );
            }

            $j->deleted_marker = 'ACTIVE';
        });
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('urutan')->orderBy('nama_jenis');
    }
}