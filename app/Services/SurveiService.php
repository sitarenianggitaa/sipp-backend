<?php

namespace App\Services;

use App\Models\PeriodeSurvei;
use App\Models\Survei;
use App\Models\SurveiJawaban;
use App\Models\SurveiPertanyaan;

/**
 * Service untuk pengolahan data survei.
 *
 * Menyediakan konversi skala (6→4, 4→100, 6→4 integer), klasifikasi mutu
 * IKM, perhitungan statistik per pertanyaan, indeks per jenis
 * (IKM/IPKP/IPAK), ringkasan lengkap, data responden, distribusi,
 * indeks akhir, demografi, serta template pertanyaan default.
 */

class SurveiService
{
    /**
     * Mengonversi nilai skala 6 ke skala 4 (desimal).
     *
     * @param  float $nilai6
     * @return float
     */
    public static function skala6Ke4(float $nilai6): float
    {
        return ($nilai6 / 6) * 4;
    }

    /**
     * Mengonversi nilai skala 4 ke skala 100.
     *
     * @param  float $nilai4
     * @return float
     */
    public static function skala4Ke100(float $nilai4): float
    {
        return $nilai4 * 25;
    }

    /**
     * Mengonversi nilai jawaban skala 6 ke skala 4 integer (dibulatkan).
     *
     * @param  int $nilai6
     * @return int
     */
    public static function jawaban6Ke4(int $nilai6): int
    {
        return (int) round(($nilai6 / 6) * 4);
    }

    /**
     * Mengklasifikasikan mutu IKM berdasarkan nilai skala 4
     *
     * @param  float $skala4
     * @return array{huruf: string, label: string}
     */
    public static function mutuIKM(float $skala4): array
    {
        if ($skala4 <= 0) {
            return ['huruf' => '-', 'label' => '-'];
        }
        if ($skala4 >= 3.5324) {
            return ['huruf' => 'A', 'label' => 'Sangat Baik'];
        }
        if ($skala4 >= 3.0644) {
            return ['huruf' => 'B', 'label' => 'Baik'];
        }
        if ($skala4 >= 2.60) {
            return ['huruf' => 'C', 'label' => 'Kurang Baik'];
        }
        return ['huruf' => 'D', 'label' => 'Tidak Baik'];
    }

    /**
     * Menentukan apakah jenis survei adalah IKM.
     *
     * @param  string $jenis
     * @return bool
     */
    private function isIkm(string $jenis): bool
    {
        return strtoupper($jenis) === 'IKM';
    }

    /**
     * Membatasi query ke bulan tertentu berformat "YYYY-MM" berdasarkan
     * kolom `submitted_at`. Mengembalikan query apa adanya jika `$bulan`
     * kosong.
     *
     * @param  mixed       $query
     * @param  string|null $bulan
     * @return mixed
     */
    private function applyBulanFilter($query, ?string $bulan)
    {
        if (!$bulan) {
            return $query;
        }
        return $query
            ->whereYear('submitted_at', (int) substr($bulan, 0, 4))
            ->whereMonth('submitted_at', (int) substr($bulan, 5, 2));
    }

