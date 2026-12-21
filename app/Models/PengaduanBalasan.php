<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PengaduanBalasan extends Model
{
    use HasUuids, SoftDeletes;

    protected $table = 'pengaduan_balasan';

    protected $fillable = [
        'pengaduan_id',
        'penulis_tipe',
        'penulis_id',
        'penulis_nama',
        'isi_balasan',
        'lampiran',
    ];

    protected function casts(): array
    {
        return ['deleted_at' => 'datetime'];
    }

    public function pengaduan()
    {
        return $this->belongsTo(Pengaduan::class);
    }

    public function penulis()
    {
        return $this->belongsTo(User::class, 'penulis_id')->withTrashed();
    }
}