<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pengaduan\BalasPengaduanRequest;
use App\Http\Requests\Pengaduan\CekStatusPengaduanRequest;
use App\Http\Requests\Pengaduan\FeedbackPengaduanRequest;
use App\Http\Requests\Pengaduan\StorePengaduanRequest;
use App\Models\KategoriPengaduan;
use App\Models\LogAktivitas;
use App\Models\Pengaduan;
use App\Services\PengaduanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Controller untuk pengaduan publik (tanpa autentikasi).
 *
 * Menyediakan kategori pengaduan, submit pengaduan anonim, cek status
 * via kode tiket, balas pengaduan, feedback kepuasan, serta stream
 * lampiran (utama maupun balasan). Pola kode tiket yang valid adalah
 * `PGD-YYYYMMDD-XXXX` (XXXX = 4 alfanumerik uppercase), sesuai
 * konstanta KODE_TIKET_REGEX, PengaduanService::generateKodeTiket(),
 * dan CekStatusPengaduanRequest. Lampiran disimpan pada disk `local`
 * (private) sehingga hanya dapat diakses melalui endpoint stream.
 */
class PengaduanPublikController extends Controller
{
    private const KODE_TIKET_REGEX = '/^PGD-\d{8}-[A-Z0-9]{4}$/';

    /**
     * Menyuntikkan PengaduanService untuk operasi bisnis pengaduan.
     *
     * @param  PengaduanService $service
     */
    public function __construct(
        private PengaduanService $service
    ) {}

    /**
     * GET /api/public/pengaduan/kategori
     *
     * Menampilkan dropdown kategori pengaduan untuk form publik, beserta
     * data bidang terkait.
     *
     * @return JsonResponse
     */
    public function kategori(): JsonResponse
    {
        $items = KategoriPengaduan::with('bidang:id,nama_bidang')
            ->orderBy('urutan')
            ->get(['id', 'nama_kategori', 'urutan', 'bidang_id']);

        return response()->json([
            'data' => $items->map(fn ($k) => [
                'id'            => $k->id,
                'nama_kategori' => $k->nama_kategori,
                'urutan'        => $k->urutan,
                'bidang'        => $k->bidang ? [
                    'id'          => $k->bidang->id,
                    'nama_bidang' => $k->bidang->nama_bidang,
                ] : null,
            ]),
        ]);
    }

