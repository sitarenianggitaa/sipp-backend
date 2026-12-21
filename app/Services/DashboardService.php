<?php

namespace App\Services;

use App\Models\LogAktivitas;
use App\Models\Bidang;
use App\Models\DokumenPelayanan;
use App\Models\KategoriLayanan;
use App\Models\LayananInfo;
use App\Models\Pengaduan;
use App\Models\PeriodeSurvei;
use App\Models\PortalAplikasi;
use App\Models\Survei;
use App\Models\SurveiJawaban;
use App\Models\SurveiPertanyaan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Service untuk menyusun data dashboard admin dan operator.
 *
 * Menyediakan agregasi statistik lintas modul (layanan, dokumen, portal,
 * pengaduan, survei, user), statistik pengaduan global dan per operator,
 * statistik survei (IKM/IPKP/IPAK) untuk periode aktif, serta daftar
 * pengaduan dan log terbaru. Perhitungan pengaduan "stale" menggunakan
 * `HariKerjaService` sehingga hanya menghitung hari kerja (Sabtu/Minggu
 * dilewati).
 */
class DashboardService
{
    /**
     * Menyuntikkan HariKerjaService untuk perhitungan stale berbasis
     * hari kerja.
     *
     * @param HariKerjaService $hariKerja
     */
    public function __construct(
        private HariKerjaService $hariKerja
    ) {}

    /**
     * Menyusun seluruh data dashboard admin: stat card, statistik
     * pengaduan, statistik survei, pengaduan terbaru, log terbaru, dan
     * info periode aktif.
     *
     * @return array
     */
    public function adminDashboard(): array
    {
        return [
            'stat_cards' => $this->adminStatCards(),
            'pengaduan' => $this->statistikPengaduan(),
            'survei' => $this->statistikSurvei(),
            'pengaduan_terbaru' => $this->pengaduanTerbaru(null, 5),
            'log_terbaru' => $this->logTerbaru(5),
            'periode_aktif' => $this->periodeAktif(),
        ];
    }

    /**
     * Menyusun data dashboard operator: stat card operator, statistik
     * pengaduan operator, pengaduan terbaru operator, dan info bidang.
     *
     * @param  User $user
     * @return array
     */
    public function operatorDashboard(User $user): array
    {
        return [
            'stat_cards' => $this->operatorStatCards($user),
            'pengaduan' => $this->statistikPengaduanOperator($user),
            'pengaduan_terbaru' => $this->pengaduanTerbaruOperator($user, 5),
            'info_bidang' => [
                'id' => $user->bidang_id,
                'nama_bidang' => $user->bidang?->nama_bidang ?? '-',
            ],
        ];
    }

    /**
     * Menyusun stat card untuk dashboard admin: layanan, dokumen,
     * portal, pengaduan (termasuk stale dan ditutup otomatis),
     * responden survei, dan user berdasarkan role.
     *
     * @return array
     */
    private function adminStatCards(): array
    {
        return [
            'layanan' => [
                'total' => LayananInfo::count(),
                'published' => LayananInfo::where('status', 'published')->count(),
                'draft' => LayananInfo::where('status', 'draft')->count(),
                'kategori' => KategoriLayanan::count(),
            ],
            'dokumen' => [
                'total' => DokumenPelayanan::count(),
                'total_unduhan' => (int) DokumenPelayanan::sum('jumlah_unduhan'),
            ],
            'portal' => [
                'total' => PortalAplikasi::count(),
                'aktif' => PortalAplikasi::where('status', true)->count(),
            ],
            'pengaduan' => [
                'total'              => Pengaduan::count(),
                'baru'               => Pengaduan::where('status', 'baru')->count(),
                'ditutup_otomatis'   => Pengaduan::whereIn('close_type', ['auto_baru', 'auto_konfirmasi'])->count(),
                'stale'              => $this->hitungStale(),
            ],
            'responden' => [
                'total' => Survei::count(),
            ],
            'users' => [
                'total' => User::count(),
                'admin' => User::where('role', 'admin')->count(),
                'operator' => User::where('role', 'operator')->count(),
            ],
        ];
    }