    /**
     * Menghitung statistik per pertanyaan aktif pada periode tertentu.
     * Jika `$jenis` null, hasil menyertakan breakdown `per_jenis` untuk
     * pertanyaan yang dipakai lebih dari satu indeks.
     *
     * @param  string      $periodeId
     * @param  string|null $jenis
     * @param  string|null $jenisLayananId
     * @return array
     */
    public function statistikPerPertanyaan(
        string $periodeId,
        ?string $jenis = null,
        ?string $jenisLayananId = null
    ): array {
        $query = SurveiPertanyaan::where('periode_id', $periodeId)
            ->where('status', true);

        if ($jenis) {
            $query->whereJsonContains('dipakai_untuk', $jenis);
        }

        $pertanyaan = $query->orderBy('urutan')->get();

        $surveiQuery = Survei::where('periode_id', $periodeId);
        if ($jenisLayananId) {
            $surveiQuery->where('jenis_layanan_survei_id', $jenisLayananId);
        }
        $surveiIds = $surveiQuery->pluck('id')->toArray();

        $allJawaban = empty($surveiIds)
            ? collect()
            : SurveiJawaban::whereIn('survei_id', $surveiIds)
                ->whereIn('pertanyaan_id', $pertanyaan->pluck('id'))
                ->select('pertanyaan_id', 'nilai')
                ->get()
                ->groupBy('pertanyaan_id');

        $result = [];

        foreach ($pertanyaan as $p) {
            $nilaiRaw = $allJawaban->get($p->id, collect())->pluck('nilai')->toArray();
            $count    = count($nilaiRaw);

            $applicableJenis = $jenis !== null ? [$jenis] : ($p->dipakai_untuk ?? []);

            $entry = [
                'pertanyaan_id'   => $p->id,
                'urutan'          => $p->urutan,
                'teks_pertanyaan' => $p->teks_pertanyaan,
                'dipakai_untuk'   => $p->dipakai_untuk,
                'jumlah_jawaban'  => $count,
            ];

            if ($jenis !== null) {
                $entry = array_merge($entry, $this->calcStatsPerJenis($nilaiRaw, $jenis, $count));
            } else {
                $perJenis = [];
                foreach ($applicableJenis as $j) {
                    $perJenis[$j] = $this->calcStatsPerJenis($nilaiRaw, $j, $count);
                }
                $entry['per_jenis'] = $perJenis;
            }

            $result[] = $entry;
        }

        return $result;
    }

    /**
     * Menghitung statistik (sum, rata-rata skala 6/4/100) untuk satu jenis
     * berdasarkan nilai jawaban mentah. Aturan konversi IKM vs IPKP/IPAK
     * harus konsisten dengan `hitungIndeks()`.
     *
     * @param  array  $nilaiRaw
     * @param  string $jenis
     * @param  int    $count
     * @return array
     */
    private function calcStatsPerJenis(array $nilaiRaw, string $jenis, int $count): array
    {
        $isIkm = $this->isIkm($jenis);

        if ($isIkm) {
            $sum4 = 0;
            foreach ($nilaiRaw as $n) {
                $sum4 += self::jawaban6Ke4((int) $n);
            }
            $avg4 = $count > 0 ? $sum4 / $count : 0;

            return [
                'sum_nilai'     => $sum4,
                'avg_skala_6'   => null,
                'avg_skala_4'   => round($avg4, 2),
                'avg_skala_100' => round(self::skala4Ke100($avg4), 2),
            ];
        }

        $sum  = array_sum($nilaiRaw);
        $avg6 = $count > 0 ? $sum / $count : 0;
        $avg4 = self::skala6Ke4($avg6);

        return [
            'sum_nilai'     => $sum,
            'avg_skala_6'   => round($avg6, 2),
            'avg_skala_4'   => round($avg4, 2),
            'avg_skala_100' => round(self::skala4Ke100($avg4), 2),
        ];
    }

