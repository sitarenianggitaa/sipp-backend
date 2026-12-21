<?php
namespace Tests\Unit\Services;
use App\Models\Pengaduan;
use App\Services\PengaduanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class PengaduanServiceTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;
    private PengaduanService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(PengaduanService::class);
    }

    public function test_create_pengaduan_generate_kode_tiket(): void
    {
        $bidang = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);
        $pengaduan = $this->service->createPengaduan([
            'kategori_id' => $kategori->id,
            'isi_pengaduan' => 'Test isi pengaduan minimal dua puluh karakter',
        ]);
        $this->assertMatchesRegularExpression('/^PGD-\d{8}-[A-Z0-9]{4}$/', $pengaduan->kode_tiket);
        $this->assertSame('baru', $pengaduan->status);
    }

    public function test_forward_menolak_status_bukan_baru(): void
    {
        $bidang = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);
        $operator = $this->createOperator($bidang);
        $pengaduan = $this->service->createPengaduan([
            'kategori_id' => $kategori->id,
            'isi_pengaduan' => 'Test pengaduan forward test forward',
        ]);
        $pengaduan->update(['status' => 'diproses']);
        $this->expectException(\RuntimeException::class);
        $this->service->forwardPengaduan($pengaduan, $operator->id);
    }

    public function test_balas_operator_auto_transition_ke_diproses(): void
    {
        $pengaduan = $this->pengaduanForwarded();
        $this->service->balasOperator($pengaduan, $pengaduan->operator, ['isi_balasan' => 'Terima kasih']);
        $this->assertSame('diproses', $pengaduan->fresh()->status);
    }

    public function test_ubah_status_menunggu_konfirmasi_tanpa_balas_ditolak(): void
    {
        $pengaduan = $this->pengaduanForwarded();
        $this->expectException(\RuntimeException::class);
        $this->service->ubahStatus($pengaduan, $pengaduan->operator, 'menunggu_konfirmasi');
    }

    public function test_feedback_otomatis_set_status_selesai(): void
    {
        $pengaduan = $this->pengaduanForwarded();
        $this->service->balasOperator($pengaduan, $pengaduan->operator, ['isi_balasan' => 'Balas.']);
        $pengaduan->refresh();
        $pengaduan->update(['status' => 'menunggu_konfirmasi']);
        $result = $this->service->feedbackPengadu($pengaduan->fresh(), 'puas', null);
        $this->assertSame('selesai', $result->status);
        $this->assertSame('puas', $result->status_kepuasan);
    }

    private function pengaduanForwarded(): Pengaduan
    {
        $bidang = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);
        $operator = $this->createOperator($bidang);
        $pengaduan = $this->service->createPengaduan([
            'kategori_id' => $kategori->id,
            'isi_pengaduan' => 'Isi pengaduan test minimal dua puluh karakter.',
        ]);
        return $this->service->forwardPengaduan($pengaduan, $operator->id)->load('operator');
    }
}
