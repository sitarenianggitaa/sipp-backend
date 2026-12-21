<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pengaturan\UpdatePengaturanRequest;
use App\Http\Requests\Pengaturan\UpdateRunningTextRequest;
use App\Http\Requests\Pengaturan\UploadAsetPdfRequest;
use App\Http\Requests\Pengaturan\UploadLogoRequest;
use App\Models\Pengaturan;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request; 

/**
 * Controller untuk mengelola pengaturan aplikasi via API admin.
 *
 * Menangani pengaturan umum/kontak/beranda, unggah dan hapus logo utama,
 * unggah dan hapus aset PDF (kop surat, logo BKPSDM, logo BSrE), serta
 * running text. Konstanta ASET_PDF_MAP memetakan jenis aset PDF
 * (`kop`, `bkpsdm`, `bsre`) ke key DB, folder storage, dan label.
 */

class PengaturanController extends Controller
{
    private const ASET_PDF_MAP = [
        'kop'    => ['key' => 'kop_surat_url',   'folder' => 'aset-pdf/kop',    'label' => 'Kop Surat'],
        'bkpsdm' => ['key' => 'logo_bkpsdm_url', 'folder' => 'aset-pdf/bkpsdm', 'label' => 'Logo BKPSDM'],
        'bsre'   => ['key' => 'logo_bsre_url',   'folder' => 'aset-pdf/bsre',   'label' => 'Logo BSrE'],
    ];

