<?php

namespace Tests\Feature\Public;

use App\Models\KategoriLayanan;
use App\Models\LayananInfo;
use App\Models\Pengaduan;
use App\Models\Pengaturan;
use App\Models\PortalAplikasi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

/**
 * Test endpoint publik: layanan, kategori layanan, pengaturan,
 * running-text, beranda, dan portal. Tidak memerlukan autentikasi.
 *
 * Catatan: endpoint /beranda memakai cache 2 menit, sehingga setUp
 * melakukan Cache::flush() agar tiap test melihat data fresh.
 */
class PublicPagesTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    // ============ LAYANAN ============

    public function test_layanan_publik_hanya_published(): void
    {
        $kategori = $this->createKategoriLayanan();
        $admin    = $this->createAdmin();

        $this->makeLayanan($kategori, $admin, ['judul' => 'Published A', 'status' => 'published']);
        $this->makeLayanan($kategori, $admin, ['judul' => 'Draft B',     'status' => 'draft']);
        $this->makeLayanan($kategori, $admin, ['judul' => 'Published C', 'status' => 'published']);

        $response = $this->getJson('/api/public/layanan')->assertStatus(200);
        $data     = $response->json('data');

        $this->assertCount(2, $data);
        $judul = array_column($data, 'judul');
        $this->assertContains('Published A', $judul);
        $this->assertContains('Published C', $judul);
        $this->assertNotContains('Draft B', $judul);
    }

    public function test_layanan_publik_filter_kategori(): void
    {
        $katA  = $this->createKategoriLayanan(['nama_kategori' => 'Kat A']);
        $katB  = $this->createKategoriLayanan(['nama_kategori' => 'Kat B']);
        $admin = $this->createAdmin();

        $this->makeLayanan($katA, $admin, ['judul' => 'Layanan A', 'status' => 'published']);
        $this->makeLayanan($katB, $admin, ['judul' => 'Layanan B', 'status' => 'published']);

        $response = $this->getJson('/api/public/layanan?kategori_id=' . $katA->id)
            ->assertStatus(200);

        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertSame('Layanan A', $data[0]['judul']);
    }

    public function test_layanan_publik_search(): void
    {
        $kategori = $this->createKategoriLayanan();
        $admin    = $this->createAdmin();

        $this->makeLayanan($kategori, $admin, ['judul' => 'Kenaikan Gaji', 'status' => 'published']);
        $this->makeLayanan($kategori, $admin, ['judul' => 'Cuti Tahunan',  'status' => 'published']);

        $response = $this->getJson('/api/public/layanan?search=Gaji')->assertStatus(200);

        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertSame('Kenaikan Gaji', $data[0]['judul']);
    }

    public function test_layanan_detail_published_ok(): void
    {
        $kategori = $this->createKategoriLayanan();
        $admin    = $this->createAdmin();
        $layanan  = $this->makeLayanan($kategori, $admin, ['status' => 'published']);

        $response = $this->getJson('/api/public/layanan/' . $layanan->id)->assertStatus(200);

        $this->assertSame($layanan->judul, $response->json('data.judul'));
        $this->assertIsArray($response->json('data.dokumen'));
    }

    public function test_layanan_detail_draft_404(): void
    {
        $kategori = $this->createKategoriLayanan();
        $admin    = $this->createAdmin();
        $layanan  = $this->makeLayanan($kategori, $admin, ['status' => 'draft']);

        $this->getJson('/api/public/layanan/' . $layanan->id)->assertStatus(404);
    }

    public function test_layanan_detail_tidak_ada_404(): void
    {
        $this->getJson('/api/public/layanan/00000000-0000-0000-0000-000000000000')
            ->assertStatus(404);
    }

    public function test_kategori_layanan_publik_dengan_jumlah_published(): void
    {
        $kategori = $this->createKategoriLayanan();
        $admin    = $this->createAdmin();

        $this->makeLayanan($kategori, $admin, ['status' => 'published']);
        $this->makeLayanan($kategori, $admin, ['status' => 'published']);
        $this->makeLayanan($kategori, $admin, ['status' => 'draft']);

        $response = $this->getJson('/api/public/kategori-layanan')->assertStatus(200);
        $data     = $response->json('data');

        $this->assertCount(1, $data);
        $this->assertSame(2, $data[0]['jumlah_layanan']);
    }

    // ============ PENGATURAN ============

    public function test_pengaturan_publik_struktur_dan_nilai(): void
    {
        Pengaturan::setValue('kontak_alamat', 'Jl. Test No. 1', 'kontak');
        Pengaturan::setValue('kontak_email', 'halo@example.com', 'kontak');
        Pengaturan::setValue('jumlah_pegawai', '42', 'beranda');

        $response = $this->getJson('/api/public/pengaturan')->assertStatus(200);

        $response->assertJsonStructure([
            'data' => [
                'logo_url',
                'kontak' => ['alamat', 'telepon', 'email', 'jam'],
                'beranda' => [
                    'jumlah_pegawai',
                    'kartu_pengaduan',
                    'kartu_survei',
                    'kartu_pegawai',
                    'kartu_kontak',
                ],
            ],
        ]);

        $this->assertSame('Jl. Test No. 1', $response->json('data.kontak.alamat'));
        $this->assertSame(42, $response->json('data.beranda.jumlah_pegawai'));
    }

    // ============ RUNNING TEXT ============

    public function test_running_text_publik_aktif(): void
    {
        Pengaturan::setValue('running_text', 'Selamat datang di SIPP', 'umum');
        Pengaturan::setValue('running_text_aktif', '1', 'umum');

        $response = $this->getJson('/api/public/running-text')->assertStatus(200);

        $this->assertSame('Selamat datang di SIPP', $response->json('data.teks'));
        $this->assertTrue($response->json('data.aktif'));
    }

    public function test_running_text_publik_nonaktif(): void
    {
        Pengaturan::setValue('running_text', 'Teks X', 'umum');
        Pengaturan::setValue('running_text_aktif', '0', 'umum');

        $response = $this->getJson('/api/public/running-text')->assertStatus(200);
        $this->assertFalse($response->json('data.aktif'));
    }

    public function test_running_text_publik_kosong_tetap_200(): void
    {
        $response = $this->getJson('/api/public/running-text')->assertStatus(200);
        $this->assertSame('', $response->json('data.teks'));
    }

    // ============ BERANDA ============

    public function test_beranda_publik_struktur_dan_statistik(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        Pengaduan::create([
            'kode_tiket'    => 'PGD-20260101-AAA1',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test pertama minimal 20 karakter aaaa',
            'status'        => 'baru',
        ]);
        Pengaduan::create([
            'kode_tiket'    => 'PGD-20260102-BBB2',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test kedua minimal 20 karakter bbbb',
            'status'        => 'selesai',
        ]);

        $response = $this->getJson('/api/public/beranda')->assertStatus(200);

        $this->assertSame(2, $response->json('data.statistik.pengaduan.total'));
        $this->assertSame(1, $response->json('data.statistik.pengaduan.per_status.baru.count'));
        $this->assertSame(1, $response->json('data.statistik.pengaduan.per_status.selesai.count'));
        $this->assertSame(50.0, (float) $response->json('data.statistik.pengaduan.per_status.baru.persen'));

        // Tanpa periode aktif → periode_aktif null, ikm/ipkp/ipak null
        $this->assertNull($response->json('data.statistik.survei.periode_aktif'));
        $this->assertNull($response->json('data.statistik.survei.ikm'));
    }

    public function test_beranda_di_cache_2_menit(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        Pengaduan::create([
            'kode_tiket'    => 'PGD-20260101-AAA1',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test cache minimal 20 karakter aaaa',
            'status'        => 'baru',
        ]);

        $first = $this->getJson('/api/public/beranda')->json('data.statistik.pengaduan.total');
        $this->assertSame(1, $first);

        // Tambah pengaduan baru — response kedua harus tetap 1 (cache)
        Pengaduan::create([
            'kode_tiket'    => 'PGD-20260102-BBB2',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test cache kedua minimal 20 karakter bbbb',
            'status'        => 'baru',
        ]);

        $second = $this->getJson('/api/public/beranda')->json('data.statistik.pengaduan.total');
        $this->assertSame(1, $second, 'Cache 2 menit harus mengembalikan data lama.');
    }

    // ============ PORTAL ============

    public function test_portal_publik_hanya_aktif(): void
    {
        PortalAplikasi::create([
            'nama' => 'Portal Aktif',
            'deskripsi_singkat' => 'D',
            'url' => 'https://a.com',
            'urutan' => 1,
            'status' => true,
        ]);
        PortalAplikasi::create([
            'nama' => 'Portal Nonaktif',
            'deskripsi_singkat' => 'D',
            'url' => 'https://b.com',
            'urutan' => 2,
            'status' => false,
        ]);

        $response = $this->getJson('/api/public/portal')->assertStatus(200);
        $data     = $response->json('data');

        $this->assertCount(1, $data);
        $this->assertSame('Portal Aktif', $data[0]['nama']);
    }

    public function test_portal_publik_urut_by_urutan(): void
    {
        PortalAplikasi::create([
            'nama' => 'Z Portal',
            'deskripsi_singkat' => 'D',
            'url' => 'https://z.com',
            'urutan' => 2,
            'status' => true,
        ]);
        PortalAplikasi::create([
            'nama' => 'A Portal',
            'deskripsi_singkat' => 'D',
            'url' => 'https://a.com',
            'urutan' => 1,
            'status' => true,
        ]);

        $response = $this->getJson('/api/public/portal')->assertStatus(200);
        $data     = $response->json('data');

        $this->assertSame('A Portal', $data[0]['nama']);
        $this->assertSame('Z Portal', $data[1]['nama']);
    }

    // ============ PENGADUAN KATEGORI PUBLIK ============

    public function test_pengaduan_kategori_publik(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        $response = $this->getJson('/api/public/pengaduan/kategori')->assertStatus(200);

        $response->assertJsonStructure([
            'data' => [
                '*' => ['id', 'nama_kategori', 'urutan', 'bidang'],
            ],
        ]);

        $this->assertCount(1, $response->json('data'));
    }

    // ============ HELPER ============

    private function makeLayanan(KategoriLayanan $kategori, User $admin, array $attrs = []): LayananInfo
    {
        return LayananInfo::create(array_merge([
            'kategori_layanan_id' => $kategori->id,
            'judul'               => 'Layanan ' . uniqid(),
            'deskripsi'           => 'Deskripsi uji',
            'isi'                 => 'Isi uji',
            'syarat'              => ['Syarat A'],
            'estimasi_waktu'      => '3 Hari',
            'status'              => 'published',
            'created_by'          => $admin->id,
        ], $attrs));
    }
}