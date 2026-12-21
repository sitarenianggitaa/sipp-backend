<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\LogAktivitas\DeleteLogRequest;
use App\Models\LogAktivitas;
use App\Models\LogPenghapusan;
use App\Services\LogAktivitasService;
use App\Support\ActivityAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controller untuk mengelola log aktivitas admin via API admin.
 *
 * Menangani daftar log aktif, arsip log terhapus, meta-log penghapusan,
 * daftar filter dropdown, soft delete, dan restore log.
 */

class LogAktivitasController extends Controller
{
    /**
     * Menyuntikkan LogAktivitasService untuk pemformatan dan operasi log.
     *
     * @param  LogAktivitasService $service
     */
    public function __construct(
        private LogAktivitasService $service
    ) {}

    /**
     * GET /api/admin/log-aktivitas
     *
     * Menampilkan daftar log aktif dengan filter admin_id, role, action,
     * modul (berbasis ActivityAction), search, dan rentang tanggal.
     * Diurutkan terbaru, dengan pagination default 50 (maksimal 200).
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $query = LogAktivitas::query()->with('admin:id,name');

        if ($request->filled('admin_id')) {
            $query->where('admin_id', $request->admin_id);
        }

        if ($request->filled('role')) {
            $query->where('admin_role', $request->role);
        }

        if ($request->filled('action')) {
            $query->where('action', $request->action);
        }

        if ($request->filled('modul')) {
            $modul    = $request->modul;
            $prefixes = ActivityAction::modulPrefixes()[$modul] ?? [];

            if (!empty($prefixes)) {
                $query->where(function ($q) use ($prefixes) {
                    foreach ($prefixes as $prefix) {
                        $q->orWhere('action', 'like', "{$prefix}%");
                    }
                });
            }
        }

        if ($request->filled('search')) {
            $q = $request->search;
            $query->where(function ($query) use ($q) {
                $query->where('description', 'like', "%{$q}%")
                      ->orWhere('admin_name', 'like', "%{$q}%")
                      ->orWhere('action', 'like', "%{$q}%");
            });
        }

        if ($request->filled('dari')) {
            $query->whereDate('created_at', '>=', $request->dari);
        }
        if ($request->filled('sampai')) {
            $query->whereDate('created_at', '<=', $request->sampai);
        }

        $query->orderBy('created_at', 'desc');

        $perPage = min((int) $request->get('per_page', 50), 200);
        $logs    = $query->paginate($perPage);

        return response()->json([
            'data' => collect($logs->items())->map(
                fn ($log) => $this->service->formatLog($log)
            ),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page'    => $logs->lastPage(),
                'per_page'     => $logs->perPage(),
                'total'        => $logs->total(),
            ],
        ]);
    }

    /**
     * GET /api/admin/log-aktivitas/arsip
     *
     * Menampilkan log terhapus (arsip) khusus superadmin, mendukung
     * pencarian pada description/admin_name, diurutkan berdasarkan
     * deleted_at terbaru dengan pagination 50 per halaman.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function arsip(Request $request): JsonResponse
    {
        if (!$request->user()->isSuperAdmin()) {
            return response()->json([
                'message' => 'Akses ditolak. Hanya Super Admin yang boleh melihat arsip log.',
            ], 403);
        }

        $query = LogAktivitas::onlyTrashed()->with('admin:id,name');

        if ($request->filled('search')) {
            $q = $request->search;
            $query->where(function ($query) use ($q) {
                $query->where('description', 'like', "%{$q}%")
                    ->orWhere('admin_name', 'like', "%{$q}%");
            });
        }

        $query->orderBy('deleted_at', 'desc');

        $logs = $query->paginate(50);

        return response()->json([
            'data' => collect($logs->items())->map(
                fn ($log) => $this->service->formatLog($log)
            ),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page'    => $logs->lastPage(),
                'total'        => $logs->total(),
            ],
        ]);
    }

    /**
     * GET /api/admin/log-aktivitas/meta
     *
     * Menampilkan meta-log berupa audit trail penghapusan log khusus
     * superadmin, diurutkan berdasarkan deleted_at terbaru, maksimal 200 data.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function meta(Request $request): JsonResponse
    {
        if (!$request->user()->isSuperAdmin()) {
            return response()->json([
                'message' => 'Akses ditolak. Hanya Super Admin yang boleh melihat meta-log.',
            ], 403);
        }

        $meta = LogPenghapusan::orderBy('deleted_at', 'desc')
            ->limit(200)
            ->get();

        return response()->json([
            'data' => $meta->map(fn ($m) => [
                'id'              => $m->id,
                'log_id'          => $m->log_id,
                'deleted_by'      => $m->deleted_by,
                'deleted_by_name' => $m->deleted_by_name,
                'reason'          => $m->reason,
                'deleted_at'      => $m->deleted_at?->toIso8601String(),
            ]),
        ]);
    }

    /**
     * GET /api/admin/log-aktivitas/filters
     *
     * Mengembalikan data dropdown filter: daftar admin unik, daftar action
     * unik, dan daftar modul dari ActivityAction.
     *
     * @return JsonResponse
     */
    public function filters(): JsonResponse
    {
        $admins = LogAktivitas::query()
            ->select('admin_id', 'admin_name')
            ->distinct()
            ->orderBy('admin_name')
            ->get()
            ->map(fn ($a) => [
                'id'   => $a->admin_id,
                'name' => $a->admin_name,
            ]);

        $actions = LogAktivitas::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action');

        return response()->json([
            'data' => [
                'admins'  => $admins,
                'actions' => $actions,
                'moduls'  => array_keys(ActivityAction::modulPrefixes()),
            ],
        ]);
    }

    /**
     * DELETE /api/admin/log-aktivitas/{id}
     *
     * Melakukan soft delete log khusus superadmin melalui service,
     * dengan menyertakan alasan penghapusan.
     *
     * @param  DeleteLogRequest $request
     * @param  string           $id
     * @return JsonResponse
     */
    public function destroy(DeleteLogRequest $request, string $id): JsonResponse
    {
        $log = LogAktivitas::findOrFail($id);
        $this->service->softDelete($log, $request->user(), $request->validated('reason'));

        return response()->json(['message' => 'Log berhasil dihapus.']);
    }

    /**
     * POST /api/admin/log-aktivitas/{id}/restore
     *
     * Memulihkan log terhapus dari arsip khusus superadmin melalui service.
     *
     * @param  string $id
     * @return JsonResponse
     */
    public function restore(string $id): JsonResponse
    {
        $log = LogAktivitas::onlyTrashed()->findOrFail($id);

        $this->service->restore($log);

        return response()->json([
            'message' => 'Log berhasil dipulihkan.',
        ]);
    }
}