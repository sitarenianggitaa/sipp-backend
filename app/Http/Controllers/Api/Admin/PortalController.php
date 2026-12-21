<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\StorePortalRequest;
use App\Http\Requests\Portal\UpdatePortalRequest;
use App\Models\PortalAplikasi;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Controller untuk mengelola aplikasi portal via API admin.
 *
 * Menangani daftar, detail, tambah, ubah, hapus, dan toggle status
 * aplikasi portal, termasuk unggah/hapus logo serta penanganan
 * pelanggaran unique constraint.
 */

class PortalController extends Controller
{
    /**
     * GET /api/admin/portal
     *
     * Menampilkan daftar aplikasi portal dengan filter status dan
     * pencarian nama/deskripsi, diurutkan berdasarkan `urutan`.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $query = PortalAplikasi::query();

        if ($request->has('status')) {
            $query->where('status', $request->boolean('status'));
        }

        if ($request->filled('search')) {
            $q = $request->search;
            $query->where(function ($q2) use ($q) {
                $q2->where('nama', 'like', "%{$q}%")
                   ->orWhere('deskripsi_singkat', 'like', "%{$q}%");
            });
        }

        $items = $query->orderBy('urutan')->get();

        return response()->json([
            'data' => $items->map(fn ($p) => $this->formatItem($p)),
            'meta' => ['total' => $items->count()],
        ]);
    }

    /**
     * POST /api/admin/portal
     *
     * Menyimpan aplikasi portal baru, termasuk logo jika diunggah.
     * Jika terjadi pelanggaran unique, file logo baru dibersihkan dan
     * dikembalikan response 422 yang sesuai.
     *
     * @param  StorePortalRequest $request
     * @return JsonResponse
     */
    public function store(StorePortalRequest $request): JsonResponse
    {
        $data = $request->validated();
        $newLogoPath = null;

        if ($request->hasFile('logo')) {
            $newLogoPath = $request->file('logo')->store('logos', 'public');
            $data['logo'] = $newLogoPath;
        }

        try {
            $item = PortalAplikasi::create($data);
        } catch (QueryException $e) {
            $this->cleanupFile($newLogoPath);

            if ($this->isUniqueViolation($e)) {
                return $this->uniqueViolationResponse($e);
            }
            throw $e;
        } catch (\Throwable $e) {
            $this->cleanupFile($newLogoPath);
            throw $e;
        }

        return response()->json([
            'message' => 'Aplikasi berhasil ditambahkan.',
            'data'    => $this->formatItem($item),
        ], 201);
    }

    /**
     * GET /api/admin/portal/{portal}
     *
     * Menampilkan detail satu aplikasi portal berdasarkan ID.
     *
     * @param  string $id
     * @return JsonResponse
     */
    public function show(string $id): JsonResponse
    {
        $item = PortalAplikasi::findOrFail($id);

        return response()->json(['data' => $this->formatItem($item)]);
    }

    /**
     * PUT /api/admin/portal/{portal}
     *
     * Memperbarui aplikasi portal, termasuk logo jika diunggah. Logo lama
     * dihapus hanya setelah update database berhasil; jika terjadi
     * pelanggaran unique, file logo baru dibersihkan dan dikembalikan 422.
     *
     * @param  UpdatePortalRequest $request
     * @param  string              $id
     * @return JsonResponse
     */
    public function update(UpdatePortalRequest $request, string $id): JsonResponse
    {
        $item = PortalAplikasi::findOrFail($id);
        $data = $request->validated();

        $oldLogoPath = $item->logo;
        $newLogoPath = null;

        if ($request->hasFile('logo')) {
            $newLogoPath = $request->file('logo')->store('logos', 'public');
            $data['logo'] = $newLogoPath;
        }

        try {
            $item->update($data);
        } catch (QueryException $e) {
            $this->cleanupFile($newLogoPath);

            if ($this->isUniqueViolation($e)) {
                return $this->uniqueViolationResponse($e);
            }
            throw $e;
        } catch (\Throwable $e) {
            $this->cleanupFile($newLogoPath);
            throw $e;
        }

        if ($newLogoPath && $oldLogoPath && $oldLogoPath !== $newLogoPath) {
            $this->cleanupFile($oldLogoPath);
        }

        return response()->json([
            'message' => 'Aplikasi berhasil diperbarui.',
            'data'    => $this->formatItem($item->fresh()),
        ]);
    }

