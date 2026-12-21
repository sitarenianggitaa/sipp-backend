<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Layanan\StoreKategoriLayananRequest;
use App\Http\Requests\Layanan\UpdateKategoriLayananRequest;
use App\Models\KategoriLayanan;
use App\Models\LayananInfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Controller untuk mengelola kategori layanan via API admin.
 *
 * Menangani daftar (termasuk arsip), detail, tambah, ubah, dan soft delete
 * kategori layanan beserta rekap jumlah layanan terkait.
 */

class KategoriLayananController extends Controller
{
    /**
     * GET /api/admin/kategori-layanan
     *
     * Menampilkan daftar kategori layanan dengan filter pencarian,
     * pagination, serta opsi `?trashed=1` untuk melihat data terhapus.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    
    public function index(Request $request): JsonResponse
    {
        $trashed = $request->boolean('trashed');

        $query = $trashed
            ? KategoriLayanan::onlyTrashed()
            : KategoriLayanan::query();

        $query->withCount([
            'layanan as jumlah_layanan'          => fn($q) => $q,
            'layanan as jumlah_layanan_trashed'  => fn($q) => $q->onlyTrashed(),
        ]);

        if ($request->filled('search')) {
            $q = $request->search;
            $query->where('nama_kategori', 'like', "%{$q}%");
        }

        $query->orderBy($trashed ? 'deleted_at' : 'urutan', $trashed ? 'desc' : 'asc');

        $perPage = min((int) $request->get('per_page', 15), 100);
        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => collect($paginator->items())->map(fn ($k) => [
                'id' => $k->id,
                'nama_kategori' => $k->nama_kategori,
                'urutan' => $k->urutan,
                'jumlah_layanan' => $k->jumlah_layanan,
                'jumlah_layanan_trashed' => $k->jumlah_layanan_trashed,
                'created_at' => $k->created_at?->toIso8601String(),
                'updated_at' => $k->updated_at?->toIso8601String(),
                'deleted_at' => $k->deleted_at?->toIso8601String(),
            ]),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * POST /api/admin/kategori-layanan
     *
     * Menyimpan kategori layanan baru dari data yang sudah divalidasi.
     *
     * @param  StoreKategoriLayananRequest $request
     * @return JsonResponse
     */

    public function store(StoreKategoriLayananRequest $request): JsonResponse
    {
        $item = KategoriLayanan::create($request->validated());

        return response()->json([
            'message' => 'Kategori berhasil ditambahkan.',
            'data' => $item,
        ], 201);
    }

    /**
     * GET /api/admin/kategori-layanan/{id}
     *
     * Menampilkan detail kategori layanan; gunakan `?trashed=1` untuk
     * melihat detail kategori yang sudah di-soft-delete.
     *
     * @param  Request $request
     * @param  string  $id
     * @return JsonResponse
     */

    public function show(Request $request, string $id): JsonResponse
    {
        $trashed = $request->boolean('trashed');

        $query = $trashed
            ? KategoriLayanan::onlyTrashed()
            : KategoriLayanan::query();

        $item = $query->withCount([
            'layanan as jumlah_layanan'          => fn($q) => $q,
            'layanan as jumlah_layanan_trashed'  => fn($q) => $q->onlyTrashed(),
        ])->findOrFail($id);

        return response()->json(['data' => $item]);
    }

    /**
     * PUT /api/admin/kategori-layanan/{id}
     *
     * Memperbarui kategori layanan berdasarkan ID dan mengembalikan data terbaru.
     *
     * @param  UpdateKategoriLayananRequest $request
     * @param  string                       $id
     * @return JsonResponse
     */

    public function update(UpdateKategoriLayananRequest $request, string $id): JsonResponse
    {
        $item = KategoriLayanan::findOrFail($id);
        $item->update($request->validated());

        return response()->json([
            'message' => 'Kategori berhasil diperbarui.',
            'data' => $item->fresh(),
        ]);
    }

    /**
     * DELETE /api/admin/kategori-layanan/{id}
     *
     * Soft delete kategori layanan. Ditolak (422) jika masih ada layanan
     * aktif terkait. Nama kategori diubah dengan sufiks unik sebelum
     * dihapus untuk mencegah benturan unique constraint. Layanan arsip
     * tidak memblokir dan hanya dilaporkan sebagai catatan.
     *
     * @param  string $id
     * @return JsonResponse
     */

    public function destroy(string $id): JsonResponse
    {
        try {
            $trashedCount = 0;

            DB::transaction(function () use ($id, &$trashedCount) {
                $item = KategoriLayanan::whereKey($id)->lockForUpdate()->firstOrFail();

                $activeCount = LayananInfo::where('kategori_layanan_id', $id)->count();
                if ($activeCount > 0) {
                    throw new \RuntimeException(
                        "Kategori tidak bisa dihapus. Masih ada {$activeCount} layanan aktif. " .
                        "Arsipkan layanan terlebih dahulu."
                    );
                }

                $trashedCount = LayananInfo::onlyTrashed()
                    ->where('kategori_layanan_id', $id)
                    ->count();

                $item->delete(); // booted() set deleted_marker = UUID
            });
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => $trashedCount > 0
                ? "Kategori berhasil dihapus. Catatan: {$trashedCount} layanan arsip di dalamnya " .
                "tidak bisa dipulihkan lagi karena kategori sudah dihapus."
                : 'Kategori berhasil dihapus.',
        ]);
    }
}