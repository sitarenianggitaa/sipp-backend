<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class LogPenghapusan extends Model
{
    use HasUuids;

    protected $table = 'log_penghapusan';

    public $timestamps = false;

    protected $fillable = [
        'log_id',
        'deleted_by',
        'deleted_by_name',
        'reason',
        'deleted_at',
    ];

    protected function casts(): array
    {
        return ['deleted_at' => 'datetime'];
    }

    // withTrashed: log induk mungkin sudah di-soft-delete.
    public function log()
    {
        return $this->belongsTo(LogAktivitas::class, 'log_id')->withTrashed();
    }

    public function deletedBy()
    {
        return $this->belongsTo(User::class, 'deleted_by')->withTrashed();
    }
}