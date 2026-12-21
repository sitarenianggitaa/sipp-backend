<?php

namespace Tests\Feature\Pengaduan;

use App\Models\Pengaduan;
use App\Services\PengaduanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class PengaduanExportTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    /**
     * REGRESI BUG: eager-load `->with(['balasan' => fn($q) => ...->limit(1)])`
     * hanya memuat 1 baris balasan TOTAL untuk semua pengaduan,
     * bukan 1 baris per pengaduan.
     *
     * Gejala: kolom "Uraian Tindak Lanjut" (H) berisi '-' untuk hampir
     * semua baris meskipun balasan operator ada di database.
     *
     * Kalau test ini merah → bug limit(1) balik lagi.
     */
    public function test_export_excel_menampilkan_uraian_tindak_lanjut_per_baris(): void
    {
        $service  = app(PengaduanService::class);
        $admin    = $this->createAdmin();
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);
        $operator = $this->createOperator($bidang);

        // Pengaduan #1 + balasan operator
        $p1 = $service->createPengaduan([
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Isi pengaduan pertama minimal 20 karakter.',
        ]);
        $service->forwardPengaduan($p1, $operator->id);
        $service->balasOperator($p1->fresh(), $operator, [
            'isi_balasan' => 'Balasan operator pertama',
        ]);

        // Pengaduan #2 + balasan operator
        $p2 = $service->createPengaduan([
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Isi pengaduan kedua minimal 20 karakter.',
        ]);
        $service->forwardPengaduan($p2, $operator->id);
        $service->balasOperator($p2->fresh(), $operator, [
            'isi_balasan' => 'Balasan operator kedua',
        ]);

        Sanctum::actingAs($admin);

        $response = $this->get('/api/admin/pengaduan/export/excel');
        $response->assertStatus(200);

        // BinaryFileResponse → path temp file
        $path  = $response->getFile()->getPathname();
        $sheet = IOFactory::load($path)->getActiveSheet();

        // Layout PengaduanExport:
        //   baris 1: judul
        //   baris 2: subjudul
        //   baris 3: kosong
        //   baris 4: header kolom
        //   baris 5+: data
        // Kolom: A=No, B=Tgl Penerimaan, C=Kode, D=Bidang, E=Kategori,
        //         F=Uraian Pengaduan, G=Tgl Tindak Lanjut,
        //         H=Uraian Tindak Lanjut, I=Keterangan
        //
        // Data diurutkan orderBy('created_at') → p1 dulu, baru p2.

        $this->assertSame('Balasan operator pertama', $sheet->getCell('H5')->getValue());
        $this->assertSame('Balasan operator kedua',   $sheet->getCell('H6')->getValue());

        // Tanggal Tindak Lanjut tidak boleh '-'
        $this->assertNotSame('-', $sheet->getCell('G5')->getValue());
        $this->assertNotSame('-', $sheet->getCell('G6')->getValue());

        // Sanity: kode tiket di kolom C urut sesuai
        $this->assertSame($p1->kode_tiket, $sheet->getCell('C5')->getValue());
        $this->assertSame($p2->kode_tiket, $sheet->getCell('C6')->getValue());
    }

    /**
     * Bonus: pastikan pengaduan tanpa balasan operator tetap '-' (bukan crash).
     * Memastikan kolom H aman kalau `$p->balasan->first()` return null.
     */
    public function test_export_excel_pengaduan_tanpa_balasan_tetap_minus(): void
    {
        $service  = app(PengaduanService::class);
        $admin    = $this->createAdmin();
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        // Pengaduan tanpa forward & tanpa balasan
        $p = $service->createPengaduan([
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Pengaduan tanpa tindak lanjut minimal 20 karakter.',
        ]);

        Sanctum::actingAs($admin);
        $response = $this->get('/api/admin/pengaduan/export/excel');
        $response->assertStatus(200);

        $sheet = IOFactory::load($response->getFile()->getPathname())->getActiveSheet();

        $this->assertSame($p->kode_tiket, $sheet->getCell('C5')->getValue());
        $this->assertSame('-', $sheet->getCell('G5')->getValue()); // tanggal TL
        $this->assertSame('-', $sheet->getCell('H5')->getValue()); // uraian TL
    }
}