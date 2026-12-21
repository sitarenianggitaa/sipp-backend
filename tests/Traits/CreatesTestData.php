<?php

namespace Tests\Traits;

use App\Models\Bidang;
use App\Models\JenisLayananSurvei;
use App\Models\KategoriPengaduan;
use App\Models\KategoriLayanan;
use App\Models\PeriodeSurvei;
use App\Models\Survei;
use App\Models\SurveiJawaban;
use App\Models\SurveiPertanyaan;
use App\Models\User;

trait CreatesTestData
{
    /**
     * Password default user test = 8 digit terakhir NIP (konsisten dengan
     * User::defaultPasswordFromNip). Ini wajib agar AuthController::login
     * bisa lolos dan test login/change-password realistis.
     */
    protected function createUser(array $attrs = []): User
    {
        $nip = $attrs['nip'] ?? $this->uniqueNip();

        return User::create(array_merge([
            'nip'                  => $nip,
            'name'                 => 'Test User',
            'password'             => User::defaultPasswordFromNip($nip),
            'role'                 => 'operator',
            'is_active'            => true,
            'must_change_password' => false,
        ], $attrs));
    }

    protected function createSuperadmin(array $attrs = []): User
    {
        return $this->createUser(array_merge(['role' => 'superadmin'], $attrs));
    }

    protected function createAdmin(array $attrs = []): User
    {
        return $this->createUser(array_merge(['role' => 'admin'], $attrs));
    }

    protected function createOperator(?Bidang $bidang = null, array $attrs = []): User
    {
        $bidang ??= $this->createBidang();

        return $this->createUser(array_merge([
            'role'      => 'operator',
            'bidang_id' => $bidang->id,
        ], $attrs));
    }

    protected function createBidang(array $attrs = []): Bidang
    {
        return Bidang::create(array_merge([
            'nama_bidang' => 'Bidang ' . uniqid(),
            'deskripsi'   => 'Deskripsi uji',
        ], $attrs));
    }

    protected function createKategoriPengaduan(Bidang $bidang, array $attrs = []): KategoriPengaduan
    {
        return KategoriPengaduan::create(array_merge([
            'nama_kategori' => 'Kategori ' . uniqid(),
            'urutan'        => 1,
            'bidang_id'     => $bidang->id,
        ], $attrs));
    }

    protected function createKategoriLayanan(array $attrs = []): KategoriLayanan
    {
        return KategoriLayanan::create(array_merge([
            'nama_kategori' => 'Kategori Layanan ' . uniqid(),
            'urutan'        => 1,
        ], $attrs));
    }

    protected function createPeriode(array $attrs = []): PeriodeSurvei
    {
        return PeriodeSurvei::create(array_merge([
            'nama'            => 'Periode ' . uniqid(),
            'tahun'           => 2075,
            'triwulan'        => 1,
            'tanggal_mulai'   => now()->subDays(30)->toDateString(),
            'tanggal_selesai' => now()->addDays(30)->toDateString(),
            'status'          => 'aktif',
        ], $attrs));
    }

    protected function createJenisLayanan(array $attrs = []): JenisLayananSurvei
    {
        return JenisLayananSurvei::create(array_merge([
            'nama_jenis' => 'Jenis ' . uniqid(),
            'urutan'     => 1,
            'status'     => true,
        ], $attrs));
    }

    protected function createPertanyaan(PeriodeSurvei $periode, array $attrs = []): SurveiPertanyaan
    {
        return SurveiPertanyaan::create(array_merge([
            'periode_id'      => $periode->id,
            'teks_pertanyaan' => 'Pertanyaan ' . uniqid(),
            'urutan'          => 1,
            'status'          => true,
            'dipakai_untuk'   => ['IKM'],
        ], $attrs));
    }

    /**
     * Helper untuk test perhitungan indeks: buat satu Survei + jawaban.
     * $jawaban = [pertanyaan_id => nilai].
     */
    protected function submitSurvei(
        PeriodeSurvei $periode,
        JenisLayananSurvei $jenis,
        array $jawaban
    ): Survei {
        $survei = Survei::create([
            'periode_id'               => $periode->id,
            'jenis_layanan_survei_id'  => $jenis->id,
            'nama_pengisi'             => 'Responden ' . uniqid(),
            'no_hp'                    => '0812345678',
            'jenis_kelamin'            => 'L',
            'umur'                     => 30,
            'pendidikan_terakhir'      => 'D4/S1',
            'tanggal_menerima_layanan' => now()->subDay()->toDateString(),
            'pekerjaan'                => 'ASN',
            'is_disabilitas'           => false,
            'submitted_at'             => now(),
        ]);

        foreach ($jawaban as $pertanyaanId => $nilai) {
            SurveiJawaban::create([
                'survei_id'     => $survei->id,
                'pertanyaan_id' => $pertanyaanId,
                'nilai'         => $nilai,
            ]);
        }

        return $survei;
    }

    /**
     * NIP unik 18 digit. Static counter per proses PHPUnit.
     */
    private function uniqueNip(): string
    {
        static $counter = 0;
        $counter++;
        return '198502022010' . str_pad((string) $counter, 8, '0', STR_PAD_LEFT);
    }
}