<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class PeriodeSurvei extends Model
{
    use HasUuids, SoftDeletes;

    protected $table = 'periode_survei';

    protected $fillable = [
        'nama', 'tahun', 'triwulan',
        'tanggal_mulai', 'tanggal_selesai', 'status',
    ];

    protected function casts(): array
    {
        return [
            'tahun'           => 'integer',
            'triwulan'        => 'integer',
            'tanggal_mulai'   => 'date',
            'tanggal_selesai' => 'date',
        ];
    }

    protected static function booted(): void
    {
        // Sentinel: 'ACTIVE' → UUID saat soft delete.
        static::deleting(function (PeriodeSurvei $p) {
            if ($p->isForceDeleting()) return;

            if ($p->deleted_marker === 'ACTIVE') {
                $p->deleted_marker = (string) Str::uuid();
                $p->saveQuietly();
            }
        });

        static::restoring(function (PeriodeSurvei $p) {
            $conflict = static::where('tahun', $p->tahun)
                ->where('triwulan', $p->triwulan)
                ->where('deleted_marker', 'ACTIVE')
                ->where('id', '!=', $p->id)
                ->exists();

            if ($conflict) {
                throw new \RuntimeException(
                    "Tidak bisa restore: periode Triwulan {$p->triwulan} {$p->tahun} sudah ada."
                );
            }

            $p->deleted_marker = 'ACTIVE';
        });
    }

    public static function aktifSekarang(): ?self
    {
        return static::where('status', 'aktif')->first();
    }
}