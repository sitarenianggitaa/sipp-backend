<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DokumenPelayanan;
use App\Models\KategoriLayanan;
use App\Models\LayananInfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Controller untuk layanan publik (tanpa autentikasi).
 *
 * Menyediakan daftar layanan published, daftar kategori layanan beserta
 * jumlah layanan published, detail layanan published, dan unduhan dokumen
 * pelayanan dengan validasi terhadap status layanan induk.
 */
class LayananPublikController extends Controller
{
    /**
     * GET /api/public/layanan
     *
     * Menampilkan daftar layanan berstatus published dengan filter
     * kategori dan pencarian judul/deskripsi, diurutkan berdasarkan judul.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $query = LayananInfo::published()->with(['kategori:id,nama_kategori,urutan']);

        if ($request->filled('kategori_id')) {
            $query->where('kategori_layanan_id', $request->kategori_id);
        }
        if ($request->filled('search')) {
            $q = $request->search;
            $query->where(fn($q2) => $q2->where('judul', 'like', "%{$q}%")
                                       ->orWhere('deskripsi', 'like', "%{$q}%"));
        }

        $items = $query->orderBy('judul')->get();

        return response()->json([
            'data' => $items->map(fn ($l) => [
                'id' => $l->id,
                'judul' => $l->judul,
                'deskripsi' => $l->deskripsi,
                'estimasi_waktu' => $l->estimasi_waktu,
                'kategori' => $l->kategori ? [
                    'id' => $l->kategori->id,
                    'nama_kategori' => $l->kategori->nama_kategori,
                ] : null,
            ]),
        ]);
    }

    /**
     * GET /api/public/kategori-layanan
     *
     * Menampilkan daftar kategori layanan terurut beserta jumlah layanan
     * published pada masing-masing kategori.
     *
     * @return JsonResponse
     */
    public function kategori(): JsonResponse
    {
        $items = KategoriLayanan::ordered()
            ->withCount(['layananPublished as jumlah_layanan'])
            ->get();

        return response()->json([
            'data' => $items->map(fn ($k) => [
                'id' => $k->id,
                'nama_kategori' => $k->nama_kategori,
                'urutan' => $k->urutan,
                'jumlah_layanan' => $k->jumlah_layanan,
            ]),
        ]);
    }

    /**
     * GET /api/public/layanan/{id}
     *
     * Menampilkan detail layanan published beserta kategori dan daftar
     * dokumen terkait.
     *
     * @param  string $id
     * @return JsonResponse
     */
    public function show(string $id): JsonResponse
    {
        $item = LayananInfo::published()
            ->with(['kategori:id,nama_kategori', 'dokumen'])
            ->findOrFail($id);

        return response()->json([
            'data' => [
                'id' => $item->id,
                'judul' => $item->judul,
                'deskripsi' => $item->deskripsi,
                'isi' => $item->isi,
                'syarat' => $item->syarat,
                'estimasi_waktu' => $item->estimasi_waktu,
                'kategori' => $item->kategori ? [
                    'id' => $item->kategori->id,
                    'nama_kategori' => $item->kategori->nama_kategori,
                ] : null,
                'dokumen' => $item->dokumen->map(fn ($d) => [
                    'id' => $d->id,
                    'jenis' => $d->jenis,
                    'nama_file' => $d->nama_file,
                    'jumlah_unduhan' => $d->jumlah_unduhan,
                    'download_url' => url("/api/public/dokumen/{$d->id}/unduh"),
                ]),
            ],
        ]);
    }

    /**
     * GET /api/public/dokumen/{id}/unduh
     *
     * Mengunduh dokumen pelayanan dan menambah counter unduhan. Ditolak
     * (404) jika layanan induk tidak ada, sudah di-soft-delete, belum
     * published, atau file tidak ditemukan pada disk local.
     *
     * @param  string $id
     * @return StreamedResponse|JsonResponse
     */
    public function unduh(string $id): StreamedResponse|JsonResponse
    {
        $dokumen = DokumenPelayanan::with('layanan')->findOrFail($id);

        if (
            !$dokumen->layanan
            || $dokumen->layanan->trashed()
            || $dokumen->layanan->status !== 'published'
        ) {
            return response()->json(['message' => 'Dokumen tidak ditemukan.'], 404);
        }

        $disk = Storage::disk('local');

        if (!$disk->exists($dokumen->path_file)) {
            return response()->json(['message' => 'File tidak ditemukan.'], 404);
        }

        $dokumen->increment('jumlah_unduhan');

        return $disk->download(
            $dokumen->path_file,
            $dokumen->nama_file,
            ['Content-Type' => 'application/octet-stream']
        );
    }
}