    /**
     * Menyusun stat card untuk dashboard operator berdasarkan pengaduan
     * yang ditugaskan ke operator tersebut, mencakup jumlah per status,
     * selesai dengan feedback, ditutup otomatis, stale, dan total.
     *
     * @param  User $user
     * @return array
     */
    private function operatorStatCards(User $user): array
    {
        $base = Pengaduan::where('operator_id', $user->id);

        return [
            'baru_diteruskan'         => (clone $base)->where('status', 'baru_diteruskan')->count(),
            'diproses'                => (clone $base)->where('status', 'diproses')->count(),
            'menunggu_konfirmasi'     => (clone $base)->where('status', 'menunggu_konfirmasi')->count(),
            'selesai'                 => (clone $base)->where('status', 'selesai')->count(),
            'selesai_dengan_feedback' => (clone $base)->where('close_type', 'feedback')->count(),
            'ditutup_otomatis'        => (clone $base)->where('close_type', 'auto_konfirmasi')->count(),
            'stale'                   => $this->hitungStale($user->id),
            'total'                   => (clone $base)->count(),
        ];
    }

    /**
     * Menyusun statistik pengaduan global: total, breakdown per status,
     * kepuasan (puas/tidak puas/belum feedback), penutupan (via
     * feedback/otomatis/stale), serta metrik response/satisfaction/
     * auto-close rate.
     *
     * @return array
     */
    private function statistikPengaduan(): array
    {
        $statusCounts = Pengaduan::select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status')
            ->toArray();

        $closeCounts = Pengaduan::whereNotNull('close_type')
            ->select('close_type', DB::raw('COUNT(*) as total'))
            ->groupBy('close_type')
            ->pluck('total', 'close_type')
            ->toArray();

        $autoBaru       = $closeCounts['auto_baru'] ?? 0;
        $autoKonfirmasi = $closeCounts['auto_konfirmasi'] ?? 0;
        $autoCloseTotal = $autoBaru + $autoKonfirmasi;

        $puas      = Pengaduan::where('status_kepuasan', 'puas')->count();
        $tidakPuas = Pengaduan::where('status_kepuasan', 'tidak_puas')->count();
        $feedback  = $puas + $tidakPuas;

        $total = array_sum($statusCounts);

        $belumFeedback = Pengaduan::whereNull('status_kepuasan')
            ->where('status', 'menunggu_konfirmasi')
            ->count();

        $selesai = $statusCounts['selesai'] ?? 0;

        return [
            'total' => $total,
            'per_status' => [
                'baru'                => $statusCounts['baru'] ?? 0,
                'baru_diteruskan'     => $statusCounts['baru_diteruskan'] ?? 0,
                'diproses'            => $statusCounts['diproses'] ?? 0,
                'menunggu_konfirmasi' => $statusCounts['menunggu_konfirmasi'] ?? 0,
                'selesai'             => $selesai,
            ],
            'kepuasan' => [
                'puas'           => $puas,
                'tidak_puas'     => $tidakPuas,
                'belum_feedback' => $belumFeedback,
                'persen_puas'    => $feedback > 0
                    ? round(($puas / $feedback) * 100, 2)
                    : 0,
            ],
            'penutupan' => [
                'via_feedback'     => $closeCounts['feedback'] ?? 0,
                'ditutup_otomatis' => $autoCloseTotal,
                'auto_baru'        => $autoBaru,
                'auto_konfirmasi'  => $autoKonfirmasi,
                'stale'            => $this->hitungStale(),
            ],
            'metrik' => [
                'response_rate' => $selesai > 0
                    ? round(($feedback / $selesai) * 100, 2)
                    : 0,
                'satisfaction_rate' => $feedback > 0
                    ? round(($puas / $feedback) * 100, 2)
                    : 0,
                'auto_close_rate' => $total > 0
                    ? round(($autoCloseTotal / $total) * 100, 2)
                    : 0,
            ],
        ];
    }

