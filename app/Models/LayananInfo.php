<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class LayananInfo extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'layanan_info';

    protected $fillable = [
        'kategori_layanan_id',
        'judul',
        'deskripsi',
        'isi',
        'syarat',
        'estimasi_waktu',
        'status',
        'created_by',
    ];

    protected function casts(): array
    {
        return ['syarat' => 'array'];
    }

    protected static function booted(): void
    {
        static::deleting(function (LayananInfo $l) {

            if ($l->isForceDeleting()) {
                throw new \RuntimeException('Hard delete LayananInfo tidak diizinkan. Gunakan soft delete.');
            }

            if ($l->deleted_marker === 'ACTIVE') {
                $l->deleted_marker = (string) Str::uuid();
                $l->saveQuietly();
            }

            // Cascade soft delete ke dokumen.
            $l->dokumen()->delete();
        });

        static::restoring(function (LayananInfo $l) {
            $conflict = static::where('kategori_layanan_id', $l->kategori_layanan_id)
                ->where('judul', $l->judul)
                ->where('deleted_marker', 'ACTIVE')
                ->where('id', '!=', $l->id)
                ->exists();

            if ($conflict) {
                throw new \RuntimeException(
                    'Tidak bisa restore: sudah ada layanan aktif dengan judul sama di kategori ini.'
                );
            }

            $l->deleted_marker = 'ACTIVE';
            $l->dokumen()->onlyTrashed()->restore();
        });
    }

    public function kategori()
    {
        return $this->belongsTo(KategoriLayanan::class, 'kategori_layanan_id');
    }

    public function dokumen()
    {
        return $this->hasMany(DokumenPelayanan::class, 'layanan_info_id');
    }

    // withTrashed: user pembuat tetap tampil walau sudah di-soft-delete.
    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function scopePublished($query)
    {
        return $query->where('status', 'published');
    }

    public function scopeDraft($query)
    {
        return $query->where('status', 'draft');
    }
}