    /**
     * Menghitung indeks untuk jenis tertentu (IKM/IPKP/IPAK) pada periode
     * dan (opsional) jenis layanan tertentu, termasuk jumlah pertanyaan,
     * responden, jawaban, serta mutu IKM.
     *
     * @param  string      $periodeId
     * @param  string      $jenis
     * @param  string|null $jenisLayananId
     * @return array
     */
    public function hitungIndeks(string $periodeId, string $jenis, ?string $jenisLayananId = null): array
    {
        $idPertanyaan = SurveiPertanyaan::where('periode_id', $periodeId)
            ->where('status', true)
            ->whereJsonContains('dipakai_untuk', $jenis)
            ->pluck('id')
            ->toArray();

        if (empty($idPertanyaan)) {
            return [
                'jenis'             => $jenis,
                'jumlah_pertanyaan' => 0,
                'jumlah_responden'  => 0,
                'jumlah_jawaban'    => 0,
                'sum_nilai'         => 0,
                'avg_skala_6'       => null,
                'avg_skala_4'       => 0,
                'avg_skala_100'     => 0,
                'mutu'              => ['huruf' => '-', 'label' => '-'],
            ];
        }

        $surveiQuery = Survei::where('periode_id', $periodeId);
        if ($jenisLayananId) {
            $surveiQuery->where('jenis_layanan_survei_id', $jenisLayananId);
        }
        $surveiIds = $surveiQuery->pluck('id')->toArray();

        $nilaiRaw = SurveiJawaban::whereIn('survei_id', $surveiIds)
            ->whereIn('pertanyaan_id', $idPertanyaan)
            ->pluck('nilai')
            ->toArray();

        $count = count($nilaiRaw);
        $isIkm = $this->isIkm($jenis);

        if ($isIkm) {
            $sum4 = 0;
            foreach ($nilaiRaw as $n) {
                $sum4 += self::jawaban6Ke4((int) $n);
            }
            $avg4   = $count > 0 ? $sum4 / $count : 0;
            $avg6   = null;
            $avg100 = self::skala4Ke100($avg4);
            $sum    = $sum4;
        } else {
            $sum    = array_sum($nilaiRaw);
            $avg6   = $count > 0 ? $sum / $count : 0;
            $avg4   = self::skala6Ke4($avg6);
            $avg100 = self::skala4Ke100($avg4);
        }

        return [
            'jenis'             => $jenis,
            'jumlah_pertanyaan' => count($idPertanyaan),
            'jumlah_responden'  => count($surveiIds),
            'jumlah_jawaban'    => $count,
            'sum_nilai'         => $sum,
            'avg_skala_6'       => $avg6 !== null ? round($avg6, 2) : null,
            'avg_skala_4'       => round($avg4, 2),
            'avg_skala_100'     => round($avg100, 2),
            'mutu'              => self::mutuIKM($avg4),
        ];
    }

    /**
     * Menghasilkan ringkasan lengkap (IKM, IPKP, IPAK) beserta info
     * periode dan total responden. Melempar ModelNotFoundException bila
     * periode tidak ditemukan.
     *
     * @param  string      $periodeId
     * @param  string|null $jenisLayananId
     * @return array
     */
    public function ringkasanLengkap(string $periodeId, ?string $jenisLayananId = null): array
    {
        $periode = PeriodeSurvei::find($periodeId);

        if (!$periode) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException(
                "Periode survei dengan ID {$periodeId} tidak ditemukan."
            );
        }

        $totalRespondenQuery = Survei::where('periode_id', $periodeId);
        if ($jenisLayananId) {
            $totalRespondenQuery->where('jenis_layanan_survei_id', $jenisLayananId);
        }

