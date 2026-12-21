<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Survei\StorePeriodeRequest;
use App\Http\Requests\Survei\UpdatePeriodeRequest;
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
 * Controller untuk mengelola periode survei via API admin.
 *
 * Menangani daftar, tambah, setup 4 triwulan per tahun, ubah, hapus,
 * serta aktivasi/nonaktivasi periode. Konstanta DELETED_YEAR_BASE
 * (10000-59999) dipakai sebagai marker `tahun` untuk periode yang
 * di-soft-delete agar unique constraint (tahun, triwulan) terbebas
 * tanpa bentrok dengan tahun riil (2020-2100).
 *
 * Catatan konkurensi:
 * - `setupTahun` dan `destroy` memakai `lockForUpdate` pada tabel
 *   `periode_survei` agar `nextDeletedYearMarker()` konsisten ketika
 *   ada dua admin yang menjalankan operasi serupa bersamaan.
 * - Aktivasi periode (store/update/aktifkan) membungkus perubahan
 *   status dalam transaksi + lock baris, sehingga tidak ada dua
 *   periode yang sama-sama berstatus `aktif`.
 */
class SurveiPeriodeController extends Controller
{
    private const DELETED_YEAR_BASE = 10000;

    /**
     * Menyuntikkan LogAktivitasService untuk pencatatan aksi admin.
     *
     * @param  LogAktivitasService $logService
     */
    public function __construct(
        private LogAktivitasService $logService
    ) {}

    /**
     * GET /api/admin/survei/periode
     *
     * Menampilkan seluruh periode survei diurutkan berdasarkan tahun
     * dan triwulan terbaru.
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        $items = PeriodeSurvei::orderBy('tahun', 'desc')
            ->orderBy('triwulan', 'desc')
            ->get()
            ->map(fn ($p) => $this->format($p));

        return response()->json(['data' => $items]);
    }

    /**
     * POST /api/admin/survei/periode
     *
     * Menyimpan periode baru. Jika statusnya `aktif`, periode aktif lain
     * dinonaktifkan terlebih dahulu di dalam transaksi, lalu dicatat ke
     * log aktivitas.
     *
     * @param  StorePeriodeRequest $request
     * @return JsonResponse
     */
    public function store(StorePeriodeRequest $request): JsonResponse
    {
        $data = $request->validated();

        $periode = DB::transaction(function () use ($data) {
            if ($data['status'] === 'aktif') {
                PeriodeSurvei::where('status', 'aktif')->update(['status' => 'nonaktif']);
            }
            return PeriodeSurvei::create($data);
        });

        $this->logService->log(
            $request->user(),
            ActivityAction::SURVEI_PERIODE_CREATE,
            "Membuat periode survei baru: {$periode->nama}",
            ['periode_id' => $periode->id, 'data' => $data]
        );

        return response()->json([
            'message' => 'Periode berhasil ditambahkan.',
            'data' => $this->format($periode),
        ], 201);
    }

