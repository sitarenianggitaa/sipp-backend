<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Bidang extends Model
{
    use HasUuids, SoftDeletes;

    protected $table = 'bidang';

    protected $fillable = ['nama_bidang', 'deskripsi'];

    protected static function booted(): void
    {
        // Sentinel: 'ACTIVE' → UUID saat soft delete agar unique
        // constraint (nama_bidang, deleted_marker) terbebas.
        static::deleting(function (Bidang $b) {
            if ($b->isForceDeleting()) {
                return;
            }

            if ($b->deleted_marker === 'ACTIVE') {
                $b->deleted_marker = (string) Str::uuid();
                $b->saveQuietly();
            }
        });

        // Saat restore: pastikan tidak bentrok dengan bidang aktif lain
        // yang kebetulan sudah memakai nama yang sama, lalu kembalikan
        // sentinel ke 'ACTIVE'.
        static::restoring(function (Bidang $b) {
            $conflict = static::where('nama_bidang', $b->nama_bidang)
                ->where('deleted_marker', 'ACTIVE')
                ->where('id', '!=', $b->id)
                ->exists();

            if ($conflict) {
                throw new \RuntimeException(
                    "Tidak bisa restore: bidang '{$b->nama_bidang}' sudah ada."
                );
            }

            $b->deleted_marker = 'ACTIVE';
        });
    }

    
    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function kategoriPengaduan()
    {
        return $this->hasMany(KategoriPengaduan::class);
    }

    public function scopeAktif($query)
    {
        return $query->where('deleted_marker', 'ACTIVE');
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('nama_bidang');
    }
}