    /**
     * Menyusun statistik pengaduan untuk operator tertentu: total,
     * kepuasan (puas/tidak puas/persen puas), dan penutupan (selesai,
     * via feedback, ditutup otomatis).
     *
     * @param  User $user
     * @return array
     */
    private function statistikPengaduanOperator(User $user): array
    {
        $base  = Pengaduan::where('operator_id', $user->id);
        $total = (clone $base)->count();

        $puas      = (clone $base)->where('status_kepuasan', 'puas')->count();
        $tidakPuas = (clone $base)->where('status_kepuasan', 'tidak_puas')->count();
        $feedback  = $puas + $tidakPuas;

        $viaFeedback     = (clone $base)->where('close_type', 'feedback')->count();
        $autoKonfirmasi  = (clone $base)->where('close_type', 'auto_konfirmasi')->count();

        return [
            'total' => $total,
            'kepuasan' => [
                'puas'        => $puas,
                'tidak_puas'  => $tidakPuas,
                'persen_puas' => $feedback > 0
                    ? round(($puas / $feedback) * 100, 2)
                    : 0,
            ],
            'penutupan' => [
                'selesai'          => $viaFeedback + $autoKonfirmasi,
                'via_feedback'     => $viaFeedback,
                'ditutup_otomatis' => $autoKonfirmasi,
            ],
        ];
    }

    /**
     * Menghitung jumlah pengaduan "stale", yaitu pengaduan berstatus
     * `baru_diteruskan` atau `diproses` yang sudah melewati batas hari
     * kerja tertentu (2 hari kerja) dari `updated_at`. Perhitungan
     * memakai HariKerjaService sehingga Sabtu/Minggu tidak dihitung.
     * Parameter `$operatorId` opsional untuk membatasi ke operator
     * tertentu.
     *
     * @param  string|null $operatorId
     * @return int
     */
    private function hitungStale(?string $operatorId = null): int
    {
        $query = Pengaduan::whereIn('status', ['baru_diteruskan', 'diproses'])
            ->where('updated_at', '<=', now()->subDays(4));

        if ($operatorId) {
            $query->where('operator_id', $operatorId);
        }

        return $query->get(['id', 'updated_at'])
            ->filter(fn ($p) => $this->hariKerja->sudahLewat($p->updated_at, 2))
            ->count();
    }

    /**
     * Menyusun statistik survei global: total responden, info periode
     * aktif (jika ada), dan indeks IKM/IPKP/IPAK untuk periode aktif.
     * Jika tidak ada periode aktif, indeks dikembalikan 0.
     *
     * @return array
     */
    private function statistikSurvei(): array
    {
        $periodeAktif = $this->periodeAktif();
        $totalRespondenGlobal = Survei::count();

        if (!$periodeAktif) {
            return [
                'total_responden' => $totalRespondenGlobal,
                'periode_aktif' => null,
                'indeks' => ['ikm' => 0, 'ipkp' => 0, 'ipak' => 0],
            ];
        }

        $periodeId = $periodeAktif['id'];

        return [
            'total_responden' => $totalRespondenGlobal,
            'periode_aktif' => $periodeAktif,
            'indeks' => [
                'ikm'  => $this->hitungIndeks('IKM', $periodeId),
                'ipkp' => $this->hitungIndeks('IPKP', $periodeId),
                'ipak' => $this->hitungIndeks('IPAK', $periodeId),
            ],
        ];
    }

    /**
     * Menghitung indeks skala 100 untuk jenis tertentu (IKM/IPKP/IPAK)
     * pada periode yang diberikan. IKM mengonversi jawaban skala 6 ke
     * skala 4 dengan pembulatan sebelum dikalikan 25; IPKP/IPAK
     * menghitung rata-rata skala 6 lalu dikonversi ke skala 4 dan
     * skala 100.
     *
     * @param  string $jenis
     * @param  string $periodeId
     * @return float
     */
    private function hitungIndeks(string $jenis, string $periodeId): float
    {
        $pertanyaanIds = SurveiPertanyaan::where('periode_id', $periodeId)
            ->where('status', true)
            ->whereJsonContains('dipakai_untuk', $jenis)
            ->pluck('id')
            ->toArray();

        if (empty($pertanyaanIds)) return 0;

        $surveiIds = Survei::where('periode_id', $periodeId)->pluck('id')->toArray();
        if (empty($surveiIds)) return 0;

        $jawaban = SurveiJawaban::whereIn('survei_id', $surveiIds)
            ->whereIn('pertanyaan_id', $pertanyaanIds)
            ->pluck('nilai')
            ->toArray();

        if (empty($jawaban)) return 0;

        $count = count($jawaban);

        if (strtoupper($jenis) === 'IKM') {
            $sum4 = 0;
            foreach ($jawaban as $n) {
                $sum4 += (int) round(((int) $n / 6) * 4);
            }
            return round(($sum4 / $count) * 25, 2);
        }

        $avg6 = array_sum($jawaban) / $count;
        return round((($avg6 / 6) * 4) * 25, 2);
    }

