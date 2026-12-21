<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Layanan\StoreLayananRequest;
use App\Http\Requests\Layanan\UpdateLayananRequest;
use App\Models\KategoriLayanan;
use App\Models\LayananInfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Controller untuk mengelola layanan informasi via API admin.
 *
 * Menangani daftar (termasuk arsip khusus superadmin), detail, tambah,
 * ubah, toggle status, soft delete dengan cascade, dan restore layanan.
 */
class LayananController extends Controller
{
    /**
     * GET /api/admin/layanan
     *
     * Menampilkan daftar layanan dengan filter kategori/status/pencarian
     * dan pagination. Parameter `?trashed=1` hanya boleh diakses superadmin
     * untuk melihat data terhapus.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $trashed = $request->boolean('trashed');

        if ($trashed && !$request->user()->isSuperAdmin()) {
            return response()->json([
                'message' => 'Akses ditolak. Hanya Super Admin yang boleh melihat tempat sampah.',
            ], 403);
        }

        $query = $trashed ? LayananInfo::onlyTrashed() : LayananInfo::query();

        $query->with(['kategori:id,nama_kategori'])
              ->withCount(['dokumen' => fn($q) => $trashed ? $q->withTrashed() : $q]);

        if ($request->filled('kategori_id')) {
            $query->where('kategori_layanan_id', $request->kategori_id);
        }
        if ($request->filled('status') && !$trashed) {
            $query->where('status', $request->status);
        }
        if ($request->filled('search')) {
            $q = $request->search;
            $query->where(fn($q2) => $q2->where('judul', 'like', "%{$q}%")
                                       ->orWhere('deskripsi', 'like', "%{$q}%"));
        }

        $query->orderBy($trashed ? 'deleted_at' : 'created_at', 'desc');

        $perPage   = min((int) $request->get('per_page', 15), 100);
        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => collect($paginator->items())->map(fn ($l) => [
                'id'             => $l->id,
                'judul'          => $l->judul,
                'deskripsi'      => $l->deskripsi,
                'status'         => $l->status,
                'estimasi_waktu' => $l->estimasi_waktu,
                'kategori' => $l->kategori ? [
                    'id'            => $l->kategori->id,
                    'nama_kategori' => $l->kategori->nama_kategori,
                ] : null,
                'jumlah_dokumen' => $l->dokumen_count,
                'created_at'     => $l->created_at?->toIso8601String(),
                'updated_at'     => $l->updated_at?->toIso8601String(),
                'deleted_at'     => $l->deleted_at?->toIso8601String(),
            ]),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    /**
     * POST /api/admin/layanan
     *
     * Menyimpan layanan baru dan mencatat pembuatnya (`created_by`).
     *
     * @param  StoreLayananRequest $request
     * @return JsonResponse
     */
    public function store(StoreLayananRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['created_by'] = $request->user()->id;

        $item = LayananInfo::create($data);

        return response()->json([
            'message' => 'Layanan berhasil ditambahkan.',
            'data'    => $item->load('kategori:id,nama_kategori'),
        ], 201);
    }

    /**
     * GET /api/admin/layanan/{id}
     *
     * Menampilkan detail layanan. Parameter `?trashed=1` hanya boleh
     * diakses superadmin untuk melihat data terhapus beserta dokumennya.
     *
     * @param  Request $request
     * @param  string  $id
     * @return JsonResponse
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $trashed = $request->boolean('trashed');

        if ($trashed && !$request->user()->isSuperAdmin()) {
            return response()->json([
                'message' => 'Akses ditolak. Hanya Super Admin yang boleh melihat tempat sampah.',
            ], 403);
        }

        $query = $trashed ? LayananInfo::onlyTrashed() : LayananInfo::query();

        $item = $query->with([
            'kategori:id,nama_kategori',
            'dokumen' => fn($q) => $trashed ? $q->withTrashed() : $q,
        ])->findOrFail($id);

        return response()->json(['data' => $item]);
    }

    /**
     * PUT /api/admin/layanan/{id}
     *
     * Memperbarui layanan berdasarkan ID dan mengembalikan data terbaru.
     *
     * @param  UpdateLayananRequest $request
     * @param  string               $id
     * @return JsonResponse
     */
    public function update(UpdateLayananRequest $request, string $id): JsonResponse
    {
        $item = LayananInfo::findOrFail($id);
        $item->update($request->validated());

        return response()->json([
            'message' => 'Layanan berhasil diperbarui.',
            'data'    => $item->fresh()->load('kategori:id,nama_kategori'),
        ]);
    }

    /**
     * PATCH /api/admin/layanan/{id}/toggle-status
     *
     * Membalik status layanan antara `published` dan `draft`.
     *
     * @param  string $id
     * @return JsonResponse
     */
    public function toggleStatus(string $id): JsonResponse
    {
        $item = LayananInfo::findOrFail($id);

        $item->update([
            'status' => $item->status === 'published' ? 'draft' : 'published',
        ]);

        return response()->json([
            'message' => $item->status === 'published'
                ? 'Layanan dipublikasikan.'
                : 'Layanan dijadikan draft.',
            'data' => $item->fresh(),
        ]);
    }

    /**
     * DELETE /api/admin/layanan/{id}
     *
     * Soft delete layanan dengan cascade ke dokumen via model event,
     * dibungkus transaksi agar cascade atomik tanpa partial state.
     *
     * @param  string $id
     * @return JsonResponse
     */
    public function destroy(string $id): JsonResponse
    {
        $item = LayananInfo::findOrFail($id);

        DB::transaction(function () use ($item) {
            $item->delete();
        });

        return response()->json([
            'message' => 'Layanan berhasil dihapus.',
        ]);
    }

    /**
     * POST /api/admin/layanan/{id}/restore
     *
     * Memulihkan layanan terhapus (superadmin only, defense-in-depth).
     * Ditolak jika kategori induk tidak ada/terhapus atau ada layanan
     * aktif lain dengan judul sama di kategori tersebut. Cascade restore
     * dokumen via model event, dibungkus transaksi agar atomik.
     *
     * @param  Request $request
     * @param  string  $id
     * @return JsonResponse
     */
    public function restore(Request $request, string $id): JsonResponse
    {
        if (!$request->user()->isSuperAdmin()) {
            return response()->json([
                'message' => 'Akses ditolak. Hanya Super Admin yang boleh restore layanan.',
            ], 403);
        }

        $item = LayananInfo::onlyTrashed()->findOrFail($id);

        $kategori = KategoriLayanan::withTrashed()->find($item->kategori_layanan_id);

        if (!$kategori) {
            return response()->json([
                'message' => 'Tidak bisa restore. Kategori induk sudah tidak ada.',
            ], 422);
        }

        if ($kategori->trashed()) {
            return response()->json([
                'message' => 'Tidak bisa restore. Kategori induk sudah dihapus, '
                        . 'sehingga layanan ini tidak bisa dipulihkan lagi.',
            ], 422);
        }

        $duplikat = LayananInfo::where('kategori_layanan_id', $item->kategori_layanan_id)
            ->where('judul', $item->judul)
            ->where('id', '!=', $id)
            ->exists();

        if ($duplikat) {
            return response()->json([
                'message' => "Tidak bisa restore. Sudah ada layanan aktif bernama \"{$item->judul}\" di kategori ini.",
            ], 422);
        }

        DB::transaction(function () use ($item) {
            $item->restore();
        });

        return response()->json([
            'message' => 'Layanan berhasil dipulihkan.',
        ]);
    }
}