    /**
     * POST /api/admin/survei/periode/setup-tahun
     *
     * Membuat 4 periode triwulan sekaligus untuk satu tahun.
     *
     * - Status default `nonaktif` (aktivasi via `PeriodeSurvei::aktifSekarang()`).
     * - Jika `replace_existing=true`, periode lama hanya dihapus bila tidak
     *   memiliki responden. Sebelum soft-delete, `tahun` dimutasi ke marker
     *   `DELETED_YEAR_BASE+` agar unique constraint (tahun, triwulan) terbebas.
     * - Seluruh logika berjalan di dalam transaksi dengan `lockForUpdate()`
     *   pada tabel `periode_survei`. Ini mencegah dua admin yang melakukan
     *   setup tahun berbeda secara bersamaan mendapatkan marker yang sama
     *   (yang akan memicu unique constraint violation).
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function setupTahun(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tahun'            => ['required', 'integer', 'min:2020', 'max:2100'],
            'dari_periode_id'  => ['nullable', 'exists:periode_survei,id'],
            'replace_existing' => ['sometimes', 'boolean'],
        ]);

        $tahun    = (int) $data['tahun'];
        $template = $this->resolveTemplate($data['dari_periode_id'] ?? null);

        if (empty($template)) {
            return response()->json([
                'message' => 'Template pertanyaan tidak tersedia.',
            ], 422);
        }

        // Fast-fail di luar transaksi (respons error lebih cepat untuk
        // kasus umum: sudah ada periode tanpa replace_existing).
        $existing = PeriodeSurvei::where('tahun', $tahun)->get();

        if ($existing->isNotEmpty() && !($data['replace_existing'] ?? false)) {
            return response()->json([
                'message' => "Sudah ada {$existing->count()} periode untuk tahun {$tahun}. " .
                             "Kirim replace_existing=true untuk menimpa (hanya periode dengan 0 responden).",
                'data' => $existing->map(fn ($p) => [
                    'id'        => $p->id,
                    'nama'      => $p->nama,
                    'triwulan'  => $p->triwulan,
                    'status'    => $p->status,
                ]),
            ], 422);
        }

        try {
            $created = DB::transaction(function () use ($tahun, $template, $data) {
                // Lock semua baris periode_survei (aktif + trashed) agar
                // nextDeletedYearMarker() konsisten dan tidak ada admin lain
                // yang menyisipkan baris di range marker secara bersamaan.
                PeriodeSurvei::query()->lockForUpdate()->get();
                PeriodeSurvei::onlyTrashed()
                    ->where('tahun', '>=', self::DELETED_YEAR_BASE)
                    ->lockForUpdate()
                    ->get();

                // Re-query di dalam transaksi: cegah race window antara
                // pengecekan luar dan pembuatan di dalam transaksi.
                $existing = PeriodeSurvei::where('tahun', $tahun)->get();
                $replace  = (bool) ($data['replace_existing'] ?? false);

                if ($existing->isNotEmpty() && !$replace) {
                    throw new \RuntimeException(
                        "Sudah ada {$existing->count()} periode untuk tahun {$tahun}. " .
                        "Kirim replace_existing=true untuk menimpa."
                    );
                }

                if ($existing->isNotEmpty() && $replace) {
                    foreach ($existing as $p) {
                        $hasResponden = Survei::withTrashed()
                            ->where('periode_id', $p->id)
                            ->exists();

                        if ($hasResponden) {
                            throw new \RuntimeException(
                                "Periode \"{$p->nama}\" sudah punya responden. " .
                                "Hapus responden dulu atau batalkan replace_existing."
                            );
                        }

                        $p->update(['tahun' => $this->nextDeletedYearMarker()]);

                        SurveiPertanyaan::where('periode_id', $p->id)->delete();
                        $p->delete();
                    }
                }

                $rangeTw = [
                    1 => ['01-01', '03-31'],
                    2 => ['04-01', '06-30'],
                    3 => ['07-01', '09-30'],
                    4 => ['10-01', '12-31'],
                ];

                $newPeriode = [];
                foreach ($rangeTw as $tw => [$start, $end]) {
                    $periode = PeriodeSurvei::create([
                        'nama'            => "Triwulan {$tw} {$tahun}",
                        'tahun'           => $tahun,
                        'triwulan'        => $tw,
                        'tanggal_mulai'   => "{$tahun}-{$start}",
                        'tanggal_selesai' => "{$tahun}-{$end}",
                        'status'          => 'nonaktif',
                    ]);

                    foreach ($template as $t) {
                        SurveiPertanyaan::create([
                            'periode_id'      => $periode->id,
                            'teks_pertanyaan' => $t['teks_pertanyaan'],
                            'urutan'          => $t['urutan'],
                            'status'          => true,
                            'dipakai_untuk'   => $t['dipakai_untuk'],
                        ]);
                    }

                    $newPeriode[] = $periode;
                }

                return $newPeriode;
            });
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $this->logService->log(
            $request->user(),
            ActivityAction::SURVEI_PERIODE_SETUP_TAHUN,
            "Setup tahun {$tahun}: 4 periode (TW1–TW4) dengan " . count($template) . ' pertanyaan per periode',
            [
                'tahun'                         => $tahun,
                'periode_ids'                   => array_map(fn ($p) => $p->id, $created),
                'jumlah_pertanyaan_per_periode' => count($template),
                'dari_periode_id'               => $data['dari_periode_id'] ?? null,
                'replace_existing'              => (bool) ($data['replace_existing'] ?? false),
            ]
        );

        return response()->json([
            'message' => "4 periode untuk tahun {$tahun} berhasil dibuat.",
            'data'    => array_map(fn ($p) => $this->format($p), $created),
        ], 201);
    }

    /**
     * PUT /api/admin/survei/periode/{periode}
     *
     * Memperbarui periode. Jika status diubah menjadi `aktif`, periode
     * aktif lain dinonaktifkan terlebih dahulu di dalam transaksi + lock
     * baris target, lalu dicatat ke log aktivitas.
     *
     * @param  UpdatePeriodeRequest $request
     * @param  string               $id
     * @return JsonResponse
     */
    public function update(UpdatePeriodeRequest $request, string $id): JsonResponse
    {
        $data = $request->validated();

        $periode = DB::transaction(function () use ($id, $data) {
            $periode = PeriodeSurvei::whereKey($id)->lockForUpdate()->firstOrFail();

            if ($data['status'] === 'aktif' && $periode->status !== 'aktif') {
                PeriodeSurvei::where('status', 'aktif')
                    ->where('id', '!=', $id)
                    ->update(['status' => 'nonaktif']);
            }

            $periode->update($data);

            return $periode;
        });

        $this->logService->log(
            $request->user(),
            ActivityAction::SURVEI_PERIODE_UPDATE,
            "Memperbarui periode survei: {$periode->nama}",
            ['periode_id' => $id, 'data' => $data]
        );

        return response()->json([
            'message' => 'Periode berhasil diperbarui.',
            'data' => $this->format($periode->fresh()),
        ]);
    }

