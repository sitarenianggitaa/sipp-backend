<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Bidang\StoreBidangRequest;
use App\Http\Requests\Bidang\UpdateBidangRequest;
use App\Models\Bidang;
use App\Models\KategoriPengaduan;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Controller untuk mengelola data Bidang via API admin.
 *
 * Menangani daftar, tambah, ubah, dan hapus Bidang. Penghapusan
 * memakai soft delete dan memiliki aturan khusus terkait operator,
 * admin/superadmin, serta kategori pengaduan aktif/arsip.
 */

class BidangController extends Controller
{
    /**
     * GET /api/admin/bidang
     *
     * Menampilkan daftar Bidang beserta jumlah operator dan admin.
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        $items = Bidang::withCount([
            'users as jumlah_operator' => fn($q) => $q->where('role', 'operator'),
            'users as jumlah_admin'    => fn($q) => $q->whereIn('role', ['admin', 'superadmin']),
        ])->orderBy('nama_bidang')->get();

        return response()->json([
            'data' => $items->map(fn ($b) => [
                'id' => $b->id,
                'nama_bidang' => $b->nama_bidang,
                'deskripsi' => $b->deskripsi,
                'jumlah_operator' => $b->jumlah_operator,
                'jumlah_admin' => $b->jumlah_admin,
            ]),
        ]);
    }

    /**
     * POST /api/admin/bidang
     *
     * Menyimpan Bidang baru dari data yang sudah divalidasi.
     *
     * @param  StoreBidangRequest $request
     * @return JsonResponse
     */
    public function store(StoreBidangRequest $request): JsonResponse
    {
        $bidang = Bidang::create($request->validated());

        return response()->json([
            'message' => 'Bidang berhasil ditambahkan.',
            'data' => $bidang,
        ], 201);
    }

    /**
     * PUT /api/admin/bidang/{id}
     *
     * Memperbarui Bidang berdasarkan ID dan mengembalikan data terbaru.
     *
     * @param  UpdateBidangRequest $request
     * @param  string              $id
     * @return JsonResponse
     */

    public function update(UpdateBidangRequest $request, string $id): JsonResponse
    {
        $bidang = Bidang::findOrFail($id);
        $bidang->update($request->validated());

        return response()->json([
            'message' => 'Bidang berhasil diperbarui.',
            'data' => $bidang->fresh(),
        ]);
    }

    /**
     * DELETE /api/admin/bidang/{id}
     *
     * Menghapus Bidang dengan aturan: tolak jika masih ada operator
     * atau kategori pengaduan aktif; admin/superadmin akan di-null-kan
     * bidang_id-nya; kategori arsip hanya dilaporkan sebagai catatan.
     *
     * @param  string $id
     * @return JsonResponse
     */
    
    public function destroy(string $id): JsonResponse
    {
        $arsipCount = 0;

        try {
            DB::transaction(function () use ($id, &$arsipCount) {
                $bidang = Bidang::whereKey($id)->lockForUpdate()->firstOrFail();

                $jumlahOperator = User::where('bidang_id', $id)
                    ->where('role', 'operator')
                    ->count();

                if ($jumlahOperator > 0) {
                    throw new \RuntimeException(
                        "Bidang tidak bisa dihapus. Masih ada {$jumlahOperator} operator di bidang ini."
                    );
                }

                $jumlahKategori = KategoriPengaduan::where('bidang_id', $id)->count();
                if ($jumlahKategori > 0) {
                    throw new \RuntimeException(
                        "Bidang tidak bisa dihapus. Masih ada {$jumlahKategori} kategori pengaduan aktif."
                    );
                }

                $arsipCount = KategoriPengaduan::onlyTrashed()
                    ->where('bidang_id', $id)
                    ->count();

                $originalName = $bidang->nama_bidang;

                User::where('bidang_id', $id)
                    ->whereIn('role', ['admin', 'superadmin'])
                    ->update(['bidang_id' => null]);

                $bidang->update([
                    'nama_bidang' => $originalName . ' _deleted_' . uniqid(),
                ]);
                $bidang->delete();
            });
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => $arsipCount > 0
                ? "Bidang berhasil dihapus. Catatan: {$arsipCount} kategori pengaduan arsip " .
                "di dalamnya tidak bisa dipulihkan lagi karena bidang sudah dihapus."
                : 'Bidang berhasil dihapus.',
        ]);
    }
}