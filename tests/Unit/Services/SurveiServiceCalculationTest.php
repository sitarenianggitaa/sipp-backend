<?php
namespace Tests\Unit\Services;
use App\Services\SurveiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class SurveiServiceCalculationTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;
    private SurveiService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(SurveiService::class);
    }

    public function test_konversi_jawaban_6_ke_4(): void
{
    // Pastikan range output selalu 1-4
    foreach ([1, 2, 3, 4, 5, 6] as $input) {
        $output = SurveiService::jawaban6Ke4($input);
        $this->assertGreaterThanOrEqual(1, $output, "Input {$input} menghasilkan {$output} (< 1)");
        $this->assertLessThanOrEqual(4, $output, "Input {$input} menghasilkan {$output} (> 4)");
    }

    $this->assertSame(4, SurveiService::jawaban6Ke4(6));
    $this->assertSame(3, SurveiService::jawaban6Ke4(5));
    $this->assertSame(2, SurveiService::jawaban6Ke4(3));
    $this->assertSame(1, SurveiService::jawaban6Ke4(1));
}
    public function test_hitung_indeks_ikm_semua_6_hasil_100(): void
    {
        $periode = $this->createPeriode();
        $jenis = $this->createJenisLayanan();
        $q1 = $this->createPertanyaan($periode);
        $this->submitSurvei($periode, $jenis, [$q1->id => 6]);
        
        $hasil = $this->service->hitungIndeks($periode->id, 'IKM');
        $this->assertEquals(100.0, $hasil['avg_skala_100']);
        $this->assertSame('A', $hasil['mutu']['huruf']);
    }

    public function test_hitung_indeks_ipkp_rata_rata_6_dulu(): void
    {
        $periode = $this->createPeriode();
        $jenis = $this->createJenisLayanan();
        $q1 = $this->createPertanyaan($periode, ['dipakai_untuk' => ['IPKP']]);
        $this->submitSurvei($periode, $jenis, [$q1->id => 4]); // (4/6) * 100 = 66.67
        
        $hasil = $this->service->hitungIndeks($periode->id, 'IPKP');
        $this->assertEqualsWithDelta(66.67, $hasil['avg_skala_100'], 0.01);
    }
}