    /**
     * DELETE /api/admin/survei/periode/{id}
     *
     * Menghapus periode nonaktif yang tidak memiliki responden maupun
     * pertanyaan. Sebelum soft-delete, `tahun` dimutasi ke marker
     * DELETED_YEAR_BASE+ agar unique constraint (tahun, triwulan) terbebas.
     * `lockForUpdate()` pada baris periode menjamin pengecekan relasi dan
     * pemutakhiran marker konsisten.
     *
     * @param  Request $request
     * @param  string  $id
     * @return JsonResponse
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        try {
            $namaPeriode = null;

            DB::transaction(function () use ($id, &$namaPeriode) {
                $periode = PeriodeSurvei::whereKey($id)->lockForUpdate()->firstOrFail();

                if ($periode->status === 'aktif') {
                    throw new \RuntimeException('Tidak bisa hapus periode aktif. Nonaktifkan dulu.');
                }

                $respondenTotal = Survei::withTrashed()->where('periode_id', $id)->count();
                if ($respondenTotal > 0) {
                    throw new \RuntimeException(
                        "Tidak bisa dihapus. Masih ada {$respondenTotal} responden terkait."
                    );
                }

                $totalPertanyaan = SurveiPertanyaan::where('periode_id', $id)->count();
                if ($totalPertanyaan > 0) {
                    throw new \RuntimeException(
                        "Tidak bisa dihapus. Masih ada {$totalPertanyaan} pertanyaan terkait."
                    );
                }

                $namaPeriode = $periode->nama;

                $periode->update(['tahun' => $this->nextDeletedYearMarker()]);
                $periode->delete();
            });
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $this->logService->log(
            $request->user(),
            ActivityAction::SURVEI_PERIODE_DELETE,
            "Menghapus periode survei: {$namaPeriode}",
            ['periode_id' => $id]
        );

        return response()->json(['message' => 'Periode berhasil dihapus.']);
    }

    /**
     * POST /api/admin/survei/periode/{id}/aktifkan
     *
     * Mengaktifkan periode dan menonaktifkan periode aktif lain dalam satu
     * transaksi dengan lock baris target, lalu dicatat ke log aktivitas.
     *
     * @param  Request $request
     * @param  string  $id
     * @return JsonResponse
     */
    public function aktifkan(Request $request, string $id): JsonResponse
    {
        $periode = DB::transaction(function () use ($id) {
            $periode = PeriodeSurvei::whereKey($id)->lockForUpdate()->firstOrFail();

            PeriodeSurvei::where('status', 'aktif')
                ->where('id', '!=', $id)
                ->update(['status' => 'nonaktif']);
            $periode->update(['status' => 'aktif']);

            return $periode;
        });

        $this->logService->log(
            $request->user(),
            ActivityAction::SURVEI_PERIODE_AKTIFKAN,
            "Mengaktifkan periode survei: {$periode->nama}",
            ['periode_id' => $id]
        );

        return response()->json([
            'message' => 'Periode berhasil diaktifkan.',
            'data'    => $this->format($periode->fresh()),
        ]);
    }

