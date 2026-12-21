<?php

namespace App\Http\Controllers\Api\Operator;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pengaduan\BalasPengaduanRequest;
use App\Http\Requests\Pengaduan\UbahStatusPengaduanRequest;
use App\Models\Pengaduan;
use App\Services\PengaduanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Controller untuk pengelolaan pengaduan oleh operator via API operator.
 *
 * Menangani daftar pengaduan milik operator yang sedang login, detail,
 * menandai sudah dibaca, balas pengaduan, ubah status, serta helper
 * format response.
 */

class PengaduanOperatorController extends Controller
{
    /**
     * Menyuntikkan PengaduanService untuk operasi bisnis pengaduan.
     *
     * @param  PengaduanService $service
     */
    public function __construct(
        private PengaduanService $service
    ) {}

    /**
     * GET /api/operator/pengaduan
     *
     * Menampilkan daftar pengaduan yang ditugaskan ke operator yang login,
     * dengan filter status, `belum_dilihat`, dan pencarian. Diurutkan
     * berdasarkan prioritas status lalu `created_at` terbaru, dengan
     * pagination.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $operator = $request->user();

        $query = Pengaduan::where('operator_id', $operator->id)
            ->with([
                'kategori:id,nama_kategori',
                'operator:id,name',
                'bidang:id,nama_bidang',
            ])
            ->withCount([
                'balasan as operator_balasan_count' => fn($q) => $q->where('penulis_tipe', 'operator'),
            ]);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('belum_dilihat') && $request->boolean('belum_dilihat')) {
            $query->where('sudah_dilihat', false);
        }
        if ($request->filled('search')) {
            $q = $request->search;
            $query->where(fn($q2) => $q2->where('kode_tiket', 'like', "%{$q}%")
                                       ->orWhere('isi_pengaduan', 'like', "%{$q}%"));
        }

        $query->orderByRaw("FIELD(status, 'baru_diteruskan', 'diproses', 'menunggu_konfirmasi', 'selesai')")
              ->orderBy('created_at', 'desc');

        $perPage   = min((int) $request->get('per_page', 20), 100);
        $paginator = $query->paginate($perPage);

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
     * GET /api/operator/pengaduan/{id}
     *
     * Menampilkan detail pengaduan milik operator dan menandainya sebagai
     * sudah dilihat.
     *
     * @param  Request $request
     * @param  string  $id
     * @return JsonResponse
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $operator = $request->user();

        $pengaduan = Pengaduan::where('operator_id', $operator->id)
            ->with([
                'kategori:id,nama_kategori',
                'operator:id,name,nip',
                'bidang:id,nama_bidang',
                'balasan' => fn($q) => $q->orderBy('created_at'),
            ])
            ->findOrFail($id);

        $this->service->tandaiSudahDilihat($pengaduan);

        return response()->json([
            'data' => $this->formatDetail($pengaduan),
        ]);
    }

    /**
     * PATCH /api/operator/pengaduan/{id}/baca
     *
     * Menandai pengaduan sebagai sudah dilihat dan mengembalikan detail
     * terbaru.
     *
     * @param  Request $request
     * @param  string  $id
     * @return JsonResponse
     */
    public function baca(Request $request, string $id): JsonResponse
    {
        $operator = $request->user();

        $pengaduan = Pengaduan::where('operator_id', $operator->id)
            ->with([
                'kategori:id,nama_kategori',
                'operator:id,name,nip',
                'bidang:id,nama_bidang',
                'balasan' => fn($q) => $q->orderBy('created_at'),
            ])
            ->findOrFail($id);

        $this->service->tandaiSudahDilihat($pengaduan);

        return response()->json([
            'message' => 'Pengaduan ditandai sudah dilihat.',
            'data'    => $this->formatDetail($pengaduan->fresh()),
        ]);
    }

