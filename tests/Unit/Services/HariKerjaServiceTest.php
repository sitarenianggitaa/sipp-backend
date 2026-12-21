<?php

namespace Tests\Unit\Services;

use App\Services\HariKerjaService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class HariKerjaServiceTest extends TestCase
{
    private HariKerjaService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new HariKerjaService();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_is_hari_kerja_senin_sampai_jumat_true(): void
    {
        // 2026-01-05 = Senin
        $this->assertTrue($this->service->isHariKerja(Carbon::parse('2026-01-05')));
        $this->assertTrue($this->service->isHariKerja(Carbon::parse('2026-01-06')));
        $this->assertTrue($this->service->isHariKerja(Carbon::parse('2026-01-07')));
        $this->assertTrue($this->service->isHariKerja(Carbon::parse('2026-01-08')));
        $this->assertTrue($this->service->isHariKerja(Carbon::parse('2026-01-09')));
    }

    public function test_is_hari_kerja_sabtu_minggu_false(): void
    {
        // 2026-01-10 = Sabtu, 2026-01-11 = Minggu
        $this->assertFalse($this->service->isHariKerja(Carbon::parse('2026-01-10')));
        $this->assertFalse($this->service->isHariKerja(Carbon::parse('2026-01-11')));
    }

    public function test_tambah_hari_kerja_lewati_weekend(): void
    {
        // Jumat 2026-01-09 + 1 hari kerja = Senin 2026-01-12
        $jumat = Carbon::parse('2026-01-09 10:00:00');
        $hasil = $this->service->tambahHariKerja($jumat, 1);
        $this->assertSame('2026-01-12', $hasil->toDateString());

        // Jumat + 2 hari kerja = Selasa 2026-01-13
        $hasil2 = $this->service->tambahHariKerja($jumat, 2);
        $this->assertSame('2026-01-13', $hasil2->toDateString());
    }

    public function test_tambah_hari_kerja_dari_rabu(): void
    {
        // Rabu 2026-01-07 + 2 hari kerja = Jumat 2026-01-09
        $rabu = Carbon::parse('2026-01-07 08:00:00');
        $hasil = $this->service->tambahHariKerja($rabu, 2);
        $this->assertSame('2026-01-09', $hasil->toDateString());

        // Rabu + 3 hari kerja = Senin 2026-01-12 (lompat weekend)
        $hasil2 = $this->service->tambahHariKerja($rabu, 3);
        $this->assertSame('2026-01-12', $hasil2->toDateString());
    }

    public function test_tambah_hari_kerja_nol_tetap_di_tanggal_sama(): void
    {
        $acuan = Carbon::parse('2026-01-07 08:00:00');
        $hasil = $this->service->tambahHariKerja($acuan, 0);
        $this->assertSame('2026-01-07', $hasil->toDateString());
    }

    public function test_sudah_lewat_dalam_2_hari_kerja(): void
    {
        // Acuan = Senin 2026-01-05 09:00
        $acuan = Carbon::parse('2026-01-05 09:00:00');

        // Sekarang = Selasa 2026-01-06 10:00 (baru 1 hari kerja, belum lewat)
        Carbon::setTestNow(Carbon::parse('2026-01-06 10:00:00'));
        $this->assertFalse($this->service->sudahLewat($acuan, 2));

        // Sekarang = Rabu 2026-01-07 10:00 (2 hari kerja, tepat di batas → lte → true)
        Carbon::setTestNow(Carbon::parse('2026-01-07 10:00:00'));
        $this->assertTrue($this->service->sudahLewat($acuan, 2));

        // Sekarang = Kamis 2026-01-08 10:00 (lebih dari 2 hari kerja)
        Carbon::setTestNow(Carbon::parse('2026-01-08 10:00:00'));
        $this->assertTrue($this->service->sudahLewat($acuan, 2));
    }

    public function test_sudah_lewat_lewati_weekend(): void
    {
        // Acuan = Kamis 2026-01-08 09:00
        $acuan = Carbon::parse('2026-01-08 09:00:00');

        // Senin 2026-01-12 09:00 — sudah lewat 2 hari kerja (Kamis→Jumat→Senin), weekend tidak dihitung
        Carbon::setTestNow(Carbon::parse('2026-01-12 09:00:00'));
        $this->assertTrue($this->service->sudahLewat($acuan, 2));

        // Jumat 2026-01-09 15:00 — baru 1 hari kerja, belum lewat
        Carbon::setTestNow(Carbon::parse('2026-01-09 15:00:00'));
        $this->assertFalse($this->service->sudahLewat($acuan, 2));
    }

    public function test_sudah_lewat_tepat_di_batas_lte(): void
    {
        // Acuan = Senin 2026-01-05 09:00
        $acuan = Carbon::parse('2026-01-05 09:00:00');

        // Batas = Rabu 2026-01-07 09:00
        // `batasWaktu()->lte($this->sekarang())` → true saat exactly equal
        Carbon::setTestNow(Carbon::parse('2026-01-07 09:00:00'));
        $this->assertTrue($this->service->sudahLewat($acuan, 2));
    }
}