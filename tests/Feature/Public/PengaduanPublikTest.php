<?php

namespace Tests\Feature\Public;

use App\Models\Pengaduan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

/**
 * Test endpoint publik pengaduan: submit, cek status, balas (pengadu),
 * feedback, dan lampiran. Semua tanpa autentikasi.
 */
class PengaduanPublikTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    // ============ SUBMIT ============

    public function test_submit_pengaduan_sukses(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        $response = $this->postJson('/api/public/pengaduan', [
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Ini adalah isi pengaduan minimal 20 karakter.',
        ])->assertStatus(201);

        $kode = $response->json('data.kode_tiket');
        $this->assertMatchesRegularExpression('/^PGD-\d{8}-[A-Z0-9]{4}$/', $kode);

        $this->assertDatabaseHas('pengaduan', [
            'kode_tiket'    => $kode,
            'status'        => 'baru',
            'sudah_dilihat' => false,
        ]);
    }

    public function test_submit_pengaduan_kategori_tidak_ada_422(): void
    {
        $this->postJson('/api/public/pengaduan', [
            'kategori_id'   => '00000000-0000-0000-0000-000000000000',
            'isi_pengaduan' => 'Ini adalah isi pengaduan minimal 20 karakter.',
        ])->assertStatus(422)->assertJsonValidationErrors(['kategori_id']);
    }

    public function test_submit_pengaduan_isi_terlalu_pendek_422(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        $this->postJson('/api/public/pengaduan', [
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Pendek',
        ])->assertStatus(422)->assertJsonValidationErrors(['isi_pengaduan']);
    }

    public function test_submit_pengaduan_isi_whitespace_only_422(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        // 23 spasi — setelah trim jadi kosong, harus gagal min:20
        $this->postJson('/api/public/pengaduan', [
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => str_repeat(' ', 23),
        ])->assertStatus(422)->assertJsonValidationErrors(['isi_pengaduan']);
    }

    // ============ CEK STATUS ============

    public function test_cek_status_sukses_struktur_lengkap(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        $pengaduan = Pengaduan::create([
            'kode_tiket'    => 'PGD-20260101-AAA1',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test cek status minimal 20 karakter.',
            'status'        => 'baru',
        ]);

        $response = $this->getJson('/api/public/pengaduan/cek/' . $pengaduan->kode_tiket)
            ->assertStatus(200);

        $response->assertJsonStructure([
            'data' => [
                'kode_tiket',
                'isi_pengaduan',
                'lampiran_url',
                'status',
                'status_kepuasan',
                'close_type',
                'is_auto_closed',
                'bisa_balas',
                'bisa_feedback',
                'thread',
            ],
        ]);
    }

    public function test_cek_status_tidak_ada_404(): void
    {
        // Format valid, tapi tidak ada di DB
        $this->getJson('/api/public/pengaduan/cek/PGD-20260101-ZZZZ')
            ->assertStatus(404);
    }

    public function test_cek_status_format_invalid_422(): void
    {
        $this->getJson('/api/public/pengaduan/cek/invalid-format')
            ->assertStatus(422);
    }

    public function test_cek_status_bisa_balas_true_saat_diproses(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        $pengaduan = Pengaduan::create([
            'kode_tiket'    => 'PGD-20260101-AAA1',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test bisa balas minimal 20 karakter.',
            'status'        => 'diproses',
        ]);

        $response = $this->getJson('/api/public/pengaduan/cek/' . $pengaduan->kode_tiket);
        $this->assertTrue($response->json('data.bisa_balas'));
        $this->assertFalse($response->json('data.bisa_feedback'));
    }

    public function test_cek_status_bisa_feedback_true_saat_menunggu_konfirmasi(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        $pengaduan = Pengaduan::create([
            'kode_tiket'    => 'PGD-20260101-AAA1',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test bisa feedback minimal 20 karakter.',
            'status'        => 'menunggu_konfirmasi',
        ]);

        $response = $this->getJson('/api/public/pengaduan/cek/' . $pengaduan->kode_tiket);

        // Saat status 'menunggu_konfirmasi' dengan status_kepuasan null,
        // pengadu boleh memilih antara:
        // - memberi feedback (menutup pengaduan), ATAU
        // - membalas lagi untuk follow-up sebelum memutuskan.
        // Kedua flag aktif sesuai controller logic:
        //   bisa_balas    = status !== 'selesai' && status_kepuasan === null
        //   bisa_feedback = status === 'menunggu_konfirmasi' && status_kepuasan === null
        $this->assertTrue($response->json('data.bisa_feedback'));
        $this->assertTrue($response->json('data.bisa_balas'));
    }

    // ============ BALAS (pengadu) ============

    public function test_balas_pengadu_sukses(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        $pengaduan = Pengaduan::create([
            'kode_tiket'    => 'PGD-20260101-AAA1',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test balas pengadu minimal 20 karakter.',
            'status'        => 'diproses',
        ]);

        $response = $this->postJson("/api/public/pengaduan/{$pengaduan->kode_tiket}/balas", [
            'isi_balasan' => 'Terima kasih atas informasinya.',
        ])->assertStatus(201);

        $this->assertSame('Terima kasih atas informasinya.', $response->json('data.isi_balasan'));

        $this->assertDatabaseHas('pengaduan_balasan', [
            'pengaduan_id' => $pengaduan->id,
            'penulis_tipe' => 'pengadu',
            'isi_balasan'  => 'Terima kasih atas informasinya.',
        ]);
    }

    public function test_balas_pengadu_kode_tidak_ada_404(): void
    {
        $this->postJson('/api/public/pengaduan/PGD-20260101-ZZZZ/balas', [
            'isi_balasan' => 'Test',
        ])->assertStatus(404);
    }

    public function test_balas_pengadu_format_kode_invalid_422(): void
    {
        $this->postJson('/api/public/pengaduan/invalid-format/balas', [
            'isi_balasan' => 'Test',
        ])->assertStatus(422);
    }

    public function test_balas_pengadu_pengaduan_selesai_422(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        $pengaduan = Pengaduan::create([
            'kode_tiket'    => 'PGD-20260101-AAA1',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test sudah selesai minimal 20 karakter.',
            'status'        => 'selesai',
        ]);

        $this->postJson("/api/public/pengaduan/{$pengaduan->kode_tiket}/balas", [
            'isi_balasan' => 'Test',
        ])->assertStatus(422);
    }

    public function test_balas_pengadu_sudah_feedback_422(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        $pengaduan = Pengaduan::create([
            'kode_tiket'      => 'PGD-20260101-AAA1',
            'kategori_id'     => $kategori->id,
            'isi_pengaduan'   => 'Test sudah feedback minimal 20 karakter.',
            'status'          => 'menunggu_konfirmasi',
            'status_kepuasan' => 'puas',
        ]);

        $this->postJson("/api/public/pengaduan/{$pengaduan->kode_tiket}/balas", [
            'isi_balasan' => 'Test',
        ])->assertStatus(422);
    }

    // ============ FEEDBACK ============

    public function test_feedback_puas_sukses_menutup_pengaduan(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        $pengaduan = Pengaduan::create([
            'kode_tiket'    => 'PGD-20260101-AAA1',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test feedback puas minimal 20 karakter.',
            'status'        => 'menunggu_konfirmasi',
        ]);

        $response = $this->postJson("/api/public/pengaduan/{$pengaduan->kode_tiket}/feedback", [
            'status_kepuasan' => 'puas',
        ])->assertStatus(200);

        $response->assertJsonPath('data.status', 'selesai');
        $response->assertJsonPath('data.status_kepuasan', 'puas');
        $response->assertJsonPath('data.next_action', 'fill_survey');

        $fresh = $pengaduan->fresh();
        $this->assertSame('selesai', $fresh->status);
        $this->assertSame('feedback', $fresh->close_type);
        $this->assertNotNull($fresh->diselesaikan_pada);
    }

    public function test_feedback_tidak_puas_wajib_alasan_422(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        $pengaduan = Pengaduan::create([
            'kode_tiket'    => 'PGD-20260101-AAA1',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test feedback tidak puas minimal 20 karakter.',
            'status'        => 'menunggu_konfirmasi',
        ]);

        $this->postJson("/api/public/pengaduan/{$pengaduan->kode_tiket}/feedback", [
            'status_kepuasan' => 'tidak_puas',
        ])->assertStatus(422)->assertJsonValidationErrors(['alasan_tidak_puas']);
    }

    public function test_feedback_tidak_puas_dengan_alasan_sukses(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        $pengaduan = Pengaduan::create([
            'kode_tiket'    => 'PGD-20260101-AAA1',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test feedback tidak puas minimal 20 karakter.',
            'status'        => 'menunggu_konfirmasi',
        ]);

        $this->postJson("/api/public/pengaduan/{$pengaduan->kode_tiket}/feedback", [
            'status_kepuasan'   => 'tidak_puas',
            'alasan_tidak_puas' => 'Pelayanan lambat dan tidak jelas.',
        ])->assertStatus(200);

        $fresh = $pengaduan->fresh();
        $this->assertSame('tidak_puas', $fresh->status_kepuasan);
        $this->assertSame('Pelayanan lambat dan tidak jelas.', $fresh->alasan_tidak_puas);
    }

    public function test_feedback_bukan_menunggu_konfirmasi_422(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        $pengaduan = Pengaduan::create([
            'kode_tiket'    => 'PGD-20260101-AAA1',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test status baru minimal 20 karakter.',
            'status'        => 'baru',
        ]);

        $this->postJson("/api/public/pengaduan/{$pengaduan->kode_tiket}/feedback", [
            'status_kepuasan' => 'puas',
        ])->assertStatus(422);
    }

    // ============ LAMPIRAN ============

    public function test_lampiran_pengaduan_tanpa_file_404(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        $pengaduan = Pengaduan::create([
            'kode_tiket'    => 'PGD-20260101-AAA1',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test lampiran minimal 20 karakter.',
            'status'        => 'baru',
            'lampiran'      => null,
        ]);

        $this->getJson("/api/public/pengaduan/{$pengaduan->kode_tiket}/lampiran")
            ->assertStatus(404);
    }

    public function test_lampiran_pengaduan_format_invalid_422(): void
    {
        $this->getJson('/api/public/pengaduan/invalid-format/lampiran')
            ->assertStatus(422);
    }

    public function test_lampiran_balasan_tidak_ada_404(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        $pengaduan = Pengaduan::create([
            'kode_tiket'    => 'PGD-20260101-AAA1',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test lampiran balasan minimal 20 karakter.',
            'status'        => 'baru',
        ]);

        $this->getJson("/api/public/pengaduan/{$pengaduan->kode_tiket}/balasan/00000000-0000-0000-0000-000000000000/lampiran")
            ->assertStatus(404);
    }
}