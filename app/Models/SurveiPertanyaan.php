<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class SurveiPertanyaan extends Model
{
    use HasUuids, SoftDeletes;

    protected $table = 'survei_pertanyaan';

    protected $fillable = [
        'periode_id',
        'teks_pertanyaan',
        'urutan',
        'status',
        'dipakai_untuk',
    ];

    protected function casts(): array
    {
        return [
            'urutan'        => 'integer',
            'status'        => 'boolean',
            'dipakai_untuk' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (SurveiPertanyaan $p) {
            if ($p->isForceDeleting()) return;

            if ($p->deleted_marker === 'ACTIVE') {
                $p->deleted_marker = (string) Str::uuid();
                $p->saveQuietly();
            }
        });

        static::restoring(function (SurveiPertanyaan $p) {
            $conflict = static::where('periode_id', $p->periode_id)
                ->where('teks_pertanyaan', $p->teks_pertanyaan)
                ->where('deleted_marker', 'ACTIVE')
                ->where('id', '!=', $p->id)
                ->exists();

            if ($conflict) {
                throw new \RuntimeException(
                    'Tidak bisa restore: teks pertanyaan ini sudah ada di periode yang sama.'
                );
            }

            $p->deleted_marker = 'ACTIVE';
        });
    }

    public function periode(): BelongsTo
    {
        return $this->belongsTo(PeriodeSurvei::class, 'periode_id');
    }

    public function jawaban(): HasMany
    {
        return $this->hasMany(SurveiJawaban::class, 'pertanyaan_id');
    }
}