    /**
     * GET /api/admin/pengaturan
     *
     * Menampilkan seluruh pengaturan dalam format siap konsumsi frontend admin.
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->formatSettings(),
        ]);
    }

    /**
     * PUT /api/admin/pengaturan
     *
     * Memperbarui pengaturan kontak, jumlah pegawai, toggle kartu beranda,
     * dan data kepala badan dalam satu transaksi, lalu membersihkan cache
     * beranda publik dan mengembalikan pengaturan terbaru.
     *
     * @param  UpdatePengaturanRequest $request
     * @return JsonResponse
     */
    public function update(UpdatePengaturanRequest $request): JsonResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data) {
            foreach (['kontak_alamat', 'kontak_telepon', 'kontak_email', 'kontak_jam'] as $key) {
                if (array_key_exists($key, $data)) {
                    Pengaturan::setValue($key, $data[$key], 'kontak');
                }
            }

            if (array_key_exists('jumlah_pegawai', $data)) {
                Pengaturan::setValue('jumlah_pegawai', (string) $data['jumlah_pegawai'], 'beranda');
            }

            foreach (['kartu_pengaduan', 'kartu_survei', 'kartu_pegawai', 'kartu_kontak'] as $key) {
                if (array_key_exists($key, $data)) {
                    Pengaturan::setValue($key, $data[$key] ? '1' : '0', 'beranda');
                }
            }

            foreach ([
                'kepala_badan_nama',
                'kepala_badan_nip',
                'kepala_badan_jabatan',
                'kepala_badan_pangkat',
            ] as $key) {
                if (array_key_exists($key, $data)) {
                    Pengaturan::setValue($key, $data[$key], 'umum');
                }
            }
        });

        cache()->forget('public.beranda');

        return response()->json([
            'message' => 'Pengaturan berhasil disimpan.',
            'data'    => $this->formatSettings(),
        ]);
    }

    /**
     * POST /api/admin/pengaturan/logo
     *
     * Mengunggah logo utama website, menghapus file lama jika ada, dan
     * membersihkan cache beranda publik. File baru dihapus kembali jika
     * penyimpanan pengaturan gagal.
     *
     * @param  UploadLogoRequest $request
     * @return JsonResponse
     */
    public function uploadLogo(UploadLogoRequest $request): JsonResponse
    {
        $oldPath = Pengaturan::getValue('logo_url');
        $path    = $request->file('logo')->store('logos', 'public');

        try {
            Pengaturan::setValue('logo_url', $path, 'umum');
        } catch (\Throwable $e) {
            if (Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
            throw $e;
        }

        if ($oldPath && $oldPath !== $path && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        cache()->forget('public.beranda');

        return response()->json([
            'message' => 'Logo berhasil diunggah.',
            'data'    => [
                'logo_url'  => asset('storage/' . $path),
                'logo_path' => $path,
            ],
        ]);
    }

    /**
     * DELETE /api/admin/pengaturan/logo
     *
     * Menghapus logo utama dari pengaturan dan storage, mencatat warning
     * jika file gagal dihapus, lalu membersihkan cache beranda publik.
     *
     * @return JsonResponse
     */
    public function deleteLogo(): JsonResponse
    {
        $oldPath = Pengaturan::getValue('logo_url');

        Pengaturan::setValue('logo_url', '', 'umum');
        cache()->forget('public.beranda');

        if ($oldPath && Storage::disk('public')->exists($oldPath)) {
            if (!Storage::disk('public')->delete($oldPath)) {
                Log::warning("Gagal hapus file logo: {$oldPath}");
            }
        }

        return response()->json(['message' => 'Logo berhasil dihapus.']);
    }

    /**
     * POST /api/admin/pengaturan/aset-pdf
     *
     * Mengunggah aset PDF berdasarkan jenis (`kop`, `bkpsdm`, `bsre`),
     * menghapus file lama jika ada, dan membersihkan cache beranda publik.
     * File baru dihapus kembali jika penyimpanan pengaturan gagal.
     *
     * @param  UploadAsetPdfRequest $request
     * @return JsonResponse
     */
    public function uploadAsetPdf(UploadAsetPdfRequest $request): JsonResponse
    {
        $jenis = $request->validated()['jenis'];
        $cfg   = self::ASET_PDF_MAP[$jenis];

        $oldPath = Pengaturan::getValue($cfg['key']);
        $path    = $request->file('file')->store($cfg['folder'], 'public');

        try {
            Pengaturan::setValue($cfg['key'], $path, 'umum');
        } catch (\Throwable $e) {
            if (Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
            throw $e;
        }

        if ($oldPath && $oldPath !== $path && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        cache()->forget('public.beranda');

        return response()->json([
            'message' => "{$cfg['label']} berhasil diunggah.",
            'data'    => [
                'jenis' => $jenis,
                'url'   => asset('storage/' . $path),
                'path'  => $path,
            ],
        ]);
    }

    /**
     * DELETE /api/admin/pengaturan/aset-pdf?jenis=kop
     *
     * Menghapus aset PDF berdasarkan jenis, mengosongkan nilainya di
     * pengaturan, menghapus file di storage, mencatat warning jika gagal,
     * dan membersihkan cache beranda publik.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function deleteAsetPdf(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'jenis' => ['required', 'in:kop,bkpsdm,bsre'],
        ]);

        $jenis = $validated['jenis'];
        $cfg   = self::ASET_PDF_MAP[$jenis];

        $oldPath = Pengaturan::getValue($cfg['key']);

        Pengaturan::setValue($cfg['key'], '', 'umum');
        cache()->forget('public.beranda');

        if ($oldPath && Storage::disk('public')->exists($oldPath)) {
            if (!Storage::disk('public')->delete($oldPath)) {
                Log::warning("Gagal hapus file {$cfg['label']}: {$oldPath}");
            }
        }

        return response()->json(['message' => "{$cfg['label']} berhasil dihapus."]);
    }

    /**
     * POST /api/admin/pengaturan/running-text
     *
     * Menyimpan teks dan status aktif running text dalam satu transaksi,
     * lalu membersihkan cache beranda publik dan mengembalikan datanya.
     *
     * @param  UpdateRunningTextRequest $request
     * @return JsonResponse
     */
    public function updateRunningText(UpdateRunningTextRequest $request): JsonResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data) {
            Pengaturan::setValue('running_text', $data['running_text'], 'umum');
            Pengaturan::setValue(
                'running_text_aktif',
                $data['running_text_aktif'] ? '1' : '0',
                'umum'
            );
        });

        cache()->forget('public.beranda');

        return response()->json([
            'message' => 'Running text berhasil disimpan.',
            'data'    => [
                'running_text'       => $data['running_text'],
                'running_text_aktif' => $data['running_text_aktif'],
            ],
        ]);
    }

    /**
     * Memformat seluruh pengaturan menjadi struktur array siap konsumsi
     * frontend admin, termasuk URL aset, kontak, beranda, running text,
     * dan data kepala badan.
     *
     * @return array
     */
    private function formatSettings(): array
    {
        $s = Pengaturan::getAllAsArray();

        $asUrl = fn (string $path) => !empty($path) ? asset('storage/' . $path) : '';

        return [
            'logo_url'  => $asUrl($s['logo_url'] ?? ''),
            'logo_path' => $s['logo_url'] ?? '',

            'kop_surat_url'    => $asUrl($s['kop_surat_url'] ?? ''),
            'kop_surat_path'   => $s['kop_surat_url'] ?? '',
            'logo_bkpsdm_url'  => $asUrl($s['logo_bkpsdm_url'] ?? ''),
            'logo_bkpsdm_path' => $s['logo_bkpsdm_url'] ?? '',
            'logo_bsre_url'    => $asUrl($s['logo_bsre_url'] ?? ''),
            'logo_bsre_path'   => $s['logo_bsre_url'] ?? '',

            'kontak' => [
                'alamat'  => $s['kontak_alamat']  ?? '',
                'telepon' => $s['kontak_telepon'] ?? '',
                'email'   => $s['kontak_email']   ?? '',
                'jam'     => $s['kontak_jam']     ?? '',
            ],

            'beranda' => [
                'jumlah_pegawai'  => (int) ($s['jumlah_pegawai'] ?? 0),
                'kartu_pengaduan' => ($s['kartu_pengaduan'] ?? '1') === '1',
                'kartu_survei'    => ($s['kartu_survei']    ?? '1') === '1',
                'kartu_pegawai'   => ($s['kartu_pegawai']   ?? '1') === '1',
                'kartu_kontak'    => ($s['kartu_kontak']    ?? '1') === '1',
            ],

            'running_text' => [
                'teks'  => $s['running_text']       ?? '',
                'aktif' => ($s['running_text_aktif'] ?? '1') === '1',
            ],

            'kepala_badan' => [
                'nama'    => $s['kepala_badan_nama']    ?? '',
                'nip'     => $s['kepala_badan_nip']     ?? '',
                'jabatan' => $s['kepala_badan_jabatan'] ?? '',
                'pangkat' => $s['kepala_badan_pangkat'] ?? '',
            ],
        ];
    }
}