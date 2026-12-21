<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PortalAplikasi extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'portal_aplikasi';

    protected $fillable = [
        'nama', 'logo', 'deskripsi_singkat', 'url', 'urutan', 'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => 'boolean',
            'urutan' => 'integer',
        ];
    }

    public function scopeAktif($query)
    {
        return $query->where('status', true)->orderBy('urutan');
    }
}