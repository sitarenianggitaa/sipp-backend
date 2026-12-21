<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pengaduan;
use App\Models\PeriodeSurvei;
use App\Models\Pengaturan;
use App\Models\Survei;
use App\Services\SurveiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Controller untuk pengaturan publik yang dapat diakses tanpa autentikasi.
 *
 * Menyediakan pengaturan umum, running text, dan agregator beranda publik
 * (pengaturan, running text, statistik pengaduan per status, serta indeks
 * survei periode aktif). Data beranda dan indeks di-cache untuk mengurangi
 * beban query; cache beranda diinvalidasi saat admin memperbarui pengaturan.
 */
class PengaturanPublikController extends Controller
{
    /**
     * GET /api/public/pengaturan
     *
     * Menampilkan pengaturan yang aman untuk publik: logo, kontak,
     * dan toggle kartu beranda.
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        $s = Pengaturan::getAllAsArray();
        $logoPath = $s['logo_url'] ?? '';

        return response()->json([
            'data' => [
                'logo_url' => !empty($logoPath) ? asset('storage/' . $logoPath) : '',
                'kontak' => [
                    'alamat'  => $s['kontak_alamat'] ?? '',
                    'telepon' => $s['kontak_telepon'] ?? '',
                    'email'   => $s['kontak_email'] ?? '',
                    'jam'     => $s['kontak_jam'] ?? '',
                ],
                'beranda' => [
                    'jumlah_pegawai'  => (int) ($s['jumlah_pegawai'] ?? 0),
                    'kartu_pengaduan' => ($s['kartu_pengaduan'] ?? '1') === '1',
                    'kartu_survei'    => ($s['kartu_survei'] ?? '1') === '1',
                    'kartu_pegawai'   => ($s['kartu_pegawai'] ?? '1') === '1',
                    'kartu_kontak'    => ($s['kartu_kontak'] ?? '1') === '1',
                ],
            ],
        ]);
    }

    /**
     * GET /api/public/running-text
     *
     * Menampilkan teks running text beserta status aktifnya.
     *
     * @return JsonResponse
     */
    public function runningText(): JsonResponse
    {
        $teks  = Pengaturan::getValue('running_text', '');
        $aktif = Pengaturan::getValue('running_text_aktif', '1') === '1';

        return response()->json([
            'data' => [
                'teks'  => $teks,
                'aktif' => $aktif,
            ],
        ]);
    }

    /**
     * GET /api/public/beranda
     *
     * Agregator data beranda lengkap: pengaturan, running text, statistik
     * pengaduan (total dan per status beserta persen), serta indeks
     * IKM/IPKP/IPAK periode aktif. Di-cache 2 menit; cache diinvalidasi
     * saat admin memperbarui pengaturan.
     *
     * @return JsonResponse
     */
    public function beranda(): JsonResponse
    {
        $data = cache()->remember('public.beranda', 120, function () {
            $s = Pengaturan::getAllAsArray();
            $logoPath = $s['logo_url'] ?? '';

            $statusCounts = Pengaduan::select('status', DB::raw('COUNT(*) as total'))
                ->groupBy('status')
                ->pluck('total', 'status')
                ->toArray();

            $totalPengaduan = array_sum($statusCounts);

            $perStatus = [];
            foreach (['baru', 'baru_diteruskan', 'diproses', 'menunggu_konfirmasi', 'selesai'] as $status) {
                $count = (int) ($statusCounts[$status] ?? 0);
                $perStatus[$status] = [
                    'count'  => $count,
                    'persen' => $totalPengaduan > 0
                        ? round(($count / $totalPengaduan) * 100, 2)
                        : 0,
                ];
            }

            $periodeAktif = PeriodeSurvei::aktifSekarang();
            $ikm = $ipkp = $ipak = null;

            if ($periodeAktif) {
                $ikm  = $this->hitungIndeksCached($periodeAktif->id, 'IKM');
                $ipkp = $this->hitungIndeksCached($periodeAktif->id, 'IPKP');
                $ipak = $this->hitungIndeksCached($periodeAktif->id, 'IPAK');
            }

            return [
                'pengaturan' => [
                    'logo_url' => !empty($logoPath) ? asset('storage/' . $logoPath) : '',
                    'kontak' => [
                        'alamat'  => $s['kontak_alamat'] ?? '',
                        'telepon' => $s['kontak_telepon'] ?? '',
                        'email'   => $s['kontak_email'] ?? '',
                        'jam'     => $s['kontak_jam'] ?? '',
                    ],
                    'beranda' => [
                        'jumlah_pegawai'  => (int) ($s['jumlah_pegawai'] ?? 0),
                        'kartu_pengaduan' => ($s['kartu_pengaduan'] ?? '1') === '1',
                        'kartu_survei'    => ($s['kartu_survei'] ?? '1') === '1',
                        'kartu_pegawai'   => ($s['kartu_pegawai'] ?? '1') === '1',
                        'kartu_kontak'    => ($s['kartu_kontak'] ?? '1') === '1',
                    ],
                ],
                'running_text' => [
                    'teks'  => $s['running_text'] ?? '',
                    'aktif' => ($s['running_text_aktif'] ?? '1') === '1',
                ],
                'statistik' => [
                    'pengaduan' => [
                        'total'      => $totalPengaduan,
                        'per_status' => $perStatus,
                    ],
                    'survei' => [
                        'total_responden' => Survei::count(),
                        'periode_aktif' => $periodeAktif ? [
                            'id'       => $periodeAktif->id,
                            'nama'     => $periodeAktif->nama,
                            'tahun'    => $periodeAktif->tahun,
                            'triwulan' => $periodeAktif->triwulan,
                        ] : null,
                        'ikm'  => $ikm,
                        'ipkp' => $ipkp,
                        'ipak' => $ipak,
                    ],
                ],
            ];
        });

        return response()->json(['data' => $data]);
    }

    /**
     * Menghitung indeks survei untuk periode dan jenis tertentu dengan
     * cache 5 menit, mengembalikan skor skala 100, mutu, dan label.
     *
     * @param  string $periodeId
     * @param  string $jenis
     * @return array
     */
    private function hitungIndeksCached(string $periodeId, string $jenis): array
    {
        $cacheKey = "beranda.indeks.{$periodeId}.{$jenis}";

        return cache()->remember($cacheKey, 300, function () use ($periodeId, $jenis) {
            $service = app(SurveiService::class);
            $result  = $service->hitungIndeks($periodeId, $jenis);

            return [
                'skor'  => $result['avg_skala_100'],
                'mutu'  => $result['mutu']['huruf'] ?? '-',
                'label' => $result['mutu']['label'] ?? '-',
            ];
        });
    }
}