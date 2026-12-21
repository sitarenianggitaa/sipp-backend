<?php

namespace Tests\Unit\Models;

use App\Models\PeriodeSurvei;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PeriodeSurveiTest extends TestCase
{
    use RefreshDatabase;

    public function test_aktif_sekarang_null_jika_tidak_ada_periode_berstatus_aktif(): void
    {
        PeriodeSurvei::create([
            'nama'            => 'Masa Lalu',
            'tahun'           => 2020,
            'triwulan'        => 1,
            'tanggal_mulai'   => now()->subYears(2)->toDateString(),
            'tanggal_selesai' => now()->subYear()->toDateString(),
            'status'          => 'nonaktif',
        ]);

        $this->assertNull(PeriodeSurvei::aktifSekarang());
    }

    public function test_aktif_sekarang_mengembalikan_periode_dengan_status_aktif(): void
    {
        $periode = PeriodeSurvei::create([
            'nama'            => 'Aktif',
            'tahun'           => now()->year,
            'triwulan'        => 1,
            'tanggal_mulai'   => now()->subDays(5)->toDateString(),
            'tanggal_selesai' => now()->addDays(5)->toDateString(),
            'status'          => 'aktif',
        ]);

        $result = PeriodeSurvei::aktifSekarang();

        $this->assertNotNull($result);
        $this->assertSame($periode->id, $result->id);
    }
}