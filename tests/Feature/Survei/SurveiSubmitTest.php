<?php
namespace Tests\Feature\Survei;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class SurveiSubmitTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_submit_valid(): void
{
    $periode = $this->createPeriode();
    $jenis = $this->createJenisLayanan();
    $q = $this->createPertanyaan($periode);

    $payload = [
        'jenis_layanan_survei_id'  => $jenis->id,
        'nama_pengisi'             => 'Budi Test',
        'no_hp'                    => '0812345678',
        'jenis_kelamin'            => 'L',
        'umur'                     => 30,
        'pendidikan_terakhir'      => 'D4/S1',              // ← fix #1
        'tanggal_menerima_layanan' => now()->subDay()->toDateString(), // ← fix #2
        'pekerjaan'                => 'ASN',                // ← fix #3
        'is_disabilitas'           => false,                // ← fix #4
        'jenis_disabilitas'        => null,
        'saran'                    => null,
        'website'                  => '',
        'form_loaded_at'           => now()->subSeconds(35)->getTimestampMs(),
        'jawaban'                  => [['pertanyaan_id' => $q->id, 'nilai' => 5]],
    ];

    $this->postJson('/api/public/survei/submit', $payload)->assertStatus(201);
    $this->assertDatabaseCount('survei', 1);
}

public function test_honeypot_ditolak(): void
{
    $periode = $this->createPeriode();
    $jenis = $this->createJenisLayanan();
    $q = $this->createPertanyaan($periode);

    $payload = [
        'jenis_layanan_survei_id'  => $jenis->id,
        'nama_pengisi'             => 'Budi Test',
        'no_hp'                    => '0812345678',
        'jenis_kelamin'            => 'L',
        'umur'                     => 30,
        'pendidikan_terakhir'      => 'D4/S1',
        'tanggal_menerima_layanan' => now()->subDay()->toDateString(),
        'pekerjaan'                => 'ASN',
        'is_disabilitas'           => false,
        'jenis_disabilitas'        => null,
        'saran'                    => null,
        'website'                  => 'http://spam.com',  // honeypot terisi
        'form_loaded_at'           => now()->subSeconds(35)->getTimestampMs(),
        'jawaban'                  => [['pertanyaan_id' => $q->id, 'nilai' => 5]],
    ];

    $this->postJson('/api/public/survei/submit', $payload)->assertStatus(201); // fake success
    $this->assertDatabaseCount('survei', 0); // tidak tersimpan
}
public function test_submit_cepat_tetap_tersimpan(): void
{
    $periode = $this->createPeriode();
    $jenis = $this->createJenisLayanan();
    $q = $this->createPertanyaan($periode);

    $payload = [
        'jenis_layanan_survei_id'  => $jenis->id,
        'nama_pengisi'             => 'Fast QA',
        'no_hp'                    => '0812345678',
        'jenis_kelamin'            => 'P',
        'umur'                     => 25,
        'pendidikan_terakhir'      => 'SMA/Sederajat',
        'tanggal_menerima_layanan' => now()->subDay()->toDateString(),
        'pekerjaan'                => 'Swasta',
        'is_disabilitas'           => false,
        'jenis_disabilitas'        => null,
        'website'                  => '',
        'form_loaded_at'           => now()->getTimestampMs(), // <10s
        'jawaban'                  => [['pertanyaan_id' => $q->id, 'nilai' => 5]],
    ];

    $this->postJson('/api/public/survei/submit', $payload)->assertStatus(201);
    // Opsi B: data HARUS tetap tersimpan, bukan fake
    $this->assertDatabaseCount('survei', 1);
}
public function test_pertanyaan_dari_periode_lain_ditolak(): void
{
    $periodeAktif = $this->createPeriode(['status' => 'aktif', 'tahun' => 2075]);
    $periodeLain = $this->createPeriode(['status' => 'nonaktif', 'tahun' => 2075, 'triwulan' => 2]);
    $jenis = $this->createJenisLayanan();
    $qDariLain = $this->createPertanyaan($periodeLain);

    $payload = $this->validPayload($jenis, [$qDariLain->id => 5]);

    $this->postJson('/api/public/survei/submit', $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['jawaban.0.pertanyaan_id']);
}

public function test_duplicate_pertanyaan_id_ditolak(): void
{
    $periode = $this->createPeriode(['status' => 'aktif']);
    $jenis = $this->createJenisLayanan();
    $q = $this->createPertanyaan($periode);

    $payload = $this->validPayload($jenis, [$q->id => 5]);
    $payload['jawaban'][] = ['pertanyaan_id' => $q->id, 'nilai' => 1]; // duplicate

    $response = $this->postJson('/api/public/survei/submit', $payload)->assertStatus(422);
$errors = $response->json('errors');
$jawabanErrors = collect($errors)
    ->filter(fn ($v, $k) => str_starts_with($k, 'jawaban.'))
    ->keys();
$this->assertGreaterThan(0, $jawabanErrors->count(), 'Harus ada error di jawaban.*');
}



private function validPayload($jenis, array $jawaban): array
{
    return [
        'jenis_layanan_survei_id'  => $jenis->id,
        'nama_pengisi'             => 'QA ' . uniqid(),
        'no_hp'                    => '0812345678',
        'jenis_kelamin'            => 'L',
        'umur'                     => 30,
        'pendidikan_terakhir'      => 'D4/S1',
        'tanggal_menerima_layanan' => now()->subDay()->toDateString(),
        'pekerjaan'                => 'ASN',
        'is_disabilitas'           => false,
        'jenis_disabilitas'        => null,
        'saran'                    => null,
        'website'                  => '',
        'form_loaded_at'           => now()->subSeconds(35)->getTimestampMs(),
        'jawaban'                  => collect($jawaban)
            ->map(fn ($nilai, $id) => ['pertanyaan_id' => $id, 'nilai' => $nilai])
            ->values()->toArray(),
    ];
}
}
