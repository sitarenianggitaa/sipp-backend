<?php
namespace Tests\Feature\Pengaduan;
use App\Models\Pengaduan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class PengaduanFlowTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_alur_lengkap(): void
{
    $bidang   = $this->createBidang();
    $kategori = $this->createKategoriPengaduan($bidang);
    $operator = $this->createOperator($bidang);
    $admin    = $this->createAdmin();

    $submit = $this->postJson('/api/public/pengaduan', [
        'kategori_id'   => $kategori->id,
        'isi_pengaduan' => 'Isi pengaduan test minimal dua puluh karakter.',
    ])->assertStatus(201);

    $kode      = $submit->json('data.kode_tiket');
    $pengaduan = Pengaduan::where('kode_tiket', $kode)->firstOrFail();

    $this->actingAs($admin)
        ->postJson("/api/admin/pengaduan/{$pengaduan->id}/forward", ['operator_id' => $operator->id])
        ->assertStatus(200);                                 // ← assert

    $this->actingAs($operator)
        ->postJson("/api/operator/pengaduan/{$pengaduan->id}/balas", ['isi_balasan' => 'Terima kasih'])
        ->assertStatus(201);                                 // ← assert

    $this->actingAs($operator)
        ->patchJson("/api/operator/pengaduan/{$pengaduan->id}/status", ['status' => 'menunggu_konfirmasi'])
        ->assertStatus(200);                                 // ← assert

    $this->postJson("/api/public/pengaduan/{$kode}/feedback", ['status_kepuasan' => 'puas'])
        ->assertStatus(200)
        ->assertJsonPath('data.status', 'selesai');
}
}
