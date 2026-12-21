<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pengaduan\ForwardPengaduanRequest;
use App\Models\KategoriPengaduan;
use App\Models\Pengaduan;
use App\Models\User;
use App\Services\PengaduanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Services\LogAktivitasService;

/**
 * Controller untuk mengelola pengaduan via API admin.
 *
 * Menangani daftar pengaduan dengan berbagai filter, detail, forward ke
 * operator, daftar operator per kategori, thread balasan, serta helper
 * format response.
 */

class PengaduanController extends Controller
{
    /**
     * Menyuntikkan PengaduanService dan LogAktivitasService.
     *
     * @param  PengaduanService    $service
     * @param  LogAktivitasService $logService
     */
    public function __construct(
        private PengaduanService $service,
        private LogAktivitasService $logService
    ) {}

    /**
     * GET /api/admin/pengaduan
     *
     * Menampilkan daftar pengaduan dengan filter status, kategori, bidang,
     * close_type (feedback/auto_baru/auto_konfirmasi/auto), pencarian,
     * dan rentang tanggal. Mendukung pagination.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $query = Pengaduan::with([
            'kategori:id,nama_kategori',
            'operator:id,name',
            'bidang:id,nama_bidang',
        ]);

        if ($request->filled('status'))      $query->where('status', $request->status);
        if ($request->filled('kategori_id')) $query->where('kategori_id', $request->kategori_id);
        if ($request->filled('bidang_id'))   $query->where('bidang_id', $request->bidang_id);

        if ($request->filled('close_type')) {
            $ct = $request->close_type;
            if ($ct === 'auto') {
                $query->whereIn('close_type', ['auto_baru', 'auto_konfirmasi']);
            } elseif (in_array($ct, ['feedback', 'auto_baru', 'auto_konfirmasi'], true)) {
                $query->where('close_type', $ct);
            }
        }

        if ($request->filled('search')) {
            $q = $request->search;
            $query->where(fn($q2) => $q2->where('kode_tiket', 'like', "%{$q}%")
                                       ->orWhere('isi_pengaduan', 'like', "%{$q}%"));
        }

        if ($request->filled('dari'))    $query->whereDate('created_at', '>=', $request->dari);
        if ($request->filled('sampai'))  $query->whereDate('created_at', '<=', $request->sampai);

        $perPage   = min((int) $request->get('per_page', 20), 100);
        $paginator = $query->orderBy('created_at', 'desc')->paginate($perPage);

        return response()->json([
            'data' => collect($paginator->items())->map(fn ($p) => $this->formatItem($p)),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    /**
     * GET /api/admin/pengaduan/{id}
     *
     * Menampilkan detail pengaduan beserta kategori, operator, bidang,
     * dan thread balasan.
     *
     * @param  string $id
     * @return JsonResponse
     */
    public function show(string $id): JsonResponse
    {
        $pengaduan = Pengaduan::with([
            'kategori:id,nama_kategori',
            'operator:id,name,nip',
            'bidang:id,nama_bidang',
            'balasan' => fn($q) => $q->orderBy('created_at'),
        ])->findOrFail($id);

        return response()->json([
            'data' => $this->formatDetail($pengaduan),
        ]);
    }

    /**
     * POST /api/admin/pengaduan/{id}/forward
     *
     * Meneruskan pengaduan ke operator tertentu, mencatat aktivitas,
     * dan mengembalikan data pengaduan terbaru.
     *
     * @param  ForwardPengaduanRequest $request
     * @param  string                  $id
     * @return JsonResponse
     */
    public function forward(ForwardPengaduanRequest $request, string $id): JsonResponse
    {
        $pengaduan = Pengaduan::findOrFail($id);

        try {
            $this->service->forwardPengaduan($pengaduan, $request->validated()['operator_id']);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $fresh = $pengaduan->fresh()->load(['kategori', 'operator:id,name', 'bidang']);

        $this->logService->log(
            $request->user(),
            'pengaduan.forward',
            "Forward pengaduan {$fresh->kode_tiket} ke operator {$fresh->operator?->name}",
            ['pengaduan_id' => $fresh->id, 'operator_id' => $fresh->operator_id]
        );

        return response()->json([
            'message' => 'Pengaduan berhasil diteruskan ke operator.',
            'data'    => $this->formatItem($fresh),
        ]);
    }

    /**
     * GET /api/admin/pengaduan/operator-per-kategori/{kategoriId}
     *
     * Menampilkan daftar operator aktif pada bidang yang sama dengan
     * kategori pengaduan terkait.
     *
     * @param  string $kategoriId
     * @return JsonResponse
     */
    public function operatorPerKategori(string $kategoriId): JsonResponse
    {
        $kategori = KategoriPengaduan::find($kategoriId);

        if (!$kategori) {
            return response()->json(['message' => 'Kategori tidak ditemukan.'], 404);
        }

        $operators = User::where('bidang_id', $kategori->bidang_id)
            ->where('role', 'operator')
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'nip']);