    /**
     * POST /api/public/pengaduan
     *
     * Membuat pengaduan baru secara anonim. Lampiran (jika ada) disimpan
     * pada disk `local` (private) agar tidak dapat diakses langsung via
     * /storage. Mengembalikan kode tiket yang harus disimpan pengadu
     * karena tidak dapat dipulihkan jika hilang.
     *
     * @param  StorePengaduanRequest $request
     * @return JsonResponse
     */
    public function submit(StorePengaduanRequest $request): JsonResponse
    {
        $data = $request->validated();

        if ($request->hasFile('lampiran')) {
            $data['lampiran'] = $request->file('lampiran')->store('pengaduan', 'local');
        }

        $pengaduan = $this->service->createPengaduan($data);

        return response()->json([
            'message' => 'Pengaduan Anda berhasil dikirim. Simpan kode tiket ini baik-baik! ' .
                         'Kode tiket TIDAK dapat dipulihkan jika hilang.',
            'data' => [
                'kode_tiket' => $pengaduan->kode_tiket,
                'status'     => $pengaduan->status,
                'created_at' => $pengaduan->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    /**
     * GET /api/public/pengaduan/cek/{kode_tiket}
     *
     * Menampilkan status pengaduan beserta thread balasan. Format kode
     * tiket divalidasi oleh CekStatusPengaduanRequest sebelum query DB.
     * Response menyertakan `close_type` dan `is_auto_closed` agar frontend
     * dapat membedakan "Selesai" vs "Ditutup", serta flag `bisa_balas`
     * dan `bisa_feedback` untuk mengaktifkan tombol aksi.
     *
     * @param  CekStatusPengaduanRequest $request
     * @param  string                    $kode_tiket
     * @return JsonResponse
     */
    public function cekStatus(CekStatusPengaduanRequest $request, string $kode_tiket): JsonResponse
    {
        $pengaduan = Pengaduan::with([
            'kategori:id,nama_kategori',
            'bidang:id,nama_bidang',
            'balasan' => fn($q) => $q->orderBy('created_at'),
        ])->where('kode_tiket', $kode_tiket)->first();

        if (!$pengaduan) {
            return response()->json(['message' => 'Kode tiket tidak ditemukan.'], 404);
        }

        return response()->json([
            'data' => [
                'kode_tiket'        => $pengaduan->kode_tiket,
                'isi_pengaduan'     => $pengaduan->isi_pengaduan,
                'lampiran_url'      => $pengaduan->lampiran
                    ? url("/api/public/pengaduan/{$pengaduan->kode_tiket}/lampiran")
                    : null,
                'status'            => $pengaduan->status,
                'status_kepuasan'   => $pengaduan->status_kepuasan,
                'alasan_tidak_puas' => $pengaduan->alasan_tidak_puas,

                'close_type'    => $pengaduan->close_type,
                'is_auto_closed'=> $pengaduan->is_auto_closed,

                'kategori' => $pengaduan->kategori ? [
                    'id'            => $pengaduan->kategori->id,
                    'nama_kategori' => $pengaduan->kategori->nama_kategori,
                ] : null,
                'bidang' => $pengaduan->bidang ? [
                    'nama_bidang' => $pengaduan->bidang->nama_bidang,
                ] : null,

                'diteruskan_pada'           => $pengaduan->diteruskan_pada?->toIso8601String(),
                'menunggu_konfirmasi_sejak' => $pengaduan->menunggu_konfirmasi_sejak?->toIso8601String(),
                'diselesaikan_pada'         => $pengaduan->diselesaikan_pada?->toIso8601String(),
                'created_at'                => $pengaduan->created_at?->toIso8601String(),

                'bisa_balas'    => $pengaduan->status !== 'selesai' && $pengaduan->status_kepuasan === null,
                'bisa_feedback' => $pengaduan->status === 'menunggu_konfirmasi' && $pengaduan->status_kepuasan === null,

                'thread' => $pengaduan->balasan->map(fn ($b) => [
                    'id'           => $b->id,
                    'penulis_tipe' => $b->penulis_tipe,
                    'penulis_nama' => $b->penulis_nama,
                    'isi_balasan'  => $b->isi_balasan,
                    'lampiran_url' => $b->lampiran
                        ? url("/api/public/pengaduan/{$pengaduan->kode_tiket}/balasan/{$b->id}/lampiran")
                        : null,
                    'created_at'   => $b->created_at?->toIso8601String(),
                ]),
            ],
        ]);
    }

    /**
     * POST /api/public/pengaduan/{kode_tiket}/balas
     *
     * Mengirim balasan dari pengadu untuk kode tiket tertentu. Format
     * kode tiket divalidasi manual (regex) karena method ini memakai
     * BalasPengaduanRequest untuk payload, sehingga tidak bisa sekaligus
     * memakai CekStatusPengaduanRequest. Lampiran (jika ada) disimpan
     * pada disk `local` (private). Response menyertakan `lampiran_url`
     * yang konsisten dengan format pada cekStatus().
     *
     * @param  BalasPengaduanRequest $request
     * @param  string                $kode_tiket
     * @return JsonResponse
     */
    public function balas(BalasPengaduanRequest $request, string $kode_tiket): JsonResponse
    {
        if (!preg_match(self::KODE_TIKET_REGEX, $kode_tiket)) {
            return response()->json(['message' => 'Format kode tiket tidak valid.'], 422);
        }

        $pengaduan = Pengaduan::where('kode_tiket', $kode_tiket)->first();
        if (!$pengaduan) {
            return response()->json(['message' => 'Kode tiket tidak ditemukan.'], 404);
        }

        $data = $request->validated();
        if ($request->hasFile('lampiran')) {
            $data['lampiran'] = $request->file('lampiran')->store('pengaduan', 'local');
        }

        try {
            $balasan = $this->service->balasPengadu($pengaduan, $data);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Balasan terkirim.',
            'data' => [
                'id'           => $balasan->id,
                'isi_balasan'  => $balasan->isi_balasan,
                'created_at'   => $balasan->created_at?->toIso8601String(),

                'lampiran_url' => $balasan->lampiran
                    ? url("/api/public/pengaduan/{$pengaduan->kode_tiket}/balasan/{$balasan->id}/lampiran")
                    : null,
            ],
        ], 201);
    }

    /**
     * POST /api/public/pengaduan/{kode_tiket}/feedback
     *
     * Mengirim feedback kepuasan pengadu. Feedback hanya dapat dikirim
     * sekali, otomatis menutup pengaduan (status = 'selesai'), dan FE
     * disarankan redirect ke halaman survei (`next_action=fill_survey`).
     * Pencatatan log aktivitas bersifat sekunder: kegagalan log tidak
     * menggagalkan response karena perubahan status sudah commit.
     *
     * @param  FeedbackPengaduanRequest $request
     * @param  string                   $kode_tiket
     * @return JsonResponse
     */
    public function feedback(FeedbackPengaduanRequest $request, string $kode_tiket): JsonResponse
    {
        if (!preg_match(self::KODE_TIKET_REGEX, $kode_tiket)) {
            return response()->json(['message' => 'Format kode tiket tidak valid.'], 422);
        }

        $pengaduan = Pengaduan::where('kode_tiket', $kode_tiket)->first();
        if (!$pengaduan) {
            return response()->json(['message' => 'Kode tiket tidak ditemukan.'], 404);
        }

        $data = $request->validated();

        try {
            $this->service->feedbackPengadu(
                $pengaduan,
                $data['status_kepuasan'],
                $data['alasan_tidak_puas'] ?? null
            );
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $fresh = $pengaduan->fresh();

        try {
            LogAktivitas::create([
                'admin_id'    => null,
                'admin_name'  => 'Pengadu (publik)',
                'admin_role'  => 'publik',
                'action'      => 'pengaduan.feedback.create',
                'description' => "Feedback pengaduan {$fresh->kode_tiket}: '{$data['status_kepuasan']}'",
                'data' => [
                    'kode_tiket'        => $fresh->kode_tiket,
                    'pengaduan_id'      => $fresh->id,
                    'status_kepuasan'   => $data['status_kepuasan'],
                    'alasan_tidak_puas' => $data['alasan_tidak_puas'] ?? null,
                ],
            ]);
        } catch (\Throwable $e) {
            \Log::warning('Gagal mencatat log feedback pengaduan', [
                'kode_tiket' => $fresh->kode_tiket,
                'error'      => $e->getMessage(),
                'file'       => $e->getFile(),
                'line'       => $e->getLine(),
            ]);
        }

        return response()->json([
            'message' => 'Terima kasih atas feedback Anda. Pengaduan telah selesai.',
            'data' => [
                'status_kepuasan'     => $fresh->status_kepuasan,
                'alasan_tidak_puas'   => $fresh->alasan_tidak_puas,
                'kepuasan_diisi_pada' => $fresh->kepuasan_diisi_pada?->toIso8601String(),
                'status'              => $fresh->status,
                'diselesaikan_pada'   => $fresh->diselesaikan_pada?->toIso8601String(),
                'next_action'         => 'fill_survey',
            ],
        ]);
    }

    /**
     * GET /api/public/pengaduan/{kode_tiket}/lampiran
     *
     * Stream lampiran utama pengaduan. Kode tiket diperlakukan sebagai
     * kapabilitas akses; format divalidasi sebelum query DB.
     *
     * @param  string $kode_tiket
     * @return StreamedResponse|JsonResponse
     */
    public function lampiran(string $kode_tiket): StreamedResponse|JsonResponse
    {
        if (!preg_match(self::KODE_TIKET_REGEX, $kode_tiket)) {
            return response()->json(['message' => 'Format kode tiket tidak valid.'], 422);
        }

        $pengaduan = Pengaduan::where('kode_tiket', $kode_tiket)->first();
        if (!$pengaduan || !$pengaduan->lampiran) {
            return response()->json(['message' => 'Lampiran tidak ditemukan.'], 404);
        }

        return $this->streamFile($pengaduan->lampiran);
    }

    /**
     * GET /api/public/pengaduan/{kode_tiket}/balasan/{balasanId}/lampiran
     *
     * Stream lampiran milik balasan tertentu, dengan validasi bahwa
     * balasan benar-benar milik pengaduan pada kode tiket tersebut.
     *
     * @param  string $kode_tiket
     * @param  string $balasanId
     * @return StreamedResponse|JsonResponse
     */
    public function lampiranBalasan(string $kode_tiket, string $balasanId): StreamedResponse|JsonResponse
    {
        if (!preg_match(self::KODE_TIKET_REGEX, $kode_tiket)) {
            return response()->json(['message' => 'Format kode tiket tidak valid.'], 422);
        }

        $pengaduan = Pengaduan::where('kode_tiket', $kode_tiket)->first();
        if (!$pengaduan) {
            return response()->json(['message' => 'Kode tiket tidak ditemukan.'], 404);
        }

        $balasan = $pengaduan->balasan()->find($balasanId);
        if (!$balasan || !$balasan->lampiran) {
            return response()->json(['message' => 'Lampiran tidak ditemukan.'], 404);
        }

        return $this->streamFile($balasan->lampiran);
    }

    /**
     * Stream file dari disk `local` (private). Nama file asli di-hash
     * oleh disk sehingga tidak membocorkan nama asli pengguna. Mengembalikan
     * 404 jika file tidak ditemukan.
     *
     * @param  string $path
     * @return StreamedResponse|JsonResponse
     */
    private function streamFile(string $path): StreamedResponse|JsonResponse
    {
        $disk = Storage::disk('local');

        if (!$disk->exists($path)) {
            return response()->json(['message' => 'File tidak ditemukan.'], 404);
        }

        return $disk->download($path);
    }
}