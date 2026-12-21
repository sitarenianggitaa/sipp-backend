<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Admin\PortalController;
use App\Http\Controllers\Api\Admin\DokumenController;
use App\Http\Controllers\Api\Admin\KategoriLayananController;
use App\Http\Controllers\Api\Admin\LayananController;
use App\Http\Controllers\Api\Admin\PengaturanController;
use App\Http\Controllers\Api\Admin\UserController;
use App\Http\Controllers\Api\Admin\BidangController;
use App\Http\Controllers\Api\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\Operator\DashboardController as OperatorDashboardController;
use App\Http\Controllers\Api\LayananPublikController;
use App\Http\Controllers\Api\PortalPublikController;
use App\Http\Controllers\Api\PengaturanPublikController;
use App\Http\Controllers\Api\Admin\LogAktivitasController;

use App\Http\Controllers\Api\Admin\SurveiPeriodeController;
use App\Http\Controllers\Api\Admin\SurveiPertanyaanController;
use App\Http\Controllers\Api\Admin\JenisLayananSurveiController;
use App\Http\Controllers\Api\Admin\SurveiHasilController;
use App\Http\Controllers\Api\Admin\SurveiExportController;
use App\Http\Controllers\Api\SurveiPublikController;

use App\Http\Controllers\Api\PengaduanPublikController;

use App\Http\Controllers\Api\Admin\PengaduanController as AdminPengaduanController;
use App\Http\Controllers\Api\Admin\KategoriPengaduanController;

use App\Http\Controllers\Api\Operator\PengaduanOperatorController;
use App\Http\Controllers\Api\Admin\PengaduanExportController;
use App\Http\Controllers\Api\TrackingPilkbPublikController;  

use Illuminate\Support\Facades\Route;

// ===== PUBLIC =====
Route::prefix('public')->group(function () {

    // GET publik — 600/menit
    Route::middleware('throttle:600,1')->group(function () {
        Route::get('portal', [PortalPublikController::class, 'index']);

        Route::get('layanan', [LayananPublikController::class, 'index']);
        Route::get('layanan/{layanan}', [LayananPublikController::class, 'show']);
        Route::get('kategori-layanan', [LayananPublikController::class, 'kategori']);

        Route::get('pengaturan', [PengaturanPublikController::class, 'index']);
        Route::get('running-text', [PengaturanPublikController::class, 'runningText']);
        Route::get('beranda', [PengaturanPublikController::class, 'beranda']);

        Route::get('survei/periode-aktif', [SurveiPublikController::class, 'periodeAktif']);
        Route::get('survei/form', [SurveiPublikController::class, 'form']);
        Route::get('survei/hasil-publik', [SurveiPublikController::class, 'hasilPublik']);
        Route::get('survei/periode-tersedia', [SurveiPublikController::class, 'periodeTersedia']);

        Route::get('pengaduan/kategori', [PengaduanPublikController::class, 'kategori']);
    });

    // Cek status & lampiran pengaduan — 30/menit
    Route::middleware('throttle:30,1')->group(function () {
        Route::get('pengaduan/cek/{kode_tiket}', [PengaduanPublikController::class, 'cekStatus']);
        Route::get('pengaduan/{kode_tiket}/lampiran', [PengaduanPublikController::class, 'lampiran']);
        Route::get('pengaduan/{kode_tiket}/balasan/{balasanId}/lampiran', [PengaduanPublikController::class, 'lampiranBalasan']);
    });

    // Unduh dokumen — 120/menit
    Route::get('dokumen/{dokumen}/unduh', [LayananPublikController::class, 'unduh'])
        ->middleware('throttle:120,1');

    // POST publik — 60/menit
    Route::middleware('throttle:60,1')->group(function () {
        Route::post('survei/submit', [SurveiPublikController::class, 'submit']);

        Route::post('pengaduan', [PengaduanPublikController::class, 'submit']);
        Route::post('pengaduan/{kode_tiket}/balas', [PengaduanPublikController::class, 'balas']);
        Route::post('pengaduan/{kode_tiket}/feedback', [PengaduanPublikController::class, 'feedback']);
    });

    Route::middleware('throttle:30,1')->group(function () {
    Route::get('tracking-pilkb/gabungan', [TrackingPilkbPublikController::class, 'gabungan']);
    Route::get('tracking-pilkb', [TrackingPilkbPublikController::class, 'index']); // ?jenis=pensiun|kenaikan_pangkat
    });
});

// ===== AUTH =====
Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login']);
});