        return [
            'periode' => [
                'id'              => $periode->id,
                'nama'            => $periode->nama,
                'tahun'           => $periode->tahun,
                'triwulan'        => $periode->triwulan,
                'tanggal_mulai'   => $periode->tanggal_mulai?->toDateString(),
                'tanggal_selesai' => $periode->tanggal_selesai?->toDateString(),
                'status'          => $periode->status,
            ],
            'total_responden' => $totalRespondenQuery->count(),
            'ikm'             => $this->hitungIndeks($periodeId, 'IKM', $jenisLayananId),
            'ipkp'            => $this->hitungIndeks($periodeId, 'IPKP', $jenisLayananId),
            'ipak'            => $this->hitungIndeks($periodeId, 'IPAK', $jenisLayananId),
        ];
    }

    /**
     * Menyusun data responden pada suatu periode (dengan jenis layanan)
     * untuk keperluan tampilan admin, termasuk penomoran urut.
     *
     * @param  string $periodeId
     * @return array
     */
    public function dataResponden(string $periodeId): array
    {
        $responden = Survei::with(['jenisLayanan:id,nama_jenis'])
            ->where('periode_id', $periodeId)
            ->orderBy('submitted_at')
            ->get();

        return [
            'responden' => $responden->map(fn ($s) => [
                'id'                       => $s->id,
                'no'                       => null,
                'nama'                     => $s->nama_pengisi,
                'no_hp'                    => $s->no_hp,
                'jenis_kelamin'            => $s->jenis_kelamin,
                'umur'                     => $s->umur,
                'pendidikan'               => $s->pendidikan_terakhir,
                'tanggal_menerima_layanan' => $s->tanggal_menerima_layanan?->toDateString(),
                'pekerjaan'                => $s->pekerjaan,
                'is_disabilitas'           => (bool) $s->is_disabilitas,
                'jenis_disabilitas'        => $s->jenis_disabilitas,
                'jenis_layanan'            => $s->jenisLayanan?->nama_jenis,
                'submitted_at'             => $s->submitted_at?->toIso8601String(),
            ])->values()->map(function ($item, $idx) {
                $item['no'] = $idx + 1;
                return $item;
            })->all(),
            'total' => $responden->count(),
        ];
    }

    /**
     * Menghitung distribusi jawaban per pertanyaan untuk jenis tertentu.
     * IKM memakai distribusi 4/3/2/1 dengan sum skala 4; IPKP/IPAK
     * memakai distribusi 6/5/4/3/2/1 dengan sum skala 6.
     *
     * @param  string      $periodeId
     * @param  string      $jenis
     * @param  string|null $bulan
     * @return array
     */
    public function distribusiPerPertanyaan(
        string $periodeId,
        string $jenis,
        ?string $bulan = null
    ): array {
        $pertanyaan = SurveiPertanyaan::where('periode_id', $periodeId)
            ->where('status', true)
            ->whereJsonContains('dipakai_untuk', $jenis)
            ->orderBy('urutan')
            ->get();

        $surveiQuery = Survei::where('periode_id', $periodeId);
        $this->applyBulanFilter($surveiQuery, $bulan);
        $surveiIds = $surveiQuery->pluck('id')->toArray();

        $isIkm     = $this->isIkm($jenis);
        $skalaKeys = $isIkm ? [4, 3, 2, 1] : [6, 5, 4, 3, 2, 1];

        $result = [];
        foreach ($pertanyaan as $p) {
            $jawabanRaw = SurveiJawaban::whereIn('survei_id', $surveiIds)
                ->where('pertanyaan_id', $p->id)
                ->pluck('nilai')
                ->toArray();

            $distribusi = array_fill_keys($skalaKeys, 0);
            $sumAxb     = 0;

            foreach ($jawabanRaw as $n) {
                $val = $isIkm ? self::jawaban6Ke4((int) $n) : (int) $n;
                $distribusi[$val] = ($distribusi[$val] ?? 0) + 1;
                $sumAxb += $val;
            }

            $total = count($jawabanRaw);

            if ($isIkm) {
                $avg4   = $total > 0 ? $sumAxb / $total : 0;
                $avg6   = null;
                $avg100 = self::skala4Ke100($avg4);
            } else {
                $avg6   = $total > 0 ? $sumAxb / $total : 0;
                $avg4   = self::skala6Ke4($avg6);
                $avg100 = self::skala4Ke100($avg4);
            }

            $result[] = [
                'pertanyaan_id'   => $p->id,
                'urutan'          => $p->urutan,
                'teks_pertanyaan' => $p->teks_pertanyaan,
                'distribusi'      => $distribusi,
                'skala'           => $isIkm ? 4 : 6,
                'total'           => $total,
                'sum_axb'         => $sumAxb,
                'avg_skala_6'     => $avg6 !== null ? round($avg6, 4) : null,
                'avg_skala_4'     => round($avg4, 4),
                'avg_skala_100'   => round($avg100, 4),
            ];
        }

        return $result;
    }

    /**
     * Menyusun data responden beserta nilai jawaban per jenis untuk
     * keperluan export. IKM mengonversi jawaban ke skala 4 integer;
     * IPKP/IPAK memakai nilai skala 6 mentah.
     *
     * @param  string      $periodeId
     * @param  string      $jenis
     * @param  string|null $bulan
     * @return array
     */
    public function dataRespondenPerJenis(
        string $periodeId,
        string $jenis,
        ?string $bulan = null
    ): array {
        $pertanyaan = SurveiPertanyaan::where('periode_id', $periodeId)
            ->where('status', true)
            ->whereJsonContains('dipakai_untuk', $jenis)
            ->orderBy('urutan')
            ->get();

        $surveiQuery = Survei::where('periode_id', $periodeId)
            ->with(['jenisLayanan:id,nama_jenis', 'jawaban'])
            ->orderBy('submitted_at', 'asc');
        $this->applyBulanFilter($surveiQuery, $bulan);
        $survei = $surveiQuery->get();

        $isIkm = $this->isIkm($jenis);

        $responden = [];
        foreach ($survei as $idx => $s) {
            $nilai = [];
            foreach ($pertanyaan as $p) {
                $j      = $s->jawaban->firstWhere('pertanyaan_id', $p->id);
                $rawVal = (int) ($j?->nilai ?? 0);

                if ($isIkm && $rawVal > 0) {
                    $rawVal = self::jawaban6Ke4($rawVal);
                }
                $nilai[] = $rawVal;
            }

            $responden[] = [
                'id'                       => $s->id,
                'no'                       => $idx + 1,
                'nama'                     => $s->nama_pengisi,
                'no_hp'                    => $s->no_hp,
                'jenis_kelamin'            => $s->jenis_kelamin === 'L' ? 'L' : 'P',
                'umur'                     => $s->umur,
                'pendidikan'               => $s->pendidikan_terakhir,
                'tanggal_menerima_layanan' => $s->tanggal_menerima_layanan?->format('d/m/Y'),
                'pekerjaan'                => $s->pekerjaan ?? '-',
                'is_disabilitas'           => (bool) $s->is_disabilitas,
                'jenis_disabilitas'        => $s->jenis_disabilitas,
                'jenis_layanan'            => $s->jenisLayanan?->nama_jenis ?? '-',
                'submitted_at'             => $s->submitted_at?->format('d/m/Y H:i'),
                'nilai'                    => $nilai,
                'saran'                    => $s->saran ?? '',
            ];
        }

        return [
            'pertanyaan' => $pertanyaan->map(fn ($p) => [
                'id'              => $p->id,
                'urutan'          => $p->urutan,
                'teks_pertanyaan' => $p->teks_pertanyaan,
            ])->toArray(),
            'responden' => $responden,
        ];
    }

    /**
     * Menghitung indeks akhir per jenis (ringkasan dari distribusi
     * per pertanyaan), termasuk jumlah pertanyaan, jawaban, sum, rata-rata
     * skala, dan mutu IKM.
     *
     * @param  string      $periodeId
     * @param  string      $jenis
     * @param  string|null $bulan
     * @return array
     */
    public function indeksAkhirPerJenis(
        string $periodeId,
        string $jenis,
        ?string $bulan = null
    ): array {
        $statistik = $this->distribusiPerPertanyaan($periodeId, $jenis, $bulan);
        $isIkm     = $this->isIkm($jenis);

        if (empty($statistik)) {
            return [
                'jenis'             => $jenis,
                'jumlah_pertanyaan' => 0,
                'jumlah_jawaban'    => 0,
                'sum_total'         => 0,
                'avg_skala_6'       => null,
                'avg_skala_4'       => 0,
                'avg_skala_100'     => 0,
                'mutu'              => ['huruf' => '-', 'label' => '-'],
            ];
        }

        $totalJawaban = array_sum(array_column($statistik, 'total'));
        $sumTotal     = array_sum(array_column($statistik, 'sum_axb'));

        if ($isIkm) {
            $avg4   = $totalJawaban > 0 ? $sumTotal / $totalJawaban : 0;
            $avg6   = null;
            $avg100 = self::skala4Ke100($avg4);
        } else {
            $avg6   = $totalJawaban > 0 ? $sumTotal / $totalJawaban : 0;
            $avg4   = self::skala6Ke4($avg6);
            $avg100 = self::skala4Ke100($avg4);
        }

        return [
            'jenis'             => $jenis,
            'jumlah_pertanyaan' => count($statistik),
            'jumlah_jawaban'    => $totalJawaban,
            'sum_total'         => $sumTotal,
            'avg_skala_6'       => $avg6 !== null ? round($avg6, 4) : null,
            'avg_skala_4'       => round($avg4, 4),
            'avg_skala_100'     => round($avg100, 4),
            'mutu'              => self::mutuIKM($avg4),
        ];
    }

    /**
     * Menghitung demografi responden (jenis kelamin, pendidikan, umur,
     * pekerjaan, disabilitas, jenis disabilitas). Umur dibagi ke rentang
     * 20-35, 36-50, 51-65; data di luar rentang tidak dihitung.
     *
     * @param  string      $periodeId
     * @param  string|null $bulan
     * @return array
     */
    public function demografi(string $periodeId, ?string $bulan = null): array
    {
        $query = Survei::where('periode_id', $periodeId);

        if ($bulan) {
            $query->whereYear('submitted_at', substr($bulan, 0, 4))
                  ->whereMonth('submitted_at', (int) substr($bulan, 5, 2));
        }

        $responden = $query->get([
            'jenis_kelamin', 'umur', 'pendidikan_terakhir',
            'pekerjaan', 'is_disabilitas', 'jenis_disabilitas',
        ]);

        $total = $responden->count();

        $jk = ['L' => 0, 'P' => 0];
        foreach ($responden as $r) {
            if (isset($jk[$r->jenis_kelamin])) $jk[$r->jenis_kelamin]++;
        }

        $pendidikanKeys = [
            'Tidak sekolah', 'SD/Sederajat', 'SMP/Sederajat', 'SMA/Sederajat',
            'D1/D2/D3', 'D4/S1', 'S2', 'S3',
        ];
        $pendidikan = array_fill_keys($pendidikanKeys, 0);
        foreach ($responden as $r) {
            if (isset($pendidikan[$r->pendidikan_terakhir])) $pendidikan[$r->pendidikan_terakhir]++;
        }

        $umur = ['20-35' => 0, '36-50' => 0, '51-65' => 0];
        foreach ($responden as $r) {
            $u = (int) $r->umur;
            if ($u >= 20 && $u <= 35)      $umur['20-35']++;
            elseif ($u >= 36 && $u <= 50)  $umur['36-50']++;
            elseif ($u >= 51 && $u <= 65)  $umur['51-65']++;
        }

        $pekerjaanKeys = [
            'ASN', 'Swasta', 'Pelajar/Mahasiswa', 'Pensiunan', 'TNI',
            'Wirausaha', 'Petani/Nelayan', 'Lainnya', 'POLRI',
            'Ibu Rumah Tangga', 'Pekerja Lepas/Freelance',
        ];
        $pekerjaan = array_fill_keys($pekerjaanKeys, 0);
        foreach ($responden as $r) {
            if ($r->pekerjaan && isset($pekerjaan[$r->pekerjaan])) $pekerjaan[$r->pekerjaan]++;
        }

        $disabilitas = ['ya' => 0, 'tidak' => 0];
        foreach ($responden as $r) {
            $disabilitas[$r->is_disabilitas ? 'ya' : 'tidak']++;
        }

        $jenisDisabilitasKeys = ['Fisik', 'Mental', 'Intelektual', 'Sensorik'];
        $jenisDisabilitas = array_fill_keys($jenisDisabilitasKeys, 0);
        foreach ($responden as $r) {
            if ($r->is_disabilitas && $r->jenis_disabilitas
                && isset($jenisDisabilitas[$r->jenis_disabilitas])) {
                $jenisDisabilitas[$r->jenis_disabilitas]++;
            }
        }

        return [
            'total_responden'    => $total,
            'jenis_kelamin'      => $jk,
            'pendidikan'         => $pendidikan,
            'umur'               => $umur,
            'pekerjaan'          => $pekerjaan,
            'disabilitas'        => $disabilitas,
            'jenis_disabilitas'  => $jenisDisabilitas,
        ];
    }

    /**
     * Mengembalikan template 16 pertanyaan default (identik dengan
     * PertanyaanSurveiTemplateSeeder::getTemplate()) untuk setup tahun baru.
     *
     * @return array
     */
    public static function defaultQuestionsTemplate(): array
    {
        return [
            // IKM + IPKP (8 pertanyaan)
            ['urutan' => 1,  'dipakai_untuk' => ['IKM', 'IPKP'], 'teks_pertanyaan' => 'Informasi Pelayanan pada BKPSDM telah tersedia melalui media elektronik maupun non elektronik'],
            ['urutan' => 2,  'dipakai_untuk' => ['IKM', 'IPKP'], 'teks_pertanyaan' => 'Persyaratan pelayanan yang diinformasikan sesuai dengan persyaratan yang telah ditetapkan BKPSDM'],
            ['urutan' => 3,  'dipakai_untuk' => ['IKM', 'IPKP'], 'teks_pertanyaan' => 'Prosedur/Alur pelayanan yang ditetapkan BKPSDM mudah diikuti/dilakukan'],
            ['urutan' => 4,  'dipakai_untuk' => ['IKM', 'IPKP'], 'teks_pertanyaan' => 'Jangka waktu penyelesaian pelayanan yang diterima Bapak/Ibu telah sesuai dengan yang ditetapkan BKPSDM'],
            ['urutan' => 5,  'dipakai_untuk' => ['IKM', 'IPKP'], 'teks_pertanyaan' => 'Biaya layanan yang diterima Bapak/Ibu telah sesuai dengan ketentuan yang ditetapkan dan diberikan secara gratis tanpa dipungut biaya apapun pada BKPSDM'],
            ['urutan' => 6,  'dipakai_untuk' => ['IKM', 'IPKP'], 'teks_pertanyaan' => 'Aplikasi sistem pelayanan online pada BKPSDM merespon kebutuhan Bapak/Ibu dengan cepat (membuka halaman, konten, pencarian informasi, unduh/unggah)'],
            ['urutan' => 7,  'dipakai_untuk' => ['IKM', 'IPKP'], 'teks_pertanyaan' => 'Layanan konsultasi dan pengaduan yang disediakan BKPSDM mudah diakses'],
            ['urutan' => 8,  'dipakai_untuk' => ['IKM', 'IPKP'], 'teks_pertanyaan' => 'Sistem pelayanan online yang disediakan BKPSDM nyaman dan mudah digunakan'],

            // IKM saja (3 pertanyaan)
            ['urutan' => 9,  'dipakai_untuk' => ['IKM'], 'teks_pertanyaan' => 'Standar dan prosedur pelayanan pada BKPSDM diinformasikan dengan jelas'],
            ['urutan' => 10, 'dipakai_untuk' => ['IKM'], 'teks_pertanyaan' => 'Produk layanan yang diterima Bapak/Ibu sesuai dengan yang dipublikasikan oleh BKPSDM'],
            ['urutan' => 11, 'dipakai_untuk' => ['IKM'], 'teks_pertanyaan' => 'Fitur pada aplikasi sistem layanan online BKPSDM mudah digunakan'],

            // IKM + IPAK (5 pertanyaan)
            ['urutan' => 12, 'dipakai_untuk' => ['IKM', 'IPAK'], 'teks_pertanyaan' => 'Tidak ada diskriminasi pelayanan pada BKPSDM'],
            ['urutan' => 13, 'dipakai_untuk' => ['IKM', 'IPAK'], 'teks_pertanyaan' => 'Tidak ada pelayanan diluar prosedur/kecurangan pelayanan pada BKPSDM'],
            ['urutan' => 14, 'dipakai_untuk' => ['IKM', 'IPAK'], 'teks_pertanyaan' => 'Tidak ada penerimaan imbalan uang/barang/fasilitas diluar ketentuan yang berlaku pada BKPSDM'],
            ['urutan' => 15, 'dipakai_untuk' => ['IKM', 'IPAK'], 'teks_pertanyaan' => 'Tidak ada pungutan liar (pungli) pada BKPSDM'],
            ['urutan' => 16, 'dipakai_untuk' => ['IKM', 'IPAK'], 'teks_pertanyaan' => 'Tidak ada percaloan/perantara tidak resmi pada BKPSDM'],
        ];
    }
}