<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Survei\ClonePertanyaanRequest;
use App\Http\Requests\Survei\StorePertanyaanRequest;
use App\Http\Requests\Survei\UpdatePertanyaanRequest;
use App\Models\SurveiPertanyaan;
use App\Services\LogAktivitasService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Controller untuk mengelola pertanyaan survei via API admin.
 *
 * Menangani daftar, tambah, ubah, hapus, toggle status, dan clone
 * pertanyaan antar periode. Setiap aksi dicatat ke log aktivitas.
 */

class SurveiPertanyaanController extends Controller
{
    /**
     * Menyuntikkan LogAktivitasService untuk pencatatan aksi admin.
     *
     * @param  LogAktivitasService $logService
     */
    public function __construct(
        private LogAktivitasService $logService
    ) {}

    /**
     * GET /api/admin/survei/pertanyaan
     *
     * Menampilkan daftar pertanyaan, dapat difilter berdasarkan periode,
     * diurutkan berdasarkan `urutan`.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $query = SurveiPertanyaan::query();

        if ($request->filled('periode_id')) {
            $query->where('periode_id', $request->periode_id);
        }

        $items = $query->orderBy('urutan')->get();

        return response()->json(['data' => $items]);
    }

    /**
     * POST /api/admin/survei/pertanyaan
     *
     * Menyimpan pertanyaan baru dari data yang sudah divalidasi dan
     * mencatatnya ke log aktivitas.
     *
     * @param  StorePertanyaanRequest $request
     * @return JsonResponse
     */
    public function store(StorePertanyaanRequest $request): JsonResponse
    {
        $data = $request->validated();
        $pertanyaan = SurveiPertanyaan::create($data);

        $this->logService->log(
            $request->user(),
            'survei.pertanyaan.create',
            "Menambah pertanyaan baru pada periode {$pertanyaan->periode_id}",
            ['pertanyaan_id' => $pertanyaan->id, 'teks' => $pertanyaan->teks_pertanyaan]
        );

        return response()->json([
            'message' => 'Pertanyaan berhasil ditambahkan.',
            'data' => $pertanyaan,
        ], 201);
    }

    /**
     * PUT /api/admin/survei/pertanyaan/{id}
     *
     * Memperbarui pertanyaan berdasarkan ID, mencatat ke log aktivitas,
     * dan mengembalikan data terbaru.
     *
     * @param  UpdatePertanyaanRequest $request
     * @param  string                  $id
     * @return JsonResponse
     */
    public function update(UpdatePertanyaanRequest $request, string $id): JsonResponse
    {
        $pertanyaan = SurveiPertanyaan::findOrFail($id);
        $pertanyaan->update($request->validated());

        $this->logService->log(
            $request->user(),
            'survei.pertanyaan.update',
            "Memperbarui pertanyaan urutan {$pertanyaan->urutan}",
            ['pertanyaan_id' => $id, 'data' => $request->validated()]
        );

        return response()->json([
            'message' => 'Pertanyaan berhasil diperbarui.',
            'data' => $pertanyaan->fresh(),
        ]);
    }

