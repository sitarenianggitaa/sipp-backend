<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SurveiJawaban extends Model
{
    use HasUuids, SoftDeletes;

    protected $table = 'survei_jawaban';

    protected $fillable = ['survei_id', 'pertanyaan_id', 'nilai'];

    protected function casts(): array
    {
        return ['nilai' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (SurveiJawaban $j) {
            if ($j->isDirty('nilai') && ($j->nilai < 1 || $j->nilai > 6)) {
                throw new \InvalidArgumentException(
                    "Nilai jawaban harus 1-6. Diberikan: {$j->nilai}."
                );
            }
        });
    }

    public function survei()
    {
        return $this->belongsTo(Survei::class);
    }

    public function pertanyaan()
    {
        return $this->belongsTo(SurveiPertanyaan::class, 'pertanyaan_id');
    }
}