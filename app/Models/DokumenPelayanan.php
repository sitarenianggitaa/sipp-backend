<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class DokumenPelayanan extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'dokumen_pelayanan';

    protected $fillable = [
        'layanan_info_id',
        'jenis',
        'nama_file',
        'path_file',
        'jumlah_unduhan',
    ];

    protected function casts(): array
    {
        return ['jumlah_unduhan' => 'integer'];
    }

    
    public function layanan()
    {
        return $this->belongsTo(LayananInfo::class, 'layanan_info_id')->withTrashed();
    }
}