    /**
     * POST /api/admin/survei/periode/{id}/nonaktifkan
     *
     * Menonaktifkan periode. Ditolak (422) jika periode sudah nonaktif.
     *
     * @param  Request $request
     * @param  string  $id
     * @return JsonResponse
     */
    public function nonaktifkan(Request $request, string $id): JsonResponse
    {
        $periode = PeriodeSurvei::findOrFail($id);

        if ($periode->status === 'nonaktif') {
            return response()->json(['message' => 'Periode sudah nonaktif.'], 422);
        }

        $periode->update(['status' => 'nonaktif']);

        $this->logService->log(
            $request->user(),
            ActivityAction::SURVEI_PERIODE_NONAKTIFKAN,
            "Menonaktifkan periode survei: {$periode->nama}",
            ['periode_id' => $id]
        );

        return response()->json([
            'message' => 'Periode berhasil dinonaktifkan.',
            'data'    => $this->format($periode->fresh()),
        ]);
    }

    /**
     * POST /api/admin/survei/periode/nonaktifkan-semua
     *
     * Menonaktifkan seluruh periode aktif sekaligus dan mencatat log untuk
     * masing-masing periode. Mengembalikan jumlah periode yang diproses.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function nonaktifkanSemua(Request $request): JsonResponse
    {
        $aktifList = PeriodeSurvei::where('status', 'aktif')->get();

        if ($aktifList->isEmpty()) {
            return response()->json(['message' => 'Tidak ada periode aktif.', 'jumlah' => 0]);
        }

        DB::transaction(fn () => PeriodeSurvei::whereIn('id', $aktifList->pluck('id'))
            ->update(['status' => 'nonaktif']));

        foreach ($aktifList as $p) {
            $this->logService->log(
                $request->user(),
                ActivityAction::SURVEI_PERIODE_NONAKTIFKAN,
                "Menonaktifkan periode survei (batch): {$p->nama}",
                ['periode_id' => $p->id]
            );
        }

        return response()->json([
            'message' => $aktifList->count() . ' periode dinonaktifkan.',
            'jumlah'  => $aktifList->count(),
        ]);
    }

    /**
     * Menghasilkan marker `tahun` berikutnya untuk periode yang
     * di-soft-delete, sequential dari marker tertinggi yang sudah dipakai.
     *
     * `lockForUpdate()` dipakai agar dua transaksi yang berjalan bersamaan
     * (mis. `setupTahun` dan `destroy`) tidak memperoleh marker yang sama,
     * sehingga unique constraint (tahun, triwulan, deleted_marker) aman.
     *
     * @return int
     */
    private function nextDeletedYearMarker(): int
    {
        $maxUsed = PeriodeSurvei::onlyTrashed()
            ->where('tahun', '>=', self::DELETED_YEAR_BASE)
            ->lockForUpdate()
            ->max('tahun');

        return $maxUsed ? ((int) $maxUsed) + 1 : self::DELETED_YEAR_BASE;
    }

    /**
     * Menentukan template pertanyaan: dari periode sumber jika diberikan
     * dan memiliki pertanyaan, atau default dari SurveiService.
     *
     * @param  string|null $dariPeriodeId
     * @return array
     */
    private function resolveTemplate(?string $dariPeriodeId): array
    {
        if ($dariPeriodeId) {
            $sumber = SurveiPertanyaan::where('periode_id', $dariPeriodeId)
                ->orderBy('urutan')
                ->get(['teks_pertanyaan', 'urutan', 'dipakai_untuk', 'status']);

            if ($sumber->isNotEmpty()) {
                return $sumber->map(fn ($p) => [
                    'teks_pertanyaan' => $p->teks_pertanyaan,
                    'urutan'          => $p->urutan,
                    'dipakai_untuk'   => $p->dipakai_untuk,
                ])->toArray();
            }
        }

        return SurveiService::defaultQuestionsTemplate();
    }

    /**
     * Memformat satu PeriodeSurvei menjadi array response, termasuk
     * jumlah responden dan jumlah pertanyaan aktif.
     *
     * @param  PeriodeSurvei $p
     * @return array
     */
    private function format(PeriodeSurvei $p): array
    {
        return [
            'id'                => $p->id,
            'nama'              => $p->nama,
            'tahun'             => $p->tahun,
            'triwulan'          => $p->triwulan,
            'tanggal_mulai'     => $p->tanggal_mulai?->toDateString(),
            'tanggal_selesai'   => $p->tanggal_selesai?->toDateString(),
            'status'            => $p->status,
            'jumlah_responden'  => Survei::where('periode_id', $p->id)->count(),
            'jumlah_pertanyaan' => SurveiPertanyaan::where('periode_id', $p->id)
                ->where('status', true)->count(),
            'created_at'        => $p->created_at?->toIso8601String(),
            'updated_at'        => $p->updated_at?->toIso8601String(),
        ];
    }
}