    /**
     * DELETE /api/admin/survei/pertanyaan/{id}
     *
     * Menghapus pertanyaan. Ditolak (422) jika sudah ada jawaban terkait,
     * baik aktif maupun ter-soft-delete, karena migration memakai
     * restrictOnDelete; disarankan menonaktifkan pertanyaan agar data
     * historis tetap utuh.
     *
     * @param  Request $request
     * @param  string  $id
     * @return JsonResponse
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        try {
            DB::transaction(function () use ($id) {
                $pertanyaan = SurveiPertanyaan::whereKey($id)->lockForUpdate()->firstOrFail();

                $jawabanTotal = $pertanyaan->jawaban()->withTrashed()->count();
                if ($jawabanTotal > 0) {
                    throw new \RuntimeException(
                        "Tidak bisa dihapus. Sudah ada {$jawabanTotal} jawaban. " .
                        "Nonaktifkan saja pertanyaan ini agar data historis tetap utuh."
                    );
                }

                $pertanyaan->delete();
            });
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $teksPertanyaan = SurveiPertanyaan::withTrashed()->find($id)?->teks_pertanyaan ?? '';

        $this->logService->log(
            $request->user(),
            'survei.pertanyaan.delete',
            "Menghapus pertanyaan: " . \Illuminate\Support\Str::limit($teksPertanyaan, 50),
            ['pertanyaan_id' => $id]
        );

        return response()->json(['message' => 'Pertanyaan berhasil dihapus.']);
    }

    /**
     * PATCH /api/admin/survei/pertanyaan/{id}/toggle-status
     *
     * Membalik status aktif/nonaktif pertanyaan dan mencatatnya ke log
     * aktivitas.
     *
     * @param  Request $request
     * @param  string  $id
     * @return JsonResponse
     */
    public function toggleStatus(Request $request, string $id): JsonResponse
    {
        $pertanyaan = SurveiPertanyaan::findOrFail($id);
        $pertanyaan->update(['status' => !$pertanyaan->status]);

        $statusText = $pertanyaan->status ? 'mengaktifkan' : 'menonaktifkan';

        $this->logService->log(
            $request->user(),
            'survei.pertanyaan.toggle_status',
            "Melakukan {$statusText} pertanyaan urutan {$pertanyaan->urutan}",
            ['pertanyaan_id' => $id, 'status' => $pertanyaan->status]
        );

        return response()->json([
            'message' => $pertanyaan->status ? 'Pertanyaan diaktifkan.' : 'Pertanyaan dinonaktifkan.',
            'data' => $pertanyaan->fresh(),
        ]);
    }

    /**
     * POST /api/admin/survei/pertanyaan/clone
     *
     * Menyalin semua pertanyaan dari periode sumber ke periode target
     * dalam satu transaksi (all-or-nothing). Ditolak (422) jika periode
     * target sudah memiliki pertanyaan, periode sumber kosong, atau
     * sumber memiliki duplikat teks/urutan.
     *
     * @param  ClonePertanyaanRequest $request
     * @return JsonResponse
     */
    public function clone(ClonePertanyaanRequest $request): JsonResponse
    {
        $data = $request->validated();
        $dariId = $data['dari_periode_id'];
        $keId   = $data['ke_periode_id'];

        try {
            $created = DB::transaction(function () use ($dariId, $keId) {
                $existingCount = SurveiPertanyaan::where('periode_id', $keId)->count();
                if ($existingCount > 0) {
                    throw new \RuntimeException(
                        "Periode target sudah memiliki {$existingCount} pertanyaan. " .
                        "Hapus dulu pertanyaan yang ada, atau pilih periode kosong."
                    );
                }

                $sumber = SurveiPertanyaan::where('periode_id', $dariId)
                    ->orderBy('urutan')
                    ->get();

                if ($sumber->isEmpty()) {
                    throw new \RuntimeException(
                        "Periode sumber tidak memiliki pertanyaan untuk di-clone."
                    );
                }

                $teksSet = [];
                $urutanSet = [];
                foreach ($sumber as $p) {
                    if (in_array($p->teks_pertanyaan, $teksSet, true)) {
                        throw new \RuntimeException(
                            "Periode sumber punya duplikat teks pertanyaan: \"" . 
                            mb_substr($p->teks_pertanyaan, 0, 50) . "...\""
                        );
                    }
                    if (in_array($p->urutan, $urutanSet, true)) {
                        throw new \RuntimeException(
                            "Periode sumber punya duplikat urutan: {$p->urutan}"
                        );
                    }
                    $teksSet[] = $p->teks_pertanyaan;
                    $urutanSet[] = $p->urutan;
                }

                $count = 0;
                foreach ($sumber as $p) {
                    SurveiPertanyaan::create([
                        'periode_id' => $keId,
                        'teks_pertanyaan' => $p->teks_pertanyaan,
                        'urutan' => $p->urutan,
                        'status' => $p->status,
                        'dipakai_untuk' => $p->dipakai_untuk,
                    ]);
                    $count++;
                }

                return $count;
            });
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        $this->logService->log(
            $request->user(),
            'survei.pertanyaan.clone',
            "Menyalin {$created} pertanyaan dari periode {$dariId} ke periode {$keId}",
            [
                'dari_periode_id' => $dariId,
                'ke_periode_id' => $keId,
                'total_disalin' => $created,
            ]
        );

        return response()->json([
            'message' => "{$created} pertanyaan berhasil disalin.",
            'total_disalin' => $created,
        ]);
    }
}