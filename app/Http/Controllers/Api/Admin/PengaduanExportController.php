<?php

namespace App\Http\Controllers\Api\Admin;

use App\Exports\PengaduanExport;
use App\Http\Controllers\Controller;
use App\Models\Pengaturan;
use App\Services\LogAktivitasService;
use App\Services\PengaduanService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Controller untuk export laporan pengaduan via API admin.
 *
 * Menangani preview data, export Excel, export PDF, serta helper filter,
 * formatting, dan konversi aset gambar ke base64 untuk keperluan PDF.
 */

class PengaduanExportController extends Controller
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
     * GET /api/admin/pengaduan/export/preview
     *
     * Menampilkan ringkasan data pengaduan berdasarkan filter: total,
     * jumlah per status, jumlah per bidang, judul, dan subjudul laporan.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function preview(Request $request): JsonResponse
    {
        $filters = $this->resolveFilters($request);
        $base    = $this->service->buildExportQuery($filters);

        $total = (clone $base)->count();

        $perStatus = (clone $base)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($v) => (int) $v);

        $perBidang = (clone $base)
            ->selectRaw('bidang_id, COUNT(*) as total')
            ->groupBy('bidang_id')
            ->with('bidang:id,nama_bidang')
            ->get()
            ->map(fn ($r) => [
                'bidang_id'   => $r->bidang_id,
                'nama_bidang' => $r->bidang?->nama_bidang ?? '-',
                'total'       => (int) $r->total,
            ]);

        return response()->json([
            'data' => [
                'filters'     => $filters,
                'judul'       => $this->buildJudul($filters),
                'subjudul'    => $this->buildSubjudul($filters),
                'total'       => $total,
                'per_status'  => $perStatus,
                'per_bidang'  => $perBidang,
                'bisa_export' => $total > 0,
            ],
        ]);
    }

    /**
     * GET /api/admin/pengaduan/export/excel
     *
     * Mengunduh laporan pengaduan dalam format Excel berdasarkan filter.
     * Ditolak (422) jika tidak ada data, dan dicatat ke log aktivitas.
     *
     * @param  Request $request
     * @return mixed
     */
    public function excel(Request $request)
    {
        $filters = $this->resolveFilters($request);
        $rows    = $this->buildRows($filters);

        if ($rows->isEmpty()) {
            return response()->json([
                'message' => 'Belum ada data pengaduan untuk filter yang dipilih.',
            ], 422);
        }

        $judul    = $this->buildJudul($filters);
        $subjudul = $this->buildSubjudul($filters);

        $this->logService->log(
            $request->user(),
            'pengaduan.export.excel',
            "Export Excel laporan pengaduan ({$rows->count()} baris)",
            ['filters' => $filters, 'total' => $rows->count()]
        );

        $filename = $this->buildFilename($filters, 'xlsx');

        return Excel::download(
            new PengaduanExport($rows->toArray(), $judul, $subjudul, $filename),
            $filename
        );
    }

    /**
     * GET /api/admin/pengaduan/export/pdf
     *
     * Mengunduh laporan pengaduan dalam format PDF (folio landscape).
     * Menyiapkan identitas kepala badan dan aset gambar (kop surat, logo,
     * watermark) sebagai base64, mencatat ke log aktivitas, dan mengembalikan
     * error 500 dengan detail jika terjadi kegagalan saat generate PDF.
     *
     * @param  Request $request
     * @return mixed
     */
    public function pdf(Request $request)
    {
        set_time_limit(300);
        ini_set('memory_limit', '512M');

        $filters = $this->resolveFilters($request);
        $rows    = $this->buildRows($filters);

        if ($rows->isEmpty()) {
            return response()->json([
                'message' => 'Belum ada data pengaduan untuk filter yang dipilih.',
            ], 422);
        }

        try {
            $kepalaBadan = [
                'nama'    => Pengaturan::getValue('kepala_badan_nama',    '......................................'),
                'nip'     => Pengaturan::getValue('kepala_badan_nip',     '......................................'),
                'jabatan' => Pengaturan::getValue(
                    'kepala_badan_jabatan',
                    'Kepala Badan Kepegawaian dan Pengembangan Sumber Daya Manusia Kabupaten Buleleng'
                ),
                'pangkat' => Pengaturan::getValue('kepala_badan_pangkat', 'Pembina Utama Muda (IV/c)'),
            ];

            $kopSurat      = $this->imageToBase64(Pengaturan::getValue('kop_surat_url'))
                ?? $this->fileToBase64(public_path('images/kop-surat.jpg'));
            $logoBkpsdm    = $this->imageToBase64(Pengaturan::getValue('logo_bkpsdm_url'));
            $logoBsre      = $this->imageToBase64(Pengaturan::getValue('logo_bsre_url'));
            $logoBsrePudar = $this->fadedImageToBase64(Pengaturan::getValue('logo_bsre_url'), 50);

            $pdf = Pdf::loadView('pdf.laporan-pengaduan', [
                'judul'           => $this->buildJudul($filters),
                'subjudul'        => $this->buildSubjudul($filters),
                'rows'            => $rows,
                'kepala_badan'    => $kepalaBadan,
                'kop_surat'       => $kopSurat,
                'logo_bkpsdm'     => $logoBkpsdm,
                'logo_bsre'       => $logoBsre,
                'logo_bsre_pudar' => $logoBsrePudar,
                'tanggal'         => now()->locale('id')->translatedFormat('d F Y'),
                'dicetak_pada'    => now()->locale('id')->translatedFormat('d F Y, H:i') . ' WITA',
            ])
                ->setPaper('folio', 'landscape');

            $this->logService->log(
                $request->user(),
                'pengaduan.export.pdf',
                "Export PDF laporan pengaduan ({$rows->count()} baris)",
                ['filters' => $filters, 'total' => $rows->count()]
            );

            $filename = $this->buildFilename($filters, 'pdf');

            return $pdf->download($filename);

        } catch (\Throwable $e) {
            \Log::error('PDF export pengaduan error', [
                'filters' => $filters,
                'error'   => $e->getMessage(),
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
            ]);

            $payload = ['message' => 'Gagal membuat PDF. Silakan coba lagi atau hubungi admin.'];
            if (config('app.debug')) {
                $payload += [
                    'error_type' => get_class($e),
                    'file'       => basename($e->getFile()),
                    'line'       => $e->getLine(),
                ];
            }

            return response()->json($payload, 500);
        }
    }

    /**
     * Mengonversi path relatif di storage/app/public menjadi data URI base64.
     * Mengembalikan null jika path kosong atau file tidak ada.
     *
     * @param  string|null $relativePath
     * @return string|null
     */
    private function imageToBase64(?string $relativePath): ?string
    {
        if (empty($relativePath)) return null;
        $full = storage_path('app/public/' . ltrim($relativePath, '/'));
        return $this->fileToBase64($full);
    }

    /**
     * Mengonversi file absolut menjadi data URI base64 dengan MIME yang sesuai
     * ekstensi. Mengembalikan null jika file tidak ada atau tidak terbaca.
     *
     * @param  string|null $fullPath
     * @return string|null
     */
    private function fileToBase64(?string $fullPath): ?string
    {
        if (empty($fullPath) || !is_file($fullPath)) return null;
        $content = @file_get_contents($fullPath);
        if ($content === false) return null;

        $ext  = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp'        => 'image/webp',
            'gif'         => 'image/gif',
            default       => 'image/png',
        };

        return 'data:' . $mime . ';base64,' . base64_encode($content);
    }

    /**
     * Membuat base64 PNG pudar (dicampur putih) dari logo untuk watermark TTE.
     * Gambar diperkecil (maks 500px) dan hasil base64 dibatasi ~300 KB agar
     * tidak dibuang oleh DomPDF. Mengembalikan null jika GD tidak aktif,
     * file tidak ada, atau hasil masih terlalu besar.
     *
     * @param  string|null $relativePath
     * @param  int         $opacity
     * @param  int         $maxSize
     * @return string|null
     */
    private function fadedImageToBase64(?string $relativePath, int $opacity = 25, int $maxSize = 500): ?string
    {
        if (empty($relativePath)) return null;

        if (!function_exists('imagecreatetruecolor')) {
            \Log::warning('Watermark BSrE: ekstensi GD tidak aktif');
            return null;
        }

        $full = storage_path('app/public/' . ltrim($relativePath, '/'));
        if (!is_file($full)) {
            \Log::warning('Watermark BSrE: file tidak ada', ['path' => $full]);
            return null;
        }

        $src = @imagecreatefromstring((string) @file_get_contents($full));
        if (!$src) {
            \Log::warning('Watermark BSrE: format gambar tidak terbaca GD', ['path' => $full]);
            return null;
        }

        $w0 = imagesx($src);
        $h0 = imagesy($src);

        $scale = min(1, $maxSize / max($w0, $h0));
        $w = max(1, (int) round($w0 * $scale));
        $h = max(1, (int) round($h0 * $scale));

        $flat  = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($flat, 255, 255, 255);
        imagefill($flat, 0, 0, $white);
        imagecopyresampled($flat, $src, 0, 0, 0, 0, $w, $h, $w0, $h0);

        $out    = imagecreatetruecolor($w, $h);
        $white2 = imagecolorallocate($out, 255, 255, 255);
        imagefill($out, 0, 0, $white2);
        imagecopymerge($out, $flat, 0, 0, 0, 0, $w, $h, $opacity);

        ob_start();
        imagepng($out, null, 9);
        $png = ob_get_clean();

        imagedestroy($src);
        imagedestroy($flat);
        imagedestroy($out);

        $b64 = base64_encode($png);
        if (strlen($b64) > 300 * 1024) {
            \Log::warning('Watermark BSrE: masih terlalu besar, dilewati', ['kb' => (int) (strlen($b64) / 1024)]);
            return null;
        }

        return 'data:image/png;base64,' . $b64;
    }

    /**
     * Mengurai filter dari request: tahun, bulan, rentang tanggal, dan bidang.
     * Jika tidak ada rentang maupun tahun, default ke tahun berjalan.
     *
     * @param  Request $request
     * @return array
     */
        private function resolveFilters(Request $request): array
    {
        $tahun     = $request->filled('tahun') ? (int) $request->tahun : null;
        $bulan     = $request->filled('bulan') ? (int) $request->bulan : null;
        $dari      = $request->filled('dari') ? $request->dari : null;
        $sampai    = $request->filled('sampai') ? $request->sampai : null;
        $bidangId  = $request->filled('bidang_id') ? $request->bidang_id : null;
        $closeType = $request->filled('close_type') ? $request->close_type : null;

        if (!$dari && !$sampai && !$tahun) {
            $tahun = (int) now()->year;
        }

        // Whitelist: tolak nilai tidak dikenal agar tidak bocor ke query.
        if (!in_array($closeType, ['feedback', 'auto_baru', 'auto_konfirmasi', 'auto'], true)) {
            $closeType = null;
        }

        return [
            'tahun'      => $tahun,
            'bulan'      => $bulan,
            'dari'       => $dari,
            'sampai'     => $sampai,
            'bidangId'   => $bidangId,
            'close_type' => $closeType,
        ];
    }

    /**
     * Mengambil data pengaduan sesuai filter beserta relasi yang dibutuhkan,
     * lalu memetakannya ke baris siap-export melalui service.
     *
     * @param  array $filters
     * @return \Illuminate\Support\Collection
     */
    private function buildRows(array $filters): \Illuminate\Support\Collection
    {
        $query = $this->service->buildExportQuery($filters);

        $items = $query->with([
            'kategori:id,nama_kategori',
            'bidang:id,nama_bidang',
            'balasan' => fn ($q) => $q->where('penulis_tipe', 'operator')
                                       ->orderBy('created_at'),
        ])->orderBy('created_at')->get();

        return $items->map(fn ($p, $i) => $this->service->formatExportRow($p, $i + 1));
    }

    /**
     * Menyusun judul laporan berdasarkan filter (menyertakan tahun jika ada).
     *
     * @param  array $filters
     * @return string
     */
    private function buildJudul(array $filters): string
    {
        $tahun   = $filters['tahun'] ?? null;
        $periode = $tahun ? " TAHUN {$tahun}" : '';

        return "LAPORAN PENGADUAN MELALUI SIPP BKPSDM{$periode}";
    }

    /**
     * Menyusun subjudul laporan berdasarkan filter: rentang tanggal,
     * bulan/tahun, dan nama bidang, atau "Semua Data" jika kosong.
     *
     * @param  array $filters
     * @return string
     */
        private function buildSubjudul(array $filters): string
    {
        $parts = [];

        if ($filters['dari'] || $filters['sampai']) {
            $dari   = $filters['dari']   ? \Carbon\Carbon::parse($filters['dari'])->format('d/m/Y')   : '...';
            $sampai = $filters['sampai'] ? \Carbon\Carbon::parse($filters['sampai'])->format('d/m/Y') : '...';
            $parts[] = "Rentang: {$dari} s.d. {$sampai}";
        } elseif ($filters['tahun'] && $filters['bulan']) {
            $label = \Carbon\Carbon::create($filters['tahun'], $filters['bulan'], 1)
                ->locale('id')->translatedFormat('F Y');
            $parts[] = "Bulan: {$label}";
        } elseif ($filters['tahun']) {
            $parts[] = "Tahun: {$filters['tahun']}";
        }

        if ($filters['bidangId']) {
            $bidang = \App\Models\Bidang::find($filters['bidangId']);
            if ($bidang) $parts[] = "Bidang: {$bidang->nama_bidang}";
        }

        if (!empty($filters['close_type'])) {
            $parts[] = 'Status: ' . $this->labelCloseType($filters['close_type']);
        }

        return implode(' · ', $parts) ?: 'Semua Data';
    }

    private function labelCloseType(string $closeType): string
    {
        return match ($closeType) {
            'feedback'        => 'Selesai dengan Feedback',
            'auto_baru'       => 'Ditutup Otomatis - Admin Tidak Forward',
            'auto_konfirmasi' => 'Ditutup Otomatis - Pengadu Tidak Konfirmasi',
            'auto'            => 'Ditutup Otomatis (semua tipe)',
            default           => $closeType,
        };
    }
    /**
     * Menyusun nama file export berdasarkan filter (rentang/bulan/tahun
     * dan nama bidang) dengan ekstensi sesuai format.
     *
     * @param  array  $filters
     * @param  string $ext
     * @return string
     */
        private function buildFilename(array $filters, string $ext): string
    {
        $base = 'LAPORAN_PENGADUAN_SIPP_BKPSDM';

        if ($filters['dari'] || $filters['sampai']) {
            $dari   = $filters['dari']   ?: 'awal';
            $sampai = $filters['sampai'] ?: 'akhir';
            $base  .= "_{$dari}_sd_{$sampai}";
        } elseif ($filters['tahun'] && $filters['bulan']) {
            $base .= '_' . $filters['tahun'] . '-' . str_pad($filters['bulan'], 2, '0', STR_PAD_LEFT);
        } elseif ($filters['tahun']) {
            $base .= "_{$filters['tahun']}";
        }

        if ($filters['bidangId']) {
            $bidang = \App\Models\Bidang::find($filters['bidangId']);
            if ($bidang) {
                $base .= '_' . strtoupper(preg_replace('/[^A-Za-z0-9]+/', '-', $bidang->nama_bidang));
            }
        }

        if (!empty($filters['close_type'])) {
            $slug = strtoupper(str_replace(['auto_baru', 'auto_konfirmasi'], ['AUTO_BARU', 'AUTO_KONFIRMASI'], $filters['close_type']));
            $base .= '_' . $slug;
        }

        return "{$base}.{$ext}";
    }
}