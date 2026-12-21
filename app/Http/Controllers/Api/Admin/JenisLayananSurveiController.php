<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Survei\StoreJenisLayananRequest;
use App\Http\Requests\Survei\UpdateJenisLayananRequest;
use App\Models\JenisLayananSurvei;
use App\Models\Survei;
use App\Services\LogAktivitasService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Controller untuk mengelola jenis layanan survei via API admin.
 *
 * Menangani daftar, tambah, ubah, toggle status, dan soft delete
 * jenis layanan survei, serta mencatat setiap aksi ke log aktivitas.
 */

class JenisLayananSurveiController extends Controller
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
     * GET /api/admin/survei/jenis-layanan
     *
     * Menampilkan seluruh jenis layanan beserta jumlah pemakaiannya
     * pada data survei, diurutkan berdasarkan `urutan` lalu `nama_jenis`.
     *
     * @return JsonResponse
     */

    public function index(): JsonResponse
    {
        $surveiCounts = Survei::select('jenis_layanan_survei_id', DB::raw('COUNT(*) as total'))
            ->groupBy('jenis_layanan_survei_id')
            ->pluck('total', 'jenis_layanan_survei_id');

        $items = JenisLayananSurvei::orderBy('urutan')
            ->orderBy('nama_jenis')
            ->get()
            ->map(fn ($j) => [
                'id' => $j->id,
                'nama_jenis' => $j->nama_jenis,
                'urutan' => $j->urutan,
                'status' => $j->status,
                'jumlah_pemakaian' => (int) ($surveiCounts[$j->id] ?? 0),
            ]);

        return response()->json(['data' => $items]);
    }

    /**
     * POST /api/admin/survei/jenis-layanan
     *
     * Menyimpan jenis layanan baru; nilai `urutan` yang kosong akan
     * diisi otomatis oleh model hook, lalu dicatat ke log aktivitas.
     *
     * @param  StoreJenisLayananRequest $request
     * @return JsonResponse
     */

    public function store(StoreJenisLayananRequest $request): JsonResponse
    {
        $j = JenisLayananSurvei::create($request->validated());

        $this->logService->log(
            $request->user(),
            'survei.jenis_layanan.create',
            "Menambahkan jenis layanan baru: {$j->nama_jenis}",
            ['jenis_layanan_id' => $j->id]
        );

        return response()->json([
            'message' => 'Jenis layanan ditambahkan.',
            'data' => $j,
        ], 201);
    }

    /**
     * PUT /api/admin/survei/jenis-layanan/{id}
     *
     * Memperbarui jenis layanan. Nilai `urutan` null diabaikan agar
     * tidak melanggar constraint NOT NULL, lalu dicatat ke log aktivitas.
     *
     * @param  UpdateJenisLayananRequest $request
     * @param  string                    $id
     * @return JsonResponse
     */

    public function update(UpdateJenisLayananRequest $request, string $id): JsonResponse
    {
        $j = JenisLayananSurvei::findOrFail($id);
        $oldName = $j->nama_jenis;

        $data = $request->validated();

        if (array_key_exists('urutan', $data) && $data['urutan'] === null) {
            unset($data['urutan']);
        }

        $j->update($data);

        $this->logService->log(
            $request->user(),
            'survei.jenis_layanan.update',
            "Memperbarui jenis layanan dari '{$oldName}' menjadi '{$j->nama_jenis}'",
            ['jenis_layanan_id' => $id, 'data_baru' => $data]
        );

        return response()->json([
            'message' => 'Jenis layanan diperbarui.',
            'data' => $j->fresh(),
        ]);
    }

    /**
     * PATCH /api/admin/survei/jenis-layanan/{id}/toggle-status
     *
     * Membalik status aktif/nonaktif jenis layanan dan mencatatnya
     * ke log aktivitas.
     *
     * @param  Request $request
     * @param  string  $id
     * @return JsonResponse
     */

    public function toggleStatus(Request $request, string $id): JsonResponse
    {
        $j = JenisLayananSurvei::findOrFail($id);
        $j->update(['status' => !$j->status]);

        $statusText = $j->status ? 'mengaktifkan' : 'menonaktifkan';

        $this->logService->log(
            $request->user(),
            'survei.jenis_layanan.toggle_status',
            "Melakukan {$statusText} jenis layanan: {$j->nama_jenis}",
            ['jenis_layanan_id' => $id, 'status' => $j->status]
        );

        return response()->json([
            'message' => $j->status ? 'Jenis layanan diaktifkan.' : 'Jenis layanan dinonaktifkan.',
            'data' => $j->fresh(),
        ]);
    }

    /**
     * DELETE /api/admin/survei/jenis-layanan/{id}
     *
     * Soft delete jenis layanan; model hook `deleting` mengisi
     * deleted_marker secara otomatis. Ditolak (422) jika jenis layanan
     * masih dipakai survei, baik aktif maupun ter-soft-delete.
     *
     * @param  Request $request
     * @param  string  $id
     * @return JsonResponse
     */

    public function destroy(Request $request, string $id): JsonResponse
    {
        $j = JenisLayananSurvei::findOrFail($id);

        $dipakaiAktif   = Survei::where('jenis_layanan_survei_id', $id)->count();
        $dipakaiTrashed = Survei::onlyTrashed()->where('jenis_layanan_survei_id', $id)->count();
        $totalDipakai   = $dipakaiAktif + $dipakaiTrashed;

        if ($totalDipakai > 0) {
            $detail = $dipakaiTrashed > 0
                ? " ({$dipakaiAktif} aktif + {$dipakaiTrashed} di tempat sampah)"
                : '';

            return response()->json([
                'message' => "Tidak bisa dihapus. Sudah dipakai {$totalDipakai} responden{$detail}. " .
                            'Nonaktifkan saja jenis layanan ini.',
            ], 422);
        }

        $originalName = $j->nama_jenis;

        DB::transaction(function () use ($j) {
            $j->delete();
        });

        $this->logService->log(
            $request->user(),
            'survei.jenis_layanan.delete',
            "Menghapus jenis layanan: {$originalName}",
            ['jenis_layanan_id' => $id]
        );

        return response()->json(['message' => 'Jenis layanan dihapus.']);
    }
}