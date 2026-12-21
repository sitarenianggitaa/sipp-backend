<?php

namespace App\Http\Controllers\Api\Admin;

use App\Exports\SurveiJenisWorkbook;
use App\Http\Controllers\Controller;
use App\Models\PeriodeSurvei;
use App\Models\Pengaturan;
use App\Models\Survei;
use App\Services\LogAktivitasService;
use App\Services\SurveiService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Controller untuk export laporan survei via API admin.
 *
 * Menangani preview data per bulan, export Excel, export PDF, serta
 * helper filter bulan, penghitungan responden, dan konversi aset gambar
 * ke base64 untuk kebutuhan PDF.
 */

class SurveiExportController extends Controller
{
    private const JENIS_VALID = ['IKM', 'IPKP', 'IPAK'];

    /**
     * Menyuntikkan SurveiService dan LogAktivitasService.
     *
     * @param  SurveiService       $service
     * @param  LogAktivitasService $logService
     */
    public function __construct(
        private SurveiService $service,
        private LogAktivitasService $logService
    ) {}

    /**
     * GET /api/admin/survei/export/preview
     *
     * Menampilkan ringkasan jumlah responden per bulan untuk periode dan
     * jenis survei tertentu, hanya menghitung survei yang memiliki minimal
     * satu jawaban pada pertanyaan jenis tersebut.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function preview(Request $request): JsonResponse
    {
        $periodeId = $request->periode_id ?? PeriodeSurvei::aktifSekarang()?->id;
        $jenis     = strtoupper($request->get('jenis', 'IKM'));

        if (!$periodeId) {
            return response()->json(['message' => 'Pilih periode.'], 422);
        }
        if (!in_array($jenis, self::JENIS_VALID, true)) {
            return response()->json(['message' => 'Jenis harus IKM, IPKP, atau IPAK.'], 422);
        }

        $rows = Survei::where('periode_id', $periodeId)
            ->whereHas('jawaban.pertanyaan', function ($q) use ($jenis) {
                $q->whereJsonContains('dipakai_untuk', $jenis);
            })
            ->selectRaw("DATE_FORMAT(submitted_at, '%Y-%m') as bulan, COUNT(DISTINCT survei.id) as jumlah")
            ->groupBy('bulan')
            ->orderBy('bulan')
            ->get();

        return response()->json([
            'data' => [
                'periode_id' => $periodeId,
                'jenis'      => $jenis,
                'per_bulan'  => $rows->map(fn ($r) => [
                    'bulan'            => $r->bulan,
                    'jumlah_responden' => (int) $r->jumlah,
                    'bisa_export'      => (int) $r->jumlah > 0,
                ]),
            ],
        ]);
    }

    /**
     * GET /api/admin/survei/export/excel
     *
     * Mengunduh laporan survei dalam format Excel berdasarkan periode,
     * jenis, dan bulan (opsional). Ditolak (422) jika periode/jenis tidak
     * valid atau tidak ada responden pada bulan yang dipilih.
     *
     * @param  Request $request
     * @return mixed
     */
    public function excel(Request $request)
    {
        $periodeId = $request->periode_id ?? PeriodeSurvei::aktifSekarang()?->id;
        $jenis     = strtoupper($request->get('jenis', 'IKM'));
        $bulan     = $this->normalizeBulan($request->get('bulan'));

        if (!$periodeId) {
            return response()->json(['message' => 'Pilih periode.'], 422);
        }
        if (!in_array($jenis, self::JENIS_VALID, true)) {
            return response()->json(['message' => 'Jenis harus IKM, IPKP, atau IPAK.'], 422);
        }

        $periode = PeriodeSurvei::findOrFail($periodeId);

        if ($bulan) {
            $count = $this->countRespondenPerBulan($periodeId, $jenis, $bulan);

            if ($count === 0) {
                return response()->json([
                    'message' => "Belum ada data responden {$jenis} untuk bulan {$bulan}. Export dibatalkan.",
                ], 422);
            }
        }

        $respondenData = $this->service->dataRespondenPerJenis($periodeId, $jenis, $bulan);
        $statistik     = $this->service->distribusiPerPertanyaan($periodeId, $jenis, $bulan);
        $indeks        = $this->service->indeksAkhirPerJenis($periodeId, $jenis, $bulan);
        $demografi     = $this->service->demografi($periodeId, $bulan);

        $this->logService->log(
            $request->user(),
            'survei.export.excel',
            "Export Excel survei {$jenis} periode \"{$periode->nama}\"" .
                ($bulan ? " bulan {$bulan}" : '') .
                " ({$indeks['jumlah_jawaban']} jawaban)",
            [
                'periode_id'       => $periodeId,
                'jenis'            => $jenis,
                'bulan'            => $bulan,
                'jumlah_responden' => count($respondenData['responden']),
                'jumlah_jawaban'   => $indeks['jumlah_jawaban'],
            ]
        );

        $filename = 'survei-' . strtolower($jenis)
            . '-' . str_replace(' ', '-', strtolower($periode->nama))
            . ($bulan ? '-' . $bulan : '')
            . '.xlsx';

        return Excel::download(
            new SurveiJenisWorkbook($jenis, $respondenData, $statistik, $indeks, $demografi),
            $filename
        );
    }

