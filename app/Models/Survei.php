<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Survei extends Model
{
    use HasUuids, SoftDeletes;

    protected $table = 'survei';

    // deleted_marker & submitted_at tidak di $fillable:
    // - deleted_marker: di-set oleh booted()
    // - submitted_at: default DB useCurrent()
    protected $fillable = [
        'periode_id',
        'jenis_layanan_survei_id',
        'nama_pengisi',
        'no_hp',
        'jenis_kelamin',
        'umur',
        'pendidikan_terakhir',
        'tanggal_menerima_layanan',
        'pekerjaan',
        'is_disabilitas',
        'jenis_disabilitas',
        'saran',
    ];

    protected function casts(): array
    {
        return [
            'umur'                     => 'integer',
            'tanggal_menerima_layanan' => 'date',
            'is_disabilitas'           => 'boolean',
            'submitted_at'             => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (Survei $s) {
            if ($s->isForceDeleting()) {
                return;
            }

            // Soft delete: set marker ke UUID agar unique terbebas.
            if ($s->deleted_marker === 'ACTIVE') {
                $s->deleted_marker = (string) Str::uuid();
                $s->saveQuietly();
            }

            $s->jawaban()->delete();
        });

        static::restoring(function (Survei $s) {
            
            $conflict = static::where('periode_id', $s->periode_id)
                ->where('nama_pengisi', $s->nama_pengisi)
                ->where('no_hp', $s->no_hp)
                ->where('jenis_layanan_survei_id', $s->jenis_layanan_survei_id)
                ->where('deleted_marker', 'ACTIVE')
                ->where('id', '!=', $s->id)
                ->exists();

            if ($conflict) {
                throw new \RuntimeException(
                    'Tidak bisa restore: sudah ada responden aktif dengan data yang sama.'
                );
            }

            $s->deleted_marker = 'ACTIVE';

            $s->jawaban()->onlyTrashed()->restore();
        });
    }

    public function periode()
    {
        return $this->belongsTo(PeriodeSurvei::class, 'periode_id');
    }

    public function jenisLayanan()
    {
        return $this->belongsTo(JenisLayananSurvei::class, 'jenis_layanan_survei_id');
    }

    public function jawaban()
    {
        return $this->hasMany(SurveiJawaban::class, 'survei_id');
    }

    public function jawabanWithTrashed()
    {
        return $this->hasMany(SurveiJawaban::class, 'survei_id')->withTrashed();
    }
}