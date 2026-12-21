<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\PeriodeSurvei;
use App\Models\Survei;
use App\Models\SurveiPertanyaan;
use App\Services\LogAktivitasService;
use App\Services\SurveiService;
use App\Support\ActivityAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Controller untuk mengelola hasil survei via API admin.
 *
 * Menangani ringkasan hasil, daftar responden, arsip responden,
 * detail responden, hapus/restore responden, tren indeks, dan dashboard.
 */

class SurveiHasilController extends Controller
{
    /**
     * Menyuntikkan SurveiService dan LogAktivitasService.
     *
     * @param  SurveiService       $service
     * @param  LogAktivitasService $logService
     */
    public function __construct(
        private SurveiService $service,
        private LogAktivitasService $logService
    ) {}

    /**
     * GET /api/admin/survei/hasil
     *
     * Menampilkan ringkasan lengkap dan statistik per pertanyaan untuk
     * periode tertentu, dengan filter opsional jenis layanan.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function hasil(Request $request): JsonResponse
    {
        $periodeId = $request->periode_id ?? PeriodeSurvei::aktifSekarang()?->id;

        if (!$periodeId) {
            return response()->json([
                'message' => 'Pilih periode atau aktifkan salah satu periode.',
            ], 422);
        }

        $jenisLayananId = $request->jenis_layanan_id;
        $ringkasan      = $this->service->ringkasanLengkap($periodeId, $jenisLayananId);
        $statistik      = $this->service->statistikPerPertanyaan($periodeId, null, $jenisLayananId);

        return response()->json([
            'data' => [
                'ringkasan'                => $ringkasan,
                'statistik_per_pertanyaan' => $statistik,
            ],
        ]);
    }

    /**
     * GET /api/admin/survei/responden
     *
     * Menampilkan daftar responden survei pada periode tertentu.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function responden(Request $request): JsonResponse
    {
        $periodeId = $request->periode_id ?? PeriodeSurvei::aktifSekarang()?->id;

        if (!$periodeId) {
            return response()->json(['message' => 'Pilih periode.'], 422);
        }

        $data = $this->service->dataResponden($periodeId);

        return response()->json(['data' => $data]);
    }

    /**
     * GET /api/admin/survei/responden-trash
     *
     * Menampilkan daftar responden yang sudah di-soft-delete pada periode
     * tertentu, diurutkan berdasarkan `deleted_at` terbaru.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function respondenTrash(Request $request): JsonResponse
    {
        $periodeId = $request->periode_id ?? PeriodeSurvei::aktifSekarang()?->id;

        if (!$periodeId) {
            return response()->json(['message' => 'Pilih periode.'], 422);
        }

        $items = Survei::onlyTrashed()
            ->with([
                'jenisLayanan:id,nama_jenis',
                'periode:id,nama',
            ])
            ->where('periode_id', $periodeId)
            ->orderBy('deleted_at', 'desc')
            ->get();

        return response()->json([
            'data' => $items->map(fn ($s) => [
                'id'                  => $s->id,
                'nama_pengisi'        => $s->nama_pengisi,
                'no_hp'               => $s->no_hp,
                'jenis_kelamin'       => $s->jenis_kelamin,
                'umur'                => $s->umur,
                'pendidikan_terakhir' => $s->pendidikan_terakhir,
                'jenis_layanan'       => $s->jenisLayanan?->nama_jenis,
                'periode'             => $s->periode ? [
                    'id'   => $s->periode->id,
                    'nama' => $s->periode->nama,
                ] : null,
                'submitted_at'        => $s->submitted_at?->toIso8601String(),
                'deleted_at'          => $s->deleted_at?->toIso8601String(),
            ]),
            'meta' => [
                'periode_id' => $periodeId,
                'total'      => $items->count(),
            ],
        ]);
    }

    /**
     * GET /api/admin/survei/responden/{id}
     *
     * Menampilkan detail satu responden survei beserta jawaban yang
     * diurutkan berdasarkan urutan pertanyaan.
     *
     * @param  string $id
     * @return JsonResponse
     */
    public function detailResponden(string $id): JsonResponse
    {
        $survei = Survei::with([
            'jenisLayanan:id,nama_jenis',
            'jawaban.pertanyaan:id,teks_pertanyaan,urutan,dipakai_untuk',
            'periode:id,nama',
        ])->findOrFail($id);

        return response()->json([
            'data' => [
                'id'                       => $survei->id,
                'nama_pengisi'             => $survei->nama_pengisi,
                'no_hp'                    => $survei->no_hp,
                'jenis_kelamin'            => $survei->jenis_kelamin,
                'umur'                     => $survei->umur,
                'pendidikan_terakhir'      => $survei->pendidikan_terakhir,
                'tanggal_menerima_layanan' => $survei->tanggal_menerima_layanan?->toDateString(),
                'pekerjaan'                => $survei->pekerjaan,
                'is_disabilitas'           => (bool) $survei->is_disabilitas,
                'jenis_disabilitas'        => $survei->jenis_disabilitas,
                'jenis_layanan'            => $survei->jenisLayanan?->nama_jenis,
                'saran'                    => $survei->saran,
                'submitted_at'             => $survei->submitted_at?->toIso8601String(),
                'jawaban'                  => $survei->jawaban->map(fn ($j) => [
                    'pertanyaan_id'   => $j->pertanyaan_id,
                    'teks_pertanyaan' => $j->pertanyaan?->teks_pertanyaan,
                    'urutan'          => $j->pertanyaan?->urutan,
                    'dipakai_untuk'   => $j->pertanyaan?->dipakai_untuk,
                    'nilai'           => $j->nilai,
                ])->sortBy('urutan')->values(),
            ],
        ]);
    }

