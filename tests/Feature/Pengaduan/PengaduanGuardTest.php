<?php

namespace Tests\Feature\Pengaduan;

use App\Models\Pengaduan;
use App\Services\PengaduanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class PengaduanGuardTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_tidak_bisa_menunggu_konfirmasi_tanpa_balas(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);
        $operator = $this->createOperator($bidang);

        $pengaduan = Pengaduan::create([
            'kode_tiket'    => 'PGD-20261116-BBBB',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test minimal 20 karakter',
            'status'        => 'baru_diteruskan',
            'operator_id'   => $operator->id,
            'bidang_id'     => $bidang->id,
        ]);

        Sanctum::actingAs($operator);
        $this->patchJson("/api/operator/pengaduan/{$pengaduan->id}/status", [
            'status' => 'menunggu_konfirmasi',
        ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Balas pengaduan terlebih dahulu sebelum meminta konfirmasi pengadu.');
    }

    public function test_operator_tidak_bisa_set_status_selesai(): void
    {
        $service  = app(PengaduanService::class);
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);
        $operator = $this->createOperator($bidang);

        $p = $service->createPengaduan([
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test minimal 20 karakter',
        ]);
        $service->forwardPengaduan($p, $operator->id);
        $service->balasOperator($p->fresh(), $operator, ['isi_balasan' => 'Balas.']);
        $service->ubahStatus($p->fresh(), $operator, 'menunggu_konfirmasi');

        Sanctum::actingAs($operator);
        $this->patchJson("/api/operator/pengaduan/{$p->id}/status", ['status' => 'selesai'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    }

    public function test_service_ubah_status_tolak_selesai(): void
    {
        $service  = app(PengaduanService::class);
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);
        $operator = $this->createOperator($bidang);

        $p = $service->createPengaduan([
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test minimal 20 karakter',
        ]);
        $service->forwardPengaduan($p, $operator->id);
        $service->balasOperator($p->fresh(), $operator, ['isi_balasan' => 'Balas.']);
        $service->ubahStatus($p->fresh(), $operator, 'menunggu_konfirmasi');

        $this->expectException(\RuntimeException::class);
        $service->ubahStatus($p->fresh(), $operator, 'selesai');
    }
}