<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Layanan\StoreDokumenRequest;
use App\Models\DokumenPelayanan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Controller untuk mengelola dokumen pelayanan via API admin.
 *
 * Menangani daftar dokumen aktif, unggah dokumen, dan soft delete dokumen.
 */
class DokumenController extends Controller
{
    /**
     * GET /api/admin/dokumen
     *
     * Menampilkan dokumen aktif dengan filter layanan dan jenis,
     * serta pagination.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    
    public function index(Request $request): JsonResponse
    {
        $query = DokumenPelayanan::with('layanan:id,judul');

        if ($request->filled('layanan_info_id')) {
            $query->where('layanan_info_id', $request->layanan_info_id);
        }
        if ($request->filled('jenis')) {
            $query->where('jenis', $request->jenis);
        }

        $query->orderBy('created_at', 'desc');

        $perPage   = min((int) $request->get('per_page', 15), 100);
        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => collect($paginator->items())->map(fn ($d) => [
                'id'              => $d->id,
                'layanan_info_id' => $d->layanan_info_id,
                'layanan' => $d->layanan ? [
                    'id'    => $d->layanan->id,
                    'judul' => $d->layanan->judul,
                ] : null,
                'jenis'          => $d->jenis,
                'nama_file'      => $d->nama_file,
                'jumlah_unduhan' => $d->jumlah_unduhan,
                'download_url'   => url("/api/public/dokumen/{$d->id}/unduh"),
                'created_at'     => $d->created_at?->toIso8601String(),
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
     * POST /api/admin/dokumen
     *
     * Mengunggah file dokumen dan menyimpan datanya. File dihapus
     * kembali jika penyimpanan data gagal.
     *
     * @param  StoreDokumenRequest $request
     * @return JsonResponse
     */

    public function store(StoreDokumenRequest $request): JsonResponse
    {
        $file = $request->file('file');
        $path = $file->store('dokumen', 'local');

        try {
            $item = DokumenPelayanan::create([
                'layanan_info_id' => $request->layanan_info_id,
                'jenis'           => $request->jenis,
                'nama_file'       => $file->getClientOriginalName(),
                'path_file'       => $path,
                'jumlah_unduhan'  => 0,
            ]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return response()->json([
            'message' => 'Dokumen berhasil diunggah.',
            'data' => [
                'id'             => $item->id,
                'jenis'          => $item->jenis,
                'nama_file'      => $item->nama_file,
                'jumlah_unduhan' => $item->jumlah_unduhan,
                'download_url'   => url("/api/public/dokumen/{$item->id}/unduh"),
            ],
        ], 201);
    }

    /**
     * DELETE /api/admin/dokumen/{id}
     *
     * Melakukan soft delete dokumen tanpa menghapus file fisik.
     *
     * @param  string $id
     * @return JsonResponse
     */

    public function destroy(string $id): JsonResponse
    {
        $item = DokumenPelayanan::findOrFail($id);
        $item->delete();

        return response()->json([
            'message' => 'Dokumen berhasil dihapus.',
        ]);
    }
}