<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Survei\SubmitSurveiRequest;
use App\Models\JenisLayananSurvei;
use App\Models\PeriodeSurvei;
use App\Models\Survei;
use App\Models\SurveiJawaban;
use App\Models\SurveiPertanyaan;
use App\Services\SurveiService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Controller untuk survei publik (tanpa autentikasi).
 *
 * Menyediakan periode aktif, form survei (termasuk duplicate check
 * opsional), submit survei dengan anti-spam (honeypot + time-based
 * monitoring), daftar periode tersedia, dan hasil survei publik.
 * Duplikasi responden per (periode, nama, no HP, jenis layanan) dicegah
 * pada level aplikasi dan dijaga oleh unique constraint DB
 * `uniq_responden_per_layanan`.
 */
class SurveiPublikController extends Controller
{
    /**
     * Menyuntikkan SurveiService untuk perhitungan indeks dan statistik.
     *
     * @param  SurveiService $service
     */
    public function __construct(
        private SurveiService $service
    ) {}

    /**
     * GET /api/public/survei/periode-aktif
     *
     * Menampilkan informasi periode survei yang sedang aktif, atau `null`
     * jika tidak ada periode aktif.
     *
     * @return JsonResponse
     */
    public function periodeAktif(): JsonResponse
    {
        $periode = PeriodeSurvei::aktifSekarang();

        if (!$periode) {
            return response()->json(['data' => null]);
        }

        return response()->json([
            'data' => [
                'id'              => $periode->id,
                'nama'            => $periode->nama,
                'tahun'           => $periode->tahun,
                'triwulan'        => $periode->triwulan,
                'tanggal_mulai'   => $periode->tanggal_mulai?->toDateString(),
                'tanggal_selesai' => $periode->tanggal_selesai?->toDateString(),
            ],
        ]);
    }

    /**
     * GET /api/public/survei/form
     *
     * Menampilkan form survei publik untuk periode aktif, berisi daftar
     * pertanyaan aktif dan jenis layanan aktif. Jika query
     * `check_duplicate=true` beserta `nama_pengisi`, `no_hp`, dan
     * `jenis_layanan_survei_id` dikirim, response juga menyertakan hasil
     * pengecekan duplikasi responden (`duplicate_check`).
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function form(Request $request): JsonResponse
    {
    
    
    if ($request->boolean('check_duplicate')) {
        $key = 'check-duplicate:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $secs = RateLimiter::availableIn($key);
            return response()->json([
                'message'     => "Terlalu banyak permintaan pengecekan. Coba lagi dalam {$secs} detik.",
                'retry_after' => $secs,
            ], 429)->header('Retry-After', (string) $secs);
        }
        RateLimiter::hit($key, 60);
    }

        $periode = PeriodeSurvei::aktifSekarang();

        if (!$periode) {
            return response()->json([
                'message' => 'Survei sedang tidak dibuka.',
                'data'    => null,
            ]);
        }

        $pertanyaan = SurveiPertanyaan::where('periode_id', $periode->id)
            ->where('status', true)
            ->orderBy('urutan')
            ->get()
            ->map(fn ($p) => [
                'id'              => $p->id,
                'teks_pertanyaan' => $p->teks_pertanyaan,
                'urutan'          => $p->urutan,
                'dipakai_untuk'   => $p->dipakai_untuk,
            ]);

        $jenisLayanan = JenisLayananSurvei::where('status', true)
            ->orderBy('urutan')
            ->get(['id', 'nama_jenis']);

        $data = [
            'periode' => [
                'id'              => $periode->id,
                'nama'            => $periode->nama,
                'tahun'           => $periode->tahun,
                'triwulan'        => $periode->triwulan,
                'tanggal_mulai'   => $periode->tanggal_mulai?->toDateString(),
                'tanggal_selesai' => $periode->tanggal_selesai?->toDateString(),
            ],
            'pertanyaan'    => $pertanyaan,
            'jenis_layanan' => $jenisLayanan,
        ];

        if ($this->shouldCheckDuplicate($request)) {
            $data['duplicate_check'] = $this->buildDuplicateCheck($request, $periode);
        }

        return response()->json(['data' => $data]);
    }

    /**
     * Menentukan apakah pengecekan duplikasi perlu dijalankan berdasarkan
     * query `check_duplicate=true` dan kelengkapan parameter
     * `nama_pengisi`, `no_hp`, serta `jenis_layanan_survei_id`.
     *
     * @param  Request $request
     * @return bool
     */
    private function shouldCheckDuplicate(Request $request): bool
    {
        return $request->boolean('check_duplicate')
            && $request->filled('nama_pengisi')
            && $request->filled('no_hp')
            && $request->filled('jenis_layanan_survei_id');
    }

