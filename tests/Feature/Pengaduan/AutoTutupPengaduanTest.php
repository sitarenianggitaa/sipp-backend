<?php

namespace Tests\Feature\Pengaduan;

use App\Models\Pengaduan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

/**
 * Test untuk command `pengaduan:auto-tutup` yang dijadwalkan hourly.
 *
 * Aturan bisnis:
 * - Status 'baru' lewat 2 hari kerja → close_type='auto_baru', status='selesai'.
 * - Status 'menunggu_konfirmasi' lewat 2 hari kerja → close_type='auto_konfirmasi', status='selesai'.
 * - Weekend tidak dihitung.
 * - Pengaduan < 2 hari kerja tidak ditutup.
 * - Pengaduan 'selesai' tidak disentuh.
 *
 * Catatan: `created_at`/`updated_at` TIDAK fillable di model Pengaduan.
 * Harus di-set via DB::table()->update() setelah create.
 */
class AutoTutupPengaduanTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();
        parent::tearDown();
    }

    public function test_pengaduan_baru_lewat_2_hari_kerja_ditutup_auto_baru(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        Carbon::setTestNow(Carbon::parse('2026-01-07 10:00:00'));

        $p = Pengaduan::create([
            'kode_tiket'    => 'PGD-20260105-AAA1',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test auto-close baru minimal 20 karakter.',
            'status'        => 'baru',
        ]);
        $this->forceTimestamps($p, Carbon::parse('2026-01-05 09:00:00'));

        $this->artisan('pengaduan:auto-tutup')->assertSuccessful();

        $fresh = $p->fresh();
        $this->assertSame('selesai', $fresh->status);
        $this->assertSame('auto_baru', $fresh->close_type);
        $this->assertNotNull($fresh->diselesaikan_pada);
    }

    public function test_pengaduan_baru_belum_2_hari_kerja_tidak_ditutup(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        Carbon::setTestNow(Carbon::parse('2026-01-06 10:00:00'));

        $p = Pengaduan::create([
            'kode_tiket'    => 'PGD-20260105-AAA2',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test belum auto-close minimal 20 karakter.',
            'status'        => 'baru',
        ]);
        $this->forceTimestamps($p, Carbon::parse('2026-01-05 09:00:00'));

        $this->artisan('pengaduan:auto-tutup')->assertSuccessful();

        $fresh = $p->fresh();
        $this->assertSame('baru', $fresh->status);
        $this->assertNull($fresh->close_type);
    }

    public function test_weekend_tidak_dihitung_hari_kerja(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        // Jumat 09:00 → Senin 08:00 (weekend tidak dihitung, baru 1 hari kerja)
        Carbon::setTestNow(Carbon::parse('2026-01-12 08:00:00'));

        $p = Pengaduan::create([
            'kode_tiket'    => 'PGD-20260109-AAA3',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test weekend tidak dihitung minimal 20 char.',
            'status'        => 'baru',
        ]);
        $this->forceTimestamps($p, Carbon::parse('2026-01-09 09:00:00'));

        $this->artisan('pengaduan:auto-tutup')->assertSuccessful();

        $fresh = $p->fresh();
        $this->assertSame('baru', $fresh->status, 'Weekend tidak boleh dihitung hari kerja.');
        $this->assertNull($fresh->close_type);
    }

    public function test_weekend_diikuti_senin_selasa_baru_ditutup(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        // Jumat 09:00 → Selasa 09:00 (2 hari kerja: Senin + Selasa)
        Carbon::setTestNow(Carbon::parse('2026-01-13 09:00:00'));

        $p = Pengaduan::create([
            'kode_tiket'    => 'PGD-20260109-AAA4',
            'kategori_id'   => $kategori->id,
            'isi_pengaduan' => 'Test jumat ke selasa minimal 20 karakter.',
            'status'        => 'baru',
        ]);
        $this->forceTimestamps($p, Carbon::parse('2026-01-09 09:00:00'));

        $this->artisan('pengaduan:auto-tutup')->assertSuccessful();

        $fresh = $p->fresh();
        $this->assertSame('selesai', $fresh->status);
        $this->assertSame('auto_baru', $fresh->close_type);
    }

    public function test_pengaduan_menunggu_konfirmasi_lewat_2_hari_kerja_ditutup_auto_konfirmasi(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        Carbon::setTestNow(Carbon::parse('2026-01-07 10:00:00'));

        $p = Pengaduan::create([
            'kode_tiket'                => 'PGD-20260105-AAA5',
            'kategori_id'               => $kategori->id,
            'isi_pengaduan'             => 'Test auto-konfirmasi minimal 20 karakter.',
            'status'                    => 'menunggu_konfirmasi',
            // menunggu_konfirmasi_sejak IS fillable → set via create()
            'menunggu_konfirmasi_sejak' => Carbon::parse('2026-01-05 09:00:00'),
        ]);
        // Timestamps & (untuk konsistensi) menunggu_konfirmasi_sejak di-force ke nilai historis
        $this->forceTimestamps(
            $p,
            Carbon::parse('2026-01-04 09:00:00'),
            Carbon::parse('2026-01-05 09:00:00'),
        );

        $this->artisan('pengaduan:auto-tutup')->assertSuccessful();

        $fresh = $p->fresh();
        $this->assertSame('selesai', $fresh->status);
        $this->assertSame('auto_konfirmasi', $fresh->close_type);
    }

    public function test_pengaduan_menunggu_konfirmasi_belum_2_hari_tidak_ditutup(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        Carbon::setTestNow(Carbon::parse('2026-01-06 10:00:00'));

        $p = Pengaduan::create([
            'kode_tiket'                => 'PGD-20260105-AAA6',
            'kategori_id'               => $kategori->id,
            'isi_pengaduan'             => 'Test belum konfirmasi minimal 20 karakter.',
            'status'                    => 'menunggu_konfirmasi',
            'menunggu_konfirmasi_sejak' => Carbon::parse('2026-01-05 09:00:00'),
        ]);
        $this->forceTimestamps(
            $p,
            Carbon::parse('2026-01-04 09:00:00'),
            Carbon::parse('2026-01-05 09:00:00'),
        );

        $this->artisan('pengaduan:auto-tutup')->assertSuccessful();

        $fresh = $p->fresh();
        $this->assertSame('menunggu_konfirmasi', $fresh->status);
        $this->assertNull($fresh->close_type);
    }

    public function test_pengaduan_selesai_tidak_disentuh(): void
    {
        $bidang   = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);

        Carbon::setTestNow(Carbon::parse('2026-01-20 10:00:00'));

        $p = Pengaduan::create([
            'kode_tiket'        => 'PGD-20260101-AAA7',
            'kategori_id'       => $kategori->id,
            'isi_pengaduan'     => 'Test sudah selesai minimal 20 karakter.',
            'status'            => 'selesai',
            'close_type'        => 'feedback',
            'status_kepuasan'   => 'puas',
            'diselesaikan_pada' => Carbon::parse('2026-01-02 10:00:00'),
        ]);
        $this->forceTimestamps($p, Carbon::parse('2026-01-01 09:00:00'));

        $this->artisan('pengaduan:auto-tutup')->assertSuccessful();

        $fresh = $p->fresh();
        $this->assertSame('selesai', $fresh->status);
        $this->assertSame('feedback', $fresh->close_type, 'close_type tidak boleh berubah.');
    }

    public function test_command_dijadwalkan_hourly_di_timezone_makassar(): void
    {
        $schedule = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command ?? '', 'pengaduan:auto-tutup'));

        $this->assertNotNull($schedule, 'Command pengaduan:auto-tutup harus terjadwal.');
        $this->assertSame('0 * * * *', $schedule->expression, 'Jadwal harus hourly.');
        $this->assertSame('Asia/Makassar', $schedule->timezone);
        $this->assertTrue($schedule->withoutOverlapping, 'Harus withoutOverlapping.');
    }

    /**
     * Force `created_at`/`updated_at` (dan opsional `menunggu_konfirmasi_sejak`)
     * ke nilai historis karena bukan fillable dan di-overwrite otomatis oleh
     * Eloquent timestamps.
     */
    private function forceTimestamps(
        Pengaduan $p,
        Carbon $at,
        ?Carbon $menungguSejak = null,
    ): void {
        $data = [
            'created_at' => $at,
            'updated_at' => $at,
        ];

        if ($menungguSejak !== null) {
            $data['menunggu_konfirmasi_sejak'] = $menungguSejak;
        }

        DB::table('pengaduan')->where('id', $p->id)->update($data);
    }
}