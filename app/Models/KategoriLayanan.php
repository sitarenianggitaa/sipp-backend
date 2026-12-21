<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class KategoriLayanan extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'kategori_layanan';

    protected $fillable = ['nama_kategori', 'urutan'];

    protected function casts(): array
    {
        return ['urutan' => 'integer'];
    }

    protected static function booted(): void
    {
        static::deleting(function (KategoriLayanan $k) {
            if ($k->isForceDeleting()) return;

            if ($k->deleted_marker === 'ACTIVE') {
                $k->deleted_marker = (string) Str::uuid();
                $k->saveQuietly();
            }
        });

        static::restoring(function (KategoriLayanan $k) {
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

    public function layanan()
    {
        return $this->hasMany(LayananInfo::class, 'kategori_layanan_id');
    }

    public function layananPublished()
    {
        return $this->hasMany(LayananInfo::class, 'kategori_layanan_id')
            ->where('status', 'published');
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('urutan');
    }
}