    /**
     * Mengambil daftar pengaduan terbaru (default 5), opsional dibatasi
     * pada operator tertentu, dan memformat tiap baris untuk response
     * dashboard.
     *
     * @param  User|null $operator
     * @param  int       $limit
     * @return array
     */
    private function pengaduanTerbaru(?User $operator = null, int $limit = 5): array
    {
        $query = Pengaduan::with(['kategori:id,nama_kategori'])
            ->orderBy('created_at', 'desc')
            ->limit($limit);

        if ($operator) {
            $query->where('operator_id', $operator->id);
        }

        return $query->get()->map(fn ($p) => $this->formatPengaduan($p))->toArray();
    }

    /**
     * Mengambil pengaduan terbaru khusus untuk operator yang login.
     *
     * @param  User $user
     * @param  int  $limit
     * @return array
     */
    private function pengaduanTerbaruOperator(User $user, int $limit = 5): array
    {
        return $this->pengaduanTerbaru($user, $limit);
    }

    /**
     * Memformat satu pengaduan menjadi array response dashboard,
     * termasuk pemotongan `isi_pengaduan` hingga 150 karakter dan
     * flag `is_auto_closed`.
     *
     * @param  Pengaduan $p
     * @return array
     */
    private function formatPengaduan(Pengaduan $p): array
    {
        return [
            'id'             => $p->id,
            'kode_tiket'     => $p->kode_tiket,
            'isi_pengaduan'  => mb_substr($p->isi_pengaduan, 0, 150)
                . (mb_strlen($p->isi_pengaduan) > 150 ? '...' : ''),
            'status'         => $p->status,
            'status_kepuasan'=> $p->status_kepuasan,
            'close_type'     => $p->close_type,
            'is_auto_closed' => $p->is_auto_closed,
            'sudah_dilihat'  => $p->sudah_dilihat,
            'kategori' => $p->kategori ? [
                'id'            => $p->kategori->id,
                'nama_kategori' => $p->kategori->nama_kategori,
            ] : null,
            'created_at' => $p->created_at?->toIso8601String(),
        ];
    }

    /**
     * Mengambil daftar log aktivitas terbaru (belum dihapus) yang
     * diurutkan berdasarkan `created_at` menurun.
     *
     * @param  int $limit
     * @return array
     */
    private function logTerbaru(int $limit = 5): array
    {
        return LogAktivitas::whereNull('deleted_at')
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get()
            ->map(fn ($l) => [
                'id'          => $l->id,
                'admin_name'  => $l->admin_name,
                'admin_role'  => $l->admin_role,
                'action'      => $l->action,
                'description' => $l->description,
                'created_at'  => $l->created_at?->toIso8601String(),
            ])
            ->toArray();
    }

    /**
     * Mengambil info periode survei yang sedang aktif beserta jumlah
     * responden dan pertanyaan aktif. Mengembalikan null jika tidak ada
     * periode aktif.
     *
     * @return array|null
     */
    private function periodeAktif(): ?array
    {
        $periode = PeriodeSurvei::aktifSekarang();

        if (!$periode) {
            return null;
        }

        return [
            'id'               => $periode->id,
            'nama'             => $periode->nama,
            'tahun'            => $periode->tahun,
            'triwulan'         => $periode->triwulan,
            'tanggal_mulai'    => $periode->tanggal_mulai?->toDateString(),
            'tanggal_selesai'  => $periode->tanggal_selesai?->toDateString(),
            'jumlah_responden' => Survei::where('periode_id', $periode->id)->count(),
            'jumlah_pertanyaan' => SurveiPertanyaan::where('periode_id', $periode->id)
                ->where('status', true)
                ->count(),
        ];
    }
}