        return response()->json([
            'data' => $operators,
            'meta' => [
                'kategori'  => $kategori->nama_kategori,
                'bidang_id' => $kategori->bidang_id,
                'total'     => $operators->count(),
            ],
        ]);
    }

    /**
     * GET /api/admin/pengaduan/{id}/thread
     *
     * Menampilkan thread balasan pengaduan beserta status dan status kepuasan.
     *
     * @param  string $id
     * @return JsonResponse
     */
    public function thread(string $id): JsonResponse
    {
        $pengaduan = Pengaduan::with([
            'balasan' => fn($q) => $q->orderBy('created_at'),
        ])->findOrFail($id);

        return response()->json([
            'data' => [
                'kode_tiket'      => $pengaduan->kode_tiket,
                'status'          => $pengaduan->status,
                'status_kepuasan' => $pengaduan->status_kepuasan,

                'close_type'      => $pengaduan->close_type,
                'is_auto_closed'  => $pengaduan->is_auto_closed,

                'thread' => $pengaduan->balasan->map(fn ($b) => [
                    'id'           => $b->id,
                    'penulis_tipe' => $b->penulis_tipe,
                    'penulis_nama' => $b->penulis_nama,
                    'isi_balasan'  => $b->isi_balasan,
                    'lampiran_url' => $b->lampiran ? asset('storage/' . $b->lampiran) : null,
                    'created_at'   => $b->created_at?->toIso8601String(),
                ]),
            ],
        ]);
    }

    /**
     * Helper untuk memformat satu item pengaduan dalam response daftar.
     *
     * @param  Pengaduan $p
     * @return array
     */
    private function formatItem(Pengaduan $p): array
    {
        return [
            'id'              => $p->id,
            'kode_tiket'      => $p->kode_tiket,
            'isi_pengaduan'   => Str::limit($p->isi_pengaduan, 150),
            'status'          => $p->status,
            'status_kepuasan' => $p->status_kepuasan,

            'close_type'      => $p->close_type,
            'is_auto_closed'  => $p->is_auto_closed,

            'sudah_dilihat'   => $p->sudah_dilihat,
            'kategori' => $p->kategori ? [
                'id'            => $p->kategori->id,
                'nama_kategori' => $p->kategori->nama_kategori,
            ] : null,
            'operator' => $p->operator ? [
                'id'   => $p->operator->id,
                'name' => $p->operator->name,
            ] : null,
            'bidang' => $p->bidang ? [
                'id'          => $p->bidang->id,
                'nama_bidang' => $p->bidang->nama_bidang,
            ] : null,
            'created_at'                => $p->created_at?->toIso8601String(),
            'diteruskan_pada'           => $p->diteruskan_pada?->toIso8601String(),
            'menunggu_konfirmasi_sejak' => $p->menunggu_konfirmasi_sejak?->toIso8601String(),
            'diselesaikan_pada'         => $p->diselesaikan_pada?->toIso8601String(),
        ];
    }

    /**
     * Helper untuk memformat detail pengaduan, melengkapi format item
     * dengan isi lengkap, lampiran, alasan tidak puas, dan thread.
     *
     * @param  Pengaduan $p
     * @return array
     */
    private function formatDetail(Pengaduan $p): array
    {
        return array_merge($this->formatItem($p), [
            'isi_pengaduan'       => $p->isi_pengaduan,
            'lampiran_url'        => $p->lampiran ? asset('storage/' . $p->lampiran) : null,
            'alasan_tidak_puas'   => $p->alasan_tidak_puas,
            'kepuasan_diisi_pada' => $p->kepuasan_diisi_pada?->toIso8601String(),
            'operator' => $p->operator ? [
                'id'    => $p->operator->id,
                'name'  => $p->operator->name,
                'nip'   => $p->operator->nip,
            ] : null,
            'thread' => $p->balasan->map(fn ($b) => [
                'id'           => $b->id,
                'penulis_tipe' => $b->penulis_tipe,
                'penulis_nama' => $b->penulis_nama,
                'isi_balasan'  => $b->isi_balasan,
                'lampiran_url' => $b->lampiran ? asset('storage/' . $b->lampiran) : null,
                'created_at'   => $b->created_at?->toIso8601String(),
            ]),
        ]);
    }
}