<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Pengaduan extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'pengaduan';

    protected $fillable = [
        'kode_tiket',
        'kategori_id',
        'isi_pengaduan',
        'lampiran',
        'status',
        'sudah_dilihat',
        'operator_id',
        'bidang_id',
        'diteruskan_pada',
        'menunggu_konfirmasi_sejak',
        'status_kepuasan',
        'alasan_tidak_puas',
        'kepuasan_diisi_pada',
        'diselesaikan_pada',
        'close_type',
    ];

    protected $casts = [
        'sudah_dilihat'             => 'boolean',
        'diteruskan_pada'           => 'datetime',
        'menunggu_konfirmasi_sejak' => 'datetime',
        'kepuasan_diisi_pada'       => 'datetime',
        'diselesaikan_pada'         => 'datetime',
    ];

    public function kategori()
    {
        return $this->belongsTo(KategoriPengaduan::class, 'kategori_id');
    }

    // withTrashed: operator tetap tampil walau akun sudah di-soft-delete.
    public function operator()
    {
        return $this->belongsTo(User::class, 'operator_id')->withTrashed();
    }

    public function bidang()
    {
        return $this->belongsTo(Bidang::class, 'bidang_id');
    }

    public function balasan()
    {
        return $this->hasMany(PengaduanBalasan::class, 'pengaduan_id');
    }

    // True jika ditutup otomatis (auto_baru / auto_konfirmasi).
    public function getIsAutoClosedAttribute(): bool
    {
        return in_array($this->close_type, ['auto_baru', 'auto_konfirmasi'], true);
    }

    protected static function booted(): void
    {
        static::deleting(function (Pengaduan $p) {
            if ($p->isForceDeleting()) return;
            $p->balasan()->delete();
        });

        static::restoring(function (Pengaduan $p) {
            $p->balasan()->onlyTrashed()->restore();
        });
    }

    
}