// ===== PROTECTED =====
Route::middleware('auth:sanctum')->group(function () {

    Route::prefix('auth')->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::put('change-password', [AuthController::class, 'changePassword']);
    });

    // Semua route di bawah ini butuh password sudah diganti
    Route::middleware('password.changed')->group(function () {

        // ===== ADMIN + SUPERADMIN =====
        Route::middleware(['role:admin,superadmin', 'log.aktivitas'])->prefix('admin')->group(function () {

            Route::get('dashboard', [AdminDashboardController::class, 'index']);

            // Portal
            Route::get('portal', [PortalController::class, 'index']);
            Route::post('portal', [PortalController::class, 'store']);
            Route::get('portal/{portal}', [PortalController::class, 'show']);
            Route::put('portal/{portal}', [PortalController::class, 'update']);
            Route::delete('portal/{portal}', [PortalController::class, 'destroy']);
            Route::patch('portal/{portal}/toggle-status', [PortalController::class, 'toggleStatus']);

            // Kategori Layanan
            Route::get('kategori-layanan', [KategoriLayananController::class, 'index']);
            Route::post('kategori-layanan', [KategoriLayananController::class, 'store']);
            Route::get('kategori-layanan/{id}', [KategoriLayananController::class, 'show']);
            Route::put('kategori-layanan/{id}', [KategoriLayananController::class, 'update']);
            Route::delete('kategori-layanan/{id}', [KategoriLayananController::class, 'destroy']);

            // Layanan
            Route::get('layanan', [LayananController::class, 'index']);
            Route::post('layanan', [LayananController::class, 'store']);
            Route::get('layanan/{id}', [LayananController::class, 'show']);
            Route::put('layanan/{id}', [LayananController::class, 'update']);
            Route::delete('layanan/{id}', [LayananController::class, 'destroy']);
            Route::patch('layanan/{id}/toggle-status', [LayananController::class, 'toggleStatus']);

            // Dokumen
            Route::get('dokumen', [DokumenController::class, 'index']);
            Route::post('dokumen', [DokumenController::class, 'store']);
            Route::delete('dokumen/{id}', [DokumenController::class, 'destroy']);

            // Pengaturan
            Route::get('pengaturan', [PengaturanController::class, 'index']);
            Route::put('pengaturan', [PengaturanController::class, 'update']);
            Route::post('pengaturan/logo', [PengaturanController::class, 'uploadLogo']);
            Route::delete('pengaturan/logo', [PengaturanController::class, 'deleteLogo']);
            Route::post('pengaturan/aset-pdf',   [PengaturanController::class, 'uploadAsetPdf']);
            Route::delete('pengaturan/aset-pdf', [PengaturanController::class, 'deleteAsetPdf']);
            Route::post('pengaturan/running-text', [PengaturanController::class, 'updateRunningText']);

            // Bidang (read — dropdown)
            Route::get('bidang', [BidangController::class, 'index']);

            // Log aktivitas (read)
            Route::get('log-aktivitas', [LogAktivitasController::class, 'index']);
            Route::get('log-aktivitas/filters', [LogAktivitasController::class, 'filters']);

            // Survei — Periode
            Route::get('survei/periode', [SurveiPeriodeController::class, 'index']);
            Route::post('survei/periode', [SurveiPeriodeController::class, 'store']);
            Route::post('survei/periode/setup-tahun', [SurveiPeriodeController::class, 'setupTahun']);
            Route::put('survei/periode/{periode}', [SurveiPeriodeController::class, 'update']);
            Route::delete('survei/periode/{periode}', [SurveiPeriodeController::class, 'destroy']);
            Route::patch('survei/periode/{periode}/aktifkan', [SurveiPeriodeController::class, 'aktifkan']);
            Route::patch('survei/periode/{periode}/nonaktifkan', [SurveiPeriodeController::class, 'nonaktifkan']);
            Route::patch('survei/periode/nonaktifkan-semua', [SurveiPeriodeController::class, 'nonaktifkanSemua']);

            // Survei — Pertanyaan
            Route::get('survei/pertanyaan', [SurveiPertanyaanController::class, 'index']);
            Route::post('survei/pertanyaan', [SurveiPertanyaanController::class, 'store']);
            Route::put('survei/pertanyaan/{id}', [SurveiPertanyaanController::class, 'update']);
            Route::delete('survei/pertanyaan/{id}', [SurveiPertanyaanController::class, 'destroy']);
            Route::patch('survei/pertanyaan/{id}/toggle-status', [SurveiPertanyaanController::class, 'toggleStatus']);
            Route::post('survei/pertanyaan/clone', [SurveiPertanyaanController::class, 'clone']);

            // Survei — Jenis Layanan
            Route::get('survei/jenis-layanan', [JenisLayananSurveiController::class, 'index']);
            Route::post('survei/jenis-layanan', [JenisLayananSurveiController::class, 'store']);
            Route::put('survei/jenis-layanan/{jenis_layanan}', [JenisLayananSurveiController::class, 'update']);
            Route::delete('survei/jenis-layanan/{jenis_layanan}', [JenisLayananSurveiController::class, 'destroy']);
            Route::patch('survei/jenis-layanan/{jenis_layanan}/toggle-status', [JenisLayananSurveiController::class, 'toggleStatus']);

            // Survei — Hasil & Responden
            Route::get('survei/hasil', [SurveiHasilController::class, 'hasil']);
            Route::get('survei/responden', [SurveiHasilController::class, 'responden']);
            Route::get('survei/responden/{id}', [SurveiHasilController::class, 'detailResponden'])->whereUuid('id');

            // Survei — Export
            Route::get('survei/export/preview', [SurveiExportController::class, 'preview']);
            Route::get('survei/export/excel', [SurveiExportController::class, 'excel']);
            Route::get('survei/export/pdf', [SurveiExportController::class, 'pdf']);

            // Survei — Analytics
            Route::get('survei/tren', [SurveiHasilController::class, 'tren']);
            Route::get('survei/dashboard', [SurveiHasilController::class, 'dashboard']);

            // Pengaduan (admin: read + forward)
            Route::get('pengaduan', [AdminPengaduanController::class, 'index']);
            Route::get('pengaduan/operator-per-kategori/{kategori_id}', [AdminPengaduanController::class, 'operatorPerKategori']);
            Route::get('pengaduan/{id}', [AdminPengaduanController::class, 'show'])->whereUuid('id');
            Route::get('pengaduan/{id}/thread', [AdminPengaduanController::class, 'thread'])->whereUuid('id');
            Route::post('pengaduan/{id}/forward', [AdminPengaduanController::class, 'forward'])->whereUuid('id');

            // Kategori Pengaduan
            Route::get('kategori-pengaduan', [KategoriPengaduanController::class, 'index']);
            Route::post('kategori-pengaduan', [KategoriPengaduanController::class, 'store']);
            Route::get('kategori-pengaduan/{id}', [KategoriPengaduanController::class, 'show']);
            Route::put('kategori-pengaduan/{id}', [KategoriPengaduanController::class, 'update']);
            Route::delete('kategori-pengaduan/{id}', [KategoriPengaduanController::class, 'destroy']);

            // Pengaduan — Export
            Route::get('pengaduan/export/preview', [PengaduanExportController::class, 'preview']);
            Route::get('pengaduan/export/excel',   [PengaduanExportController::class, 'excel']);
            Route::get('pengaduan/export/pdf',     [PengaduanExportController::class, 'pdf']);

            
        });

        // ===== SUPERADMIN ONLY =====
        Route::middleware(['role:superadmin', 'log.aktivitas'])->prefix('admin')->group(function () {

            // Manajemen akun
            Route::get('users', [UserController::class, 'index']);
            Route::post('users', [UserController::class, 'store']);
            Route::put('users/{user}', [UserController::class, 'update']);
            Route::delete('users/{user}', [UserController::class, 'destroy']);
            Route::patch('users/{user}/toggle-aktif', [UserController::class, 'toggleAktif']);
            Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword']);

            // Bidang (write)
            Route::post('bidang', [BidangController::class, 'store']);
            Route::put('bidang/{bidang}', [BidangController::class, 'update']);
            Route::delete('bidang/{bidang}', [BidangController::class, 'destroy']);

            // Log aktivitas
            Route::get('log-aktivitas/arsip', [LogAktivitasController::class, 'arsip']);
            Route::get('log-aktivitas/meta', [LogAktivitasController::class, 'meta']);
            Route::delete('log-aktivitas/{id}', [LogAktivitasController::class, 'destroy']);
            Route::post('log-aktivitas/{id}/restore', [LogAktivitasController::class, 'restore']);

            // Layanan — restore
            Route::post('layanan/{id}/restore', [LayananController::class, 'restore']);

            // Survei — responden soft delete
            Route::delete('survei/responden/{id}', [SurveiHasilController::class, 'hapusResponden']);

            // Survei — responden trash & restore
            Route::get('survei/responden-trash', [SurveiHasilController::class, 'respondenTrash']);
            Route::post('survei/responden/{id}/restore', [SurveiHasilController::class, 'restoreResponden'])
                ->whereUuid('id');
        });

        // ===== OPERATOR =====
        Route::middleware(['role:operator', 'log.aktivitas'])->prefix('operator')->group(function () {
            Route::get('dashboard', [OperatorDashboardController::class, 'index']);

            Route::prefix('pengaduan')->group(function () {
                Route::get('/', [PengaduanOperatorController::class, 'index']);
                Route::get('{id}', [PengaduanOperatorController::class, 'show']);
                Route::post('{id}/baca', [PengaduanOperatorController::class, 'baca']);
                Route::post('{id}/balas', [PengaduanOperatorController::class, 'balas']);
                Route::patch('{id}/status', [PengaduanOperatorController::class, 'ubahStatus']);
            });
        });
    });
});