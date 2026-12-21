<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pengaduan\StoreKategoriPengaduanRequest;
use App\Http\Requests\Pengaduan\UpdateKategoriPengaduanRequest;
use App\Models\KategoriPengaduan;
use App\Models\Pengaduan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Controller untuk mengelola kategori pengaduan via API admin.
 *
 * Menangani daftar, detail, tambah, ubah, dan soft delete kategori
 * pengaduan beserta relasi bidang dan jumlah pengaduan terkait.
 */

class KategoriPengaduanController extends Controller
{
    /**
     * GET /api/admin/kategori-pengaduan
     *
     * Menampilkan daftar kategori pengaduan dengan filter pencarian,
     * relasi bidang, dan jumlah pengaduan terkait.
     *
     * @param  Request $request
     * @return JsonResponse
     */

    public function index(Request $request): JsonResponse
    {
        $query = KategoriPengaduan::with('bidang:id,nama_bidang')
            ->withCount('pengaduan');

        if ($request->filled('search')) {
            $q = $request->search;
            $query->where('nama_kategori', 'like', "%{$q}%");
        }

        $items = $query->orderBy('urutan')
            ->orderBy('nama_kategori')
            ->get();

        return response()->json([
            'data' => $items->map(fn ($k) => [
                'id' => $k->id,
                'nama_kategori' => $k->nama_kategori,
                'urutan' => $k->urutan,
                'bidang_id' => $k->bidang_id,
                'bidang' => $k->bidang ? [
                    'id' => $k->bidang->id,
                    'nama_bidang' => $k->bidang->nama_bidang,
                ] : null,
                'jumlah_pengaduan' => $k->pengaduan_count,
                'created_at' => $k->created_at?->toIso8601String(),
                'updated_at' => $k->updated_at?->toIso8601String(),
            ]),
        ]);
    }

    /**
     * POST /api/admin/kategori-pengaduan
     *
     * Menyimpan kategori pengaduan baru; nilai `urutan` kosong akan
     * diisi otomatis oleh model hook.
     *
     * @param  StoreKategoriPengaduanRequest $request
     * @return JsonResponse
     */

    public function store(StoreKategoriPengaduanRequest $request): JsonResponse
    {
        $item = KategoriPengaduan::create($request->validated());

        return response()->json([
            'message' => 'Kategori pengaduan berhasil ditambahkan.',
            'data' => $item->load('bidang:id,nama_bidang'),
        ], 201);
    }

    /**
     * GET /api/admin/kategori-pengaduan/{id}
     *
     * Menampilkan detail kategori pengaduan beserta relasi bidang
     * dan jumlah pengaduan terkait.
     *
     * @param  string $id
     * @return JsonResponse
     */

    public function show(string $id): JsonResponse
    {
        $item = KategoriPengaduan::with('bidang:id,nama_bidang')
            ->withCount('pengaduan')
            ->findOrFail($id);

        return response()->json(['data' => $item]);
    }

    /**
     * PUT /api/admin/kategori-pengaduan/{id}
     *
     * Memperbarui kategori pengaduan. Nilai `urutan` null diabaikan
     * agar tidak melanggar constraint NOT NULL.
     *
     * @param  UpdateKategoriPengaduanRequest $request
     * @param  string                         $id
     * @return JsonResponse
     */
    
    public function update(UpdateKategoriPengaduanRequest $request, string $id): JsonResponse
    {
        $item = KategoriPengaduan::findOrFail($id);

        $data = $request->validated();

        if (array_key_exists('urutan', $data) && $data['urutan'] === null) {
            unset($data['urutan']);
        }

        $item->update($data);

        return response()->json([
            'message' => 'Kategori pengaduan berhasil diperbarui.',
            'data' => $item->fresh()->load('bidang:id,nama_bidang'),
        ]);
    }

    /**
     * DELETE /api/admin/kategori-pengaduan/{id}
     *
     * Soft delete kategori pengaduan; model hook `deleting` mengisi
     * deleted_marker secara otomatis. Ditolak (422) jika masih ada
     * pengaduan terkait, termasuk yang sudah ter-soft-delete.
     *
     * @param  string $id
     * @return JsonResponse
     */

    public function destroy(string $id): JsonResponse
    {
        $item = KategoriPengaduan::findOrFail($id);

        $jumlahPengaduan = Pengaduan::withTrashed()
            ->where('kategori_id', $id)
            ->count();

        if ($jumlahPengaduan > 0) {
            return response()->json([
                'message' => "Tidak bisa dihapus. Masih ada {$jumlahPengaduan} pengaduan terkait kategori ini.",
            ], 422);
        }

        DB::transaction(function () use ($item) {
            $item->delete();
        });

        return response()->json([
            'message' => 'Kategori pengaduan berhasil dihapus.',
        ]);
    }
}