    /**
     * Membangun hasil pengecekan duplikasi responden untuk periode aktif:
     * memvalidasi jenis layanan aktif, mendeteksi apakah kombinasi
     * (nama, no HP, jenis layanan) sudah ada di data aktif atau di arsip,
     * dan mengembalikan pesan yang sesuai untuk frontend.
     *
     * @param  Request       $request
     * @param  PeriodeSurvei $periode
     * @return array
     */
    private function buildDuplicateCheck(Request $request, PeriodeSurvei $periode): array
    {
        $nama    = $request->input('nama_pengisi');
        $noHp    = $request->input('no_hp');
        $jenisId = $request->input('jenis_layanan_survei_id');

        $jenisValid = JenisLayananSurvei::where('id', $jenisId)
            ->where('status', true)
            ->exists();

        if (!$jenisValid) {
            return [
                'checked' => false,
                'reason'  => 'jenis_layanan_invalid',
                'message' => 'Jenis layanan tidak tersedia atau sudah dinonaktifkan.',
            ];
        }

        $existsActive = Survei::where('periode_id', $periode->id)
            ->where('nama_pengisi', $nama)
            ->where('no_hp', $noHp)
            ->where('jenis_layanan_survei_id', $jenisId)
            ->exists();

        if ($existsActive) {
            return [
                'checked'      => true,
                'is_duplicate' => true,
                'in_archive'   => false,
                'message'      => 'Anda sudah mengisi survei untuk layanan ini di periode ini. ' .
                                  'Silakan pilih jenis layanan lain atau gunakan nama/nomor HP berbeda.',
            ];
        }

        $existsTrashed = Survei::onlyTrashed()
            ->where('periode_id', $periode->id)
            ->where('nama_pengisi', $nama)
            ->where('no_hp', $noHp)
            ->where('jenis_layanan_survei_id', $jenisId)
            ->exists();

        if ($existsTrashed) {
            return [
                'checked'      => true,
                'is_duplicate' => true,
                'in_archive'   => true,
                'message'      => 'Data Anda sudah pernah tercatat untuk layanan ini di periode ini ' .
                                  '(saat ini dalam arsip). Hubungi admin BKPSDM jika perlu diperbarui.',
            ];
        }

        return [
            'checked'      => true,
            'is_duplicate' => false,
            'in_archive'   => false,
            'message'      => null,
        ];
    }

    /**
     * POST /api/public/survei/submit
     *
     * Menyimpan hasil survei publik dalam satu transaksi (header survei +
     * seluruh jawaban). Anti-spam berlapis: honeypot `website` yang terisi
     * memicu fake success dan log spam; durasi pengisian `< 10` detik
     * hanya dicatat sebagai warning tanpa membuang data. Jika terjadi
     * pelanggaran unique constraint `uniq_responden_per_layanan`, response
     * 422 dikembalikan dengan pesan yang membedakan data aktif dan arsip.
     *
     * @param  SubmitSurveiRequest $request
     * @return JsonResponse
     */
    public function submit(SubmitSurveiRequest $request): JsonResponse
    {
        $data = \Illuminate\Support\Arr::except(
            $request->validated(),
            ['captcha_token']
        );

        if (!empty($data['website'] ?? '')) {
            $this->logSpam($request, 'honeypot');
            return $this->fakeSuccessResponse();
        }

        $elapsed = (now()->getTimestampMs() - (int) $data['form_loaded_at']) / 1000;
        if ($elapsed < 10) {
            $this->logSpam($request, 'too_fast', ['elapsed' => $elapsed]);
        }

        $periode = PeriodeSurvei::aktifSekarang();
        if (!$periode) {
            return response()->json([
                'message' => 'Survei sedang tidak dibuka. Silakan coba beberapa saat lagi.',
            ], 422);
        }

        try {
            $survei = DB::transaction(function () use ($data, $periode) {
                $s = Survei::create([
                    'periode_id'                => $periode->id,
                    'jenis_layanan_survei_id'   => $data['jenis_layanan_survei_id'],
                    'nama_pengisi'              => $data['nama_pengisi'],
                    'no_hp'                     => $data['no_hp'],
                    'jenis_kelamin'             => $data['jenis_kelamin'],
                    'umur'                      => $data['umur'],
                    'pendidikan_terakhir'       => $data['pendidikan_terakhir'],
                    'tanggal_menerima_layanan'  => $data['tanggal_menerima_layanan'],
                    'pekerjaan'                 => $data['pekerjaan'],
                    'is_disabilitas'            => $data['is_disabilitas'],
                    'jenis_disabilitas'         => $data['jenis_disabilitas'] ?? null,
                    'saran'                     => $data['saran'] ?? null,
                    'submitted_at'              => now(),
                ]);

                foreach ($data['jawaban'] as $j) {
                    SurveiJawaban::create([
                        'survei_id'     => $s->id,
                        'pertanyaan_id' => $j['pertanyaan_id'],
                        'nilai'         => $j['nilai'],
                    ]);
                }

                return $s;
            });
        } catch (QueryException $e) {
            if (!str_contains($e->getMessage(), 'uniq_responden_per_layanan')) {
                throw $e;
            }

            $existingTrashed = Survei::onlyTrashed()
                ->where('periode_id', $periode->id)
                ->where('nama_pengisi', $data['nama_pengisi'])
                ->where('no_hp', $data['no_hp'])
                ->where('jenis_layanan_survei_id', $data['jenis_layanan_survei_id'])
                ->first();

            $message = $existingTrashed
                ? 'Data Anda sudah pernah tercatat untuk layanan ini di periode ini (saat ini dalam arsip). Hubungi admin BKPSDM jika perlu diperbarui.'
                : 'Anda sudah mengisi survei untuk layanan ini di periode ini. Anda boleh mengisi lagi untuk jenis layanan yang berbeda.';

            return response()->json([
                'message' => $message,
                'errors'  => ['jenis_layanan_survei_id' => [$message]],
            ], 422);
        }

        return response()->json([
            'message' => 'Terima kasih. Survei Anda berhasil dikirim.',
            'data'    => [
                'id'           => $survei->id,
                'submitted_at' => $survei->submitted_at?->toIso8601String(),
            ],
        ], 201);
    }