    /**
     * DELETE /api/admin/survei/responden/{id}
     *
     * Melakukan soft delete responden beserta seluruh jawabannya melalui
     * model event, lalu mencatat aktivitas penghapusan.
     *
     * @param  Request $request
     * @param  string  $id
     * @return JsonResponse
     */
    public function hapusResponden(Request $request, string $id): JsonResponse
    {
        $survei      = Survei::findOrFail($id);
        $namaPengisi = $survei->nama_pengisi;
        $periodeId   = $survei->periode_id;

        $survei->delete();

        $this->logService->log(
            $request->user(),
            ActivityAction::SURVEI_RESPONDEN_DELETE,
            "Menghapus data responden survei (soft delete): {$namaPengisi}",
            [
                'survei_id'    => $id,
                'nama_pengisi' => $namaPengisi,
                'periode_id'   => $periodeId,
            ]
        );

        return response()->json([
            'message' => 'Responden berhasil dihapus.',
        ]);
    }

    /**
     * POST /api/admin/survei/responden/{id}/restore
     *
     * Memulihkan responden terhapus beserta seluruh jawabannya. Ditolak
     * (422) jika sudah ada responden aktif dengan kombinasi nama, no HP,
     * jenis layanan, dan periode yang sama, atau jika constraint DB menolak.
     *
     * @param  Request $request
     * @param  string  $id
     * @return JsonResponse
     */
    public function restoreResponden(Request $request, string $id): JsonResponse
    {
        $survei = Survei::onlyTrashed()->findOrFail($id);

        $duplikat = Survei::where('periode_id', $survei->periode_id)
            ->where('nama_pengisi', $survei->nama_pengisi)
            ->where('no_hp', $survei->no_hp)
            ->where('jenis_layanan_survei_id', $survei->jenis_layanan_survei_id)
            ->exists();

        if ($duplikat) {
            return response()->json([
                'message' => 'Tidak bisa restore. Sudah ada responden aktif dengan data ' .
                             '(nama + no HP + jenis layanan) yang sama untuk periode ini.',
            ], 422);
        }

        try {
            $survei->restore();
        } catch (\Illuminate\Database\QueryException $e) {
            return response()->json([
                'message' => 'Tidak bisa restore. Konflik dengan data responden lain.',
            ], 422);
        }

        $this->logService->log(
            $request->user(),
            ActivityAction::SURVEI_RESPONDEN_RESTORE,
            "Memulihkan responden survei: {$survei->nama_pengisi}",
            [
                'survei_id'    => $id,
                'nama_pengisi' => $survei->nama_pengisi,
                'periode_id'   => $survei->periode_id,
            ]
        );

        return response()->json([
            'message' => 'Responden berhasil dipulihkan.',
            'data'    => ['id' => $survei->id],
        ]);
    }

