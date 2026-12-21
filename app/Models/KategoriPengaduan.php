<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class KategoriPengaduan extends Model
{
    use HasUuids, SoftDeletes;

    protected $table = 'kategori_pengaduan';

    protected $fillable = ['nama_kategori', 'urutan', 'bidang_id'];

    protected function casts(): array
    {
        return ['urutan' => 'integer'];
    }

    protected static function booted(): void
    {
        // Auto-fill urutan kalau tidak dikirim.
        static::creating(function (KategoriPengaduan $k) {
            if ($k->urutan === null) {
                $k->urutan = ((int) static::max('urutan')) + 1;
            }
        });

        // Sentinel: 'ACTIVE' → UUID saat soft delete agar unique terbebas.
        static::deleting(function (KategoriPengaduan $k) {
            if ($k->isForceDeleting()) return;

            if ($k->deleted_marker === 'ACTIVE') {
                $k->deleted_marker = (string) Str::uuid();
                $k->saveQuietly();
            }
        });

        static::restoring(function (KategoriPengaduan $k) {
            $conflict = static::where('nama_kategori', $k->nama_kategori)
                ->where('deleted_marker', 'ACTIVE')
                ->where('id', '!=', $k->id)
                ->exists();

            if ($conflict) {
                throw new \RuntimeException(
                    "Tidak bisa restore: kategori '{$k->nama_kategori}' sudah ada."
                );
            }

            $k->deleted_marker = 'ACTIVE';
        });
    }

    public function bidang()
    {
        return $this->belongsTo(Bidang::class);
    }

    public function pengaduan()
    {
        return $this->hasMany(Pengaduan::class, 'kategori_id');
    }

    // Tiebreaker: urutan tidak unik → sort sekunder pakai nama.
    public function scopeOrdered($query)
    {
        return $query->orderBy('urutan')->orderBy('nama_kategori');
    }
}