    /**
     * Membuat response sukses palsu (fake success) untuk bot honeypot,
     * dengan ID acak agar respons tampak wajar tanpa benar-benar
     * menyimpan data.
     *
     * @return JsonResponse
     */
    private function fakeSuccessResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'Terima kasih. Survei Anda berhasil dikirim.',
            'data'    => [
                'id'           => Str::uuid()->toString(),
                'submitted_at' => now()->toIso8601String(),
            ],
        ], 201);
    }

    /**
     * Mencatat indikasi spam survei ke log aplikasi beserta konteks
     * request (reason, IP, user agent, nama pengisi, status honeypot)
     * dan data tambahan yang disertakan.
     *
     * @param  Request $request
     * @param  string  $reason
     * @param  array   $extra
     * @return void
     */
    private function logSpam(Request $request, string $reason, array $extra = []): void
    {
        Log::warning('Survey spam detected', array_merge([
            'reason'         => $reason,
            'ip'             => $request->ip(),
            'user_agent'     => $request->userAgent(),
            'nama_pengisi'   => $request->input('nama_pengisi'),
            'website_filled' => $request->input('website'),
        ], $extra));
    }

    /**
     * GET /api/public/survei/periode-tersedia
     *
     * Menampilkan daftar periode yang sudah memiliki data survei,
     * diurutkan dari tahun dan triwulan terbaru, beserta status aktifnya.
     *
     * @return JsonResponse
     */
    public function periodeTersedia(): JsonResponse
    {
        $periodes = PeriodeSurvei::has('survei')
            ->orderBy('tahun', 'desc')
            ->orderBy('triwulan', 'desc')
            ->get()
            ->map(fn ($p) => [
                'id'        => $p->id,
                'nama'      => $p->nama,
                'tahun'     => $p->tahun,
                'triwulan'  => $p->triwulan,
                'is_aktif'  => $p->status === 'aktif',
            ]);

        return response()->json(['data' => $periodes]);
    }

    /**
     * GET /api/public/survei/hasil-publik
     *
     * Menampilkan hasil survei publik (ringkasan indeks dan statistik
     * per pertanyaan) untuk periode yang dipilih via `periode_id`, atau
     * periode aktif, atau periode terakhir yang memiliki data survei
     * jika tidak ada periode aktif. Mengembalikan 404 jika periode tidak
     * ditemukan atau belum ada data survei.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function hasilPublik(Request $request): JsonResponse
    {
        $periodeId = $request->periode_id;
        $fromExplicitId = !empty($periodeId);

        if ($fromExplicitId) {
            $periode = PeriodeSurvei::find($periodeId);
            if (!$periode) {
                return response()->json([
                    'message' => 'Periode survei tidak ditemukan.',
                    'data'    => null,
                ], 404);
            }
        } else {
            $periode = PeriodeSurvei::aktifSekarang()
                ?? PeriodeSurvei::has('survei')->latest('tahun')->latest('triwulan')->first();

            if (!$periode) {
                return response()->json([
                    'message' => 'Belum ada data survei yang bisa ditampilkan.',
                    'data'    => null,
                ], 404);
            }
        }

        try {
            $ringkasan = $this->service->ringkasanLengkap($periode->id);
            $statistik = $this->service->statistikPerPertanyaan($periode->id);
        } catch (ModelNotFoundException) {
            return response()->json([
                'message' => 'Periode survei tidak ditemukan.',
                'data'    => null,
            ], 404);
        }

        return response()->json([
            'data' => [
                'periode'                  => $ringkasan['periode'],
                'total_responden'          => $ringkasan['total_responden'],
                'ikm'                      => $ringkasan['ikm'],
                'ipkp'                     => $ringkasan['ipkp'],
                'ipak'                     => $ringkasan['ipak'],
                'statistik_per_pertanyaan' => $statistik,
            ],
        ]);
    }
}