    /**
     * GET /api/admin/survei/tren
     *
     * Menampilkan tren indeks IKM, IPKP, dan IPAK untuk sejumlah periode
     * terakhir (default 4, maksimal 20).
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function tren(Request $request): JsonResponse
    {
        $limit = min(max(1, (int) $request->get('limit', 4)), 20);

        $periodes = PeriodeSurvei::orderBy('tahun', 'desc')
            ->orderBy('triwulan', 'desc')
            ->take($limit)
            ->get()
            ->reverse();

        $labels   = [];
        $dataIkm  = [];
        $dataIpkp = [];
        $dataIpak = [];

        foreach ($periodes as $p) {
            $labels[]   = "TW{$p->triwulan} {$p->tahun}";
            $dataIkm[]  = $this->service->hitungIndeks($p->id, 'IKM')['avg_skala_100'];
            $dataIpkp[] = $this->service->hitungIndeks($p->id, 'IPKP')['avg_skala_100'];
            $dataIpak[] = $this->service->hitungIndeks($p->id, 'IPAK')['avg_skala_100'];
        }

        return response()->json([
            'data' => [
                'labels'   => $labels,
                'datasets' => [
                    'ikm'  => $dataIkm,
                    'ipkp' => $dataIpkp,
                    'ipak' => $dataIpak,
                ],
            ],
        ]);
    }

    /**
     * GET /api/admin/survei/dashboard
     *
     * Menampilkan ringkasan periode aktif (jika ada), indeks aktif
     * IKM/IPKP/IPAK, serta tren empat periode terakhir.
     *
     * @return JsonResponse
     */
    public function dashboard(): JsonResponse
    {
        $periodeAktif     = PeriodeSurvei::aktifSekarang();
        $dataPeriodeAktif = null;
        $indeksAktif      = null;

        if ($periodeAktif) {
            $ringkasan = $this->service->ringkasanLengkap($periodeAktif->id);

            $totalPertanyaan = SurveiPertanyaan::where('periode_id', $periodeAktif->id)
                ->where('status', true)
                ->count();

            $dataPeriodeAktif = [
                'id'               => $periodeAktif->id,
                'nama'             => $periodeAktif->nama,
                'tanggal_mulai'    => $periodeAktif->tanggal_mulai?->toDateString(),
                'tanggal_selesai'  => $periodeAktif->tanggal_selesai?->toDateString(),
                'total_responden'  => $ringkasan['total_responden'],
                'total_pertanyaan' => $totalPertanyaan,
            ];

            $indeksAktif = [
                'ikm'  => [
                    'skor'  => $ringkasan['ikm']['avg_skala_100'],
                    'mutu'  => $ringkasan['ikm']['mutu']['huruf'] ?? '-',
                    'label' => $ringkasan['ikm']['mutu']['label'] ?? '-',
                ],
                'ipkp' => [
                    'skor'  => $ringkasan['ipkp']['avg_skala_100'],
                    'mutu'  => $ringkasan['ipkp']['mutu']['huruf'] ?? '-',
                    'label' => $ringkasan['ipkp']['mutu']['label'] ?? '-',
                ],
                'ipak' => [
                    'skor'  => $ringkasan['ipak']['avg_skala_100'],
                    'mutu'  => $ringkasan['ipak']['mutu']['huruf'] ?? '-',
                    'label' => $ringkasan['ipak']['mutu']['label'] ?? '-',
                ],
            ];
        }

        $periodeTerakhir = PeriodeSurvei::orderBy('tahun', 'desc')
            ->orderBy('triwulan', 'desc')
            ->take(4)
            ->get()
            ->reverse();

        $trenLabels = [];
        $trenIkm    = [];
        $trenIpkp   = [];
        $trenIpak   = [];

        foreach ($periodeTerakhir as $p) {
            $trenLabels[] = "TW{$p->triwulan} {$p->tahun}";
            $trenIkm[]    = $this->service->hitungIndeks($p->id, 'IKM')['avg_skala_100'];
            $trenIpkp[]   = $this->service->hitungIndeks($p->id, 'IPKP')['avg_skala_100'];
            $trenIpak[]   = $this->service->hitungIndeks($p->id, 'IPAK')['avg_skala_100'];
        }

        return response()->json([
            'data' => [
                'periode_aktif' => $dataPeriodeAktif,
                'indeks_aktif'  => $indeksAktif,
                'tren' => [
                    'labels' => $trenLabels,
                    'ikm'    => $trenIkm,
                    'ipkp'   => $trenIpkp,
                    'ipak'   => $trenIpak,
                ],
            ],
        ]);
    }
}