    /**
     * DELETE /api/admin/portal/{portal}
     *
     * Menghapus aplikasi portal dengan mengubah nama dan urutan menjadi
     * nilai unik terlebih dahulu agar tidak bentrok dengan unique constraint,
     * lalu menghapus file logo terkait.
     *
     * @param  string $id
     * @return JsonResponse
     */
    public function destroy(string $id): JsonResponse
    {
        $item         = PortalAplikasi::findOrFail($id);
        $originalName = $item->nama;

        DB::transaction(function () use ($item, $originalName) {
            $item->update([
                'nama'   => $originalName . ' _deleted_' . uniqid(),
                'urutan' => 9_000_000 + (int) (hexdec(substr(md5($item->id), 0, 8)) % 100_000_000),
            ]);
            $item->delete();
        });

        return response()->json(['message' => 'Aplikasi berhasil dihapus.']);
    }
    
    /**
     * Menghapus file dari disk public jika path diberikan dan file ada.
     *
     * @param  string|null $path
     * @return void
     */
    private function cleanupFile(?string $path): void
    {
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * Memeriksa apakah QueryException merupakan pelanggaran unique constraint
     * (SQLSTATE 23000 atau MySQL duplicate entry 1062).
     *
     * @param  QueryException $e
     * @return bool
     */
    private function isUniqueViolation(QueryException $e): bool
    {
        return (string) $e->getCode() === '23000'
            || ($e->errorInfo[1] ?? null) === 1062;
    }

    /**
     * Membuat response 422 yang sesuai untuk pelanggaran unique constraint
     * berdasarkan field yang terdeteksi pada pesan error (`urutan`/`nama`).
     *
     * @param  QueryException $e
     * @return JsonResponse
     */
    private function uniqueViolationResponse(QueryException $e): JsonResponse
    {
        $raw = strtolower($e->getMessage());

        if (str_contains($raw, 'urutan')) {
            return response()->json([
                'message' => 'Urutan sudah digunakan aplikasi lain.',
                'errors'  => ['urutan' => ['Urutan sudah digunakan aplikasi lain.']],
            ], 422);
        }

        if (str_contains($raw, 'nama')) {
            return response()->json([
                'message' => 'Nama aplikasi sudah digunakan.',
                'errors'  => ['nama' => ['Nama aplikasi sudah digunakan.']],
            ], 422);
        }

        return response()->json([
            'message' => 'Data yang dimasukkan melanggar aturan unik.',
        ], 422);
    }

    /**
     * Memformat satu item PortalAplikasi menjadi array response, termasuk
     * URL logo dan timestamp ISO8601.
     *
     * @param  PortalAplikasi $item
     * @return array
     */
    private function formatItem(PortalAplikasi $item): array
    {
        return [
            'id'                => $item->id,
            'nama'              => $item->nama,
            'logo'              => $item->logo ? asset('storage/' . $item->logo) : null,
            'logo_path'         => $item->logo,
            'deskripsi_singkat' => $item->deskripsi_singkat,
            'url'               => $item->url,
            'urutan'            => $item->urutan,
            'status'            => $item->status,
            'created_at'        => $item->created_at?->toIso8601String(),
            'updated_at'        => $item->updated_at?->toIso8601String(),
        ];
    }

    /**
     * PATCH /api/admin/portal/{portal}/status
     *
     * Membalik status aktif/nonaktif aplikasi portal dan mengembalikan
     * data terbaru.
     *
     * @param  string $id
     * @return JsonResponse
     */
    public function toggleStatus(string $id): JsonResponse
    {
        $item = PortalAplikasi::findOrFail($id);

        $item->update(['status' => ! $item->status]);

        return response()->json([
            'message' => $item->status
                ? 'Aplikasi berhasil diaktifkan.'
                : 'Aplikasi berhasil dinonaktifkan.',
            'data'    => $this->formatItem($item->fresh()),
        ]);
    }
}