    /**
     * GET /api/admin/survei/export/pdf
     *
     * Mengunduh laporan survei dalam format PDF (folio portrait). Menyiapkan
     * identitas kepala badan, data kontak, dan aset gambar sebagai base64,
     * mencatat ke log aktivitas, dan mengembalikan error 500 dengan detail
     * jika terjadi kegagalan saat generate PDF.
     *
     * @param  Request $request
     * @return mixed
     */
    public function pdf(Request $request)
    {
        set_time_limit(300);
        ini_set('memory_limit', '512M');

        $periodeId = $request->periode_id ?? PeriodeSurvei::aktifSekarang()?->id;
        $jenis     = strtoupper($request->get('jenis', 'IKM'));
        $bulan     = $this->normalizeBulan($request->get('bulan'));

        if (!$periodeId) {
            return response()->json(['message' => 'Pilih periode.'], 422);
        }
        if (!in_array($jenis, self::JENIS_VALID, true)) {
            return response()->json(['message' => 'Jenis harus IKM, IPKP, atau IPAK.'], 422);
        }

        $periode = PeriodeSurvei::findOrFail($periodeId);

        if ($bulan) {
            $count = $this->countRespondenPerBulan($periodeId, $jenis, $bulan);
            if ($count === 0) {
                return response()->json([
                    'message' => "Belum ada data responden {$jenis} untuk bulan {$bulan}. Export dibatalkan.",
                ], 422);
            }
        }

        try {
            $respondenData = $this->service->dataRespondenPerJenis($periodeId, $jenis, $bulan);
            $statistik     = $this->service->distribusiPerPertanyaan($periodeId, $jenis, $bulan);
            $indeks        = $this->service->indeksAkhirPerJenis($periodeId, $jenis, $bulan);
            $demografi     = $this->service->demografi($periodeId, $bulan);

            $kepalaBadan = [
                'nama'    => Pengaturan::getValue('kepala_badan_nama',    '......................................'),
                'nip'     => Pengaturan::getValue('kepala_badan_nip',     '......................................'),
                'jabatan' => Pengaturan::getValue('kepala_badan_jabatan', 'Kepala Badan Kepegawaian dan Pengembangan Sumber Daya Manusia Kabupaten Buleleng'),
                'pangkat' => Pengaturan::getValue('kepala_badan_pangkat', 'Pembina Utama Muda (IV/c)'),
            ];

            $kopSurat    = $this->imageToBase64(Pengaturan::getValue('kop_surat_url'))
                ?? $this->fileToBase64(public_path('images/kop-surat.jpg'));
            $logoBkpsdm  = $this->imageToBase64(Pengaturan::getValue('logo_bkpsdm_url'));
            $logoBsre    = $this->imageToBase64(Pengaturan::getValue('logo_bsre_url'));
            $logoBsrePudar = $this->fadedImageToBase64(Pengaturan::getValue('logo_bsre_url'), 50);

            $pengaturan = [
                'alamat'  => Pengaturan::getValue('kontak_alamat', '-'),
                'telepon' => Pengaturan::getValue('kontak_telepon', ''),
                'email'   => Pengaturan::getValue('kontak_email', ''),
                'jam'     => Pengaturan::getValue('kontak_jam', ''),
            ];

            $today       = now()->locale('id')->translatedFormat('d F Y');
            $dicetakPada = now()->locale('id')->translatedFormat('d F Y, H:i') . ' WITA';

            $pdf = Pdf::loadView('pdf.survei-jenis', [
                'jenis'         => $jenis,
                'periode'       => $periode,
                'bulan'         => $bulan,
                'responden'     => $respondenData['responden'],
                'pertanyaan'    => $respondenData['pertanyaan'],
                'statistik'     => $statistik,
                'indeks'        => $indeks,
                'demografi'     => $demografi,
                'kepala_badan'  => $kepalaBadan,
                'kop_surat'     => $kopSurat,
                'logo_bkpsdm'   => $logoBkpsdm,
                'logo_bsre'     => $logoBsre,
                'logo_bsre_pudar' => $logoBsrePudar,
                'pengaturan'    => $pengaturan,
                'tanggal'       => $today,
                'dicetak_pada'  => $dicetakPada,
            ])
                ->setPaper('folio', 'portrait');

            $this->logService->log(
                $request->user(),
                'survei.export.pdf',
                "Export PDF survei {$jenis} periode \"{$periode->nama}\"" .
                    ($bulan ? " bulan {$bulan}" : '') .
                    " ({$indeks['jumlah_jawaban']} jawaban)",
                [
                    'periode_id'       => $periodeId,
                    'jenis'            => $jenis,
                    'bulan'            => $bulan,
                    'jumlah_responden' => count($respondenData['responden']),
                    'jumlah_jawaban'   => $indeks['jumlah_jawaban'],
                ]
            );

            $filename = 'survei-' . strtolower($jenis)
                . '-' . str_replace(' ', '-', strtolower($periode->nama))
                . ($bulan ? '-' . $bulan : '')
                . '.pdf';

            return $pdf->download($filename);

        } catch (\Throwable $e) {
            \Log::error('PDF export error', [
                'periode_id' => $periodeId,
                'jenis'      => $jenis,
                'bulan'      => $bulan,
                'error'      => $e->getMessage(),
                'file'       => $e->getFile(),
                'line'       => $e->getLine(),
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
     * Mengonversi file absolut menjadi data URI base64 dengan MIME sesuai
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
     * Menormalkan parameter bulan ke format `YYYY-MM`; mengembalikan null
     * jika kosong atau format tidak valid.
     *
     * @param  string|null $bulan
     * @return string|null
     */
    private function normalizeBulan(?string $bulan): ?string
    {
        if (!$bulan) return null;
        return preg_match('/^\d{4}-\d{2}$/', $bulan) ? $bulan : null;
    }

    /**
     * Menghitung jumlah responden survei pada periode, jenis, dan bulan
     * tertentu yang memiliki minimal satu jawaban pada pertanyaan jenis
     * tersebut.
     *
     * @param  string $periodeId
     * @param  string $jenis
     * @param  string $bulan
     * @return int
     */
    private function countRespondenPerBulan(string $periodeId, string $jenis, string $bulan): int
    {
        [$tahun, $bln] = explode('-', $bulan);

        return Survei::where('periode_id', $periodeId)
            ->whereYear('submitted_at', (int) $tahun)
            ->whereMonth('submitted_at', (int) $bln)
            ->whereHas('jawaban.pertanyaan', function ($q) use ($jenis) {
                $q->whereJsonContains('dipakai_untuk', $jenis);
            })
            ->count();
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

        imagedestroy($src); imagedestroy($flat); imagedestroy($out);

        $b64 = base64_encode($png);
        if (strlen($b64) > 300 * 1024) {
            \Log::warning('Watermark BSrE: masih terlalu besar, dilewati', ['kb' => (int) (strlen($b64) / 1024)]);
            return null;
        }

        return 'data:image/png;base64,' . $b64;
    }
}