    /**
     * POST /api/operator/pengaduan/{id}/balas
     *
     * Mengirim balasan operator untuk pengaduan tertentu, termasuk lampiran
     * opsional. Ditolak (422) jika service melempar RuntimeException
     * (mis. aturan bisnis balasan tidak terpenuhi).
     *
     * @param  BalasPengaduanRequest $request
     * @param  string                $id
     * @return JsonResponse
     */
    public function balas(BalasPengaduanRequest $request, string $id): JsonResponse
    {
        $operator  = $request->user();
        $pengaduan = Pengaduan::where('operator_id', $operator->id)->findOrFail($id);

        $data = $request->validated();
        if ($request->hasFile('lampiran')) {
            $data['lampiran'] = $request->file('lampiran')->store('pengaduan', 'local');
        }

        try {
            $balasan = $this->service->balasOperator($pengaduan, $operator, $data);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Balasan terkirim.',
            'data' => [
                'id'               => $balasan->id,
                'isi_balasan'      => $balasan->isi_balasan,
                'created_at'       => $balasan->created_at?->toIso8601String(),
                'pengaduan_status' => $pengaduan->fresh()->status,
            ],
        ], 201);
    }

    /**
     * PATCH /api/operator/pengaduan/{id}/status
     *
     * Mengubah status pengaduan milik operator melalui service dan
     * mengembalikan status terbaru beserta atribut terkait. Ditolak (422)
     * jika service melempar RuntimeException (transisi status tidak valid).
     *
     * @param  UbahStatusPengaduanRequest $request
     * @param  string                     $id
     * @return JsonResponse
     */
    public function ubahStatus(UbahStatusPengaduanRequest $request, string $id): JsonResponse
    {
        $operator  = $request->user();
        $pengaduan = Pengaduan::where('operator_id', $operator->id)->findOrFail($id);

        try {
            $this->service->ubahStatus(
                $pengaduan,
                $operator,
                $request->validated()['status']
            );
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $fresh = $pengaduan->fresh();

        return response()->json([
            'message' => 'Status pengaduan berhasil diubah.',
            'data' => [
                'id'                        => $fresh->id,
                'status'                    => $fresh->status,
                'close_type'                => $fresh->close_type,
                'menunggu_konfirmasi_sejak' => $fresh->menunggu_konfirmasi_sejak?->toIso8601String(),
                'diselesaikan_pada'         => $fresh->diselesaikan_pada?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Memformat satu item pengaduan untuk response daftar, menandai
     * `bisa_selesai` bila operator sudah pernah membalas.
     *
     * @param  Pengaduan $p
     * @return array
     */
    private function formatItem(Pengaduan $p): array
    {
        $sudahBalas = ($p->operator_balasan_count ?? 0) > 0;

        return [
            'id'              => $p->id,
            'kode_tiket'      => $p->kode_tiket,
            'isi_pengaduan'   => Str::limit($p->isi_pengaduan, 150),
            'status'          => $p->status,
            'status_kepuasan' => $p->status_kepuasan,

            'close_type'      => $p->close_type,
            'is_auto_closed'  => $p->is_auto_closed,

            'kepuasan_diisi_pada' => $p->kepuasan_diisi_pada?->toIso8601String(),
            'sudah_dilihat'   => $p->sudah_dilihat,
            'bisa_selesai'    => $sudahBalas,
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
     * Memformat detail pengaduan, melengkapi format item dengan isi
     * lengkap, lampiran, alasan tidak puas, dan thread balasan.
     *
     * @param  Pengaduan $p
     * @return array
     */
    private function formatDetail(Pengaduan $p): array
    {
        $sudahBalas = $p->balasan->where('penulis_tipe', 'operator')->isNotEmpty();

        return array_merge($this->formatItem($p), [
            'isi_pengaduan'     => $p->isi_pengaduan,
            'lampiran_url'      => $p->lampiran
                ? url("/api/public/pengaduan/{$p->kode_tiket}/lampiran")
                : null,
            'alasan_tidak_puas' => $p->alasan_tidak_puas,
            'bisa_selesai'      => $sudahBalas,
            'operator' => $p->operator ? [
                'id'   => $p->operator->id,
                'name' => $p->operator->name,
                'nip'  => $p->operator->nip,
            ] : null,
            'thread' => $p->balasan->map(fn ($b) => [
                'id'           => $b->id,
                'penulis_tipe' => $b->penulis_tipe,
                'penulis_nama' => $b->penulis_nama,
                'isi_balasan'  => $b->isi_balasan,
                'lampiran_url' => $b->lampiran
                    ? url("/api/public/pengaduan/{$p->kode_tiket}/balasan/{$b->id}/lampiran")
                    : null,
                'created_at'   => $b->created_at?->toIso8601String(),
            ]),
        ]);
    }
}