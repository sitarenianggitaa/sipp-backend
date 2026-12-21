<?php

namespace App\Http\Middleware;

use App\Services\LogAktivitasService;
use App\Support\ActivityAction;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware untuk mencatat aktivitas admin secara otomatis.
 *
 * Hanya memproses request mutasi (POST/PUT/PATCH/DELETE) yang
 * terautentikasi. Log dipicu untuk response sukses (2xx/3xx) dan
 * untuk 403 (percobaan akses yang ditolak) sebagai sinyal audit;
 * 401 tidak relevan karena user null, dan 422 tidak di-log agar
 * tidak menimbulkan noise validasi. Sebagian endpoint yang sudah
 * memiliki log eksplisit di controller dilewati untuk menghindari
 * duplikasi (lihat shouldSkip()).
 */
class LogAktivitasMiddleware
{
    /**
     * Menyuntikkan LogAktivitasService untuk pencatatan aktivitas.
     *
     * @param  LogAktivitasService $logger
     */
    public function __construct(
        private LogAktivitasService $logger
    ) {}

    /**
     * Menjalankan request dan mencatat aktivitas bila memenuhi kriteria:
     * method mutasi, user terautentikasi, status response loggable
     * (2xx/3xx atau 403), dan endpoint tidak termasuk yang di-skip.
     *
     * @param  Request  $request
     * @param  Closure  $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'])) {
            $user   = $request->user();
            $status = $response->getStatusCode();

            $loggable = $status < 400 || $status === 403;

            if ($user && $loggable && !$this->shouldSkip($request)) {
                try {
                    $this->logRequest($request, $user, $response);
                } catch (\Throwable $e) {
                    \Log::warning('Gagal mencatat log aktivitas', [
                        'path'   => $request->path(),
                        'method' => $request->method(),
                        'error'  => $e->getMessage(),
                    ]);
                }
            }
        }

        return $response;
    }

    /**
     * Menentukan apakah request harus dilewati dari logging otomatis
     * karena endpoint terkait sudah mencatat log eksplisit di controller.
     *
     * Endpoint yang dilewati meliputi: reset password user, logout dan
     * ubah password auth, modul log aktivitas (mencegah rekursi log
     * terhadap dirinya sendiri), serta seluruh endpoint admin survei.
     *
     * @param  Request $request
     * @return bool
     */
    private function shouldSkip(Request $request): bool
    {
        $path = $request->path();

        if (str_contains($path, '/reset-password')) {
            return true;
        }

        $skipPrefixes = [
            'api/auth/logout',
            'api/auth/change-password',
            'api/admin/log-aktivitas',
            'api/admin/survei',
        ];

        foreach ($skipPrefixes as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Menyusun action dan deskripsi dari request/response lalu
     * mencatatnya melalui service. Jika status 403, deskripsi diberi
     * prefix `[DITOLAK]`. Bila `describeRequest` tidak menghasilkan
     * action, pencatatan dilewati.
     *
     * @param  Request  $request
     * @param  mixed    $user
     * @param  Response $response
     * @return void
     */
    private function logRequest(Request $request, $user, Response $response): void
    {
        [$action, $description] = $this->describeRequest($request, $response);

        if (!$action) {
            return;
        }

        $status = $response->getStatusCode();
        if ($status === 403) {
            $description = '[DITOLAK] ' . $description;
        }

        $this->logger->log($user, $action, $description, [
            'method' => $request->method(),
            'path'   => $request->path(),
            'status' => $status,
        ]);
    }

    /**
     * Menentukan pasangan [action, deskripsi] berdasarkan path, method,
     * dan body response. Mengambil `entityName` dari beberapa field
     * `data` di response untuk menyertakan nama entitas pada deskripsi.
     *
     * Pemetaan mencakup modul: pengaturan, kategori pengaduan, kategori
     * layanan, portal, layanan, dokumen, user, bidang, pengaduan operator,
     * dan pengaduan admin. Jika tidak ada yang cocok, dipakai fallback
     * `unknown.<method>` dengan deskripsi generik.
     *
     * Urutan pengecekan penting: `kategori-pengaduan` dan
     * `kategori-layanan` harus dicek sebelum `pengaduan`/`layanan`
     * agar tidak salah cocok.
     *
     * @param  Request  $request
     * @param  Response $response
     * @return array{0: string|null, 1: string}
     */
    private function describeRequest(Request $request, Response $response): array
    {
        $path   = $request->path();
        $method = $request->method();

        $body       = json_decode($response->getContent(), true) ?? [];
        $entityName = $body['data']['nama']
            ?? $body['data']['nama_kategori']
            ?? $body['data']['nama_jenis']
            ?? $body['data']['nama_bidang']
            ?? $body['data']['judul']
            ?? $body['data']['name']
            ?? '';

        if (str_contains($path, 'pengaturan')) {
            if (str_contains($path, 'running-text')) {
                return [ActivityAction::PENGATURAN_UPDATE, 'Memperbarui running text'];
            }
            if (str_contains($path, 'logo')) {
                return $method === 'DELETE'
                    ? [ActivityAction::PENGATURAN_UPDATE, 'Menghapus logo instansi']
                    : [ActivityAction::PENGATURAN_UPDATE, 'Memperbarui logo instansi'];
            }
            return [ActivityAction::PENGATURAN_UPDATE, 'Memperbarui pengaturan beranda'];
        }

        if (str_contains($path, 'kategori-pengaduan')) {
            if ($method === 'POST')   return [ActivityAction::PENGADUAN_KATEGORI_CREATE, "Menambah kategori pengaduan \"{$entityName}\""];
            if ($method === 'PUT')    return [ActivityAction::PENGADUAN_KATEGORI_UPDATE, "Memperbarui kategori pengaduan \"{$entityName}\""];
            if ($method === 'DELETE') return [ActivityAction::PENGADUAN_KATEGORI_DELETE, 'Menghapus kategori pengaduan'];
        }

        if (str_contains($path, 'kategori-layanan')) {
            if ($method === 'POST')   return [ActivityAction::KATEGORI_LAYANAN_CREATE, "Menambah kategori layanan \"{$entityName}\""];
            if ($method === 'PUT')    return [ActivityAction::KATEGORI_LAYANAN_UPDATE, "Memperbarui kategori layanan \"{$entityName}\""];
            if ($method === 'DELETE') return [ActivityAction::KATEGORI_LAYANAN_DELETE, 'Menghapus kategori layanan'];
        }

        if (str_contains($path, 'portal')) {
            if (str_contains($path, 'toggle-status') && $method === 'PATCH') {
                return [ActivityAction::PORTAL_TOGGLE, 'Mengubah status aplikasi portal'];
            }
            if ($method === 'POST')   return [ActivityAction::PORTAL_CREATE, "Menambah aplikasi portal \"{$entityName}\""];
            if ($method === 'PUT')    return [ActivityAction::PORTAL_UPDATE, "Memperbarui aplikasi portal \"{$entityName}\""];
            if ($method === 'DELETE') return [ActivityAction::PORTAL_DELETE, 'Menghapus aplikasi portal'];
        }

        if (str_contains($path, 'layanan')) {
            if (str_contains($path, '/restore') && $method === 'POST') {
                return [ActivityAction::LAYANAN_RESTORE, 'Memulihkan layanan'];
            }
            if (str_contains($path, 'toggle-status') && $method === 'PATCH') {
                return [ActivityAction::LAYANAN_TOGGLE, 'Mengubah status layanan'];
            }
            if ($method === 'POST')   return [ActivityAction::LAYANAN_CREATE, "Menambah layanan \"{$entityName}\""];
            if ($method === 'PUT')    return [ActivityAction::LAYANAN_UPDATE, "Memperbarui layanan \"{$entityName}\""];
            if ($method === 'DELETE') return [ActivityAction::LAYANAN_DELETE, 'Menghapus layanan'];
        }

        if (str_contains($path, 'dokumen')) {
            if ($method === 'POST')   return [ActivityAction::DOKUMEN_CREATE, 'Mengunggah dokumen'];
            if ($method === 'DELETE') return [ActivityAction::DOKUMEN_DELETE, 'Menghapus dokumen'];
        }

        if (str_contains($path, 'users')) {
            if (str_contains($path, 'toggle-aktif') && $method === 'PATCH') {
                return [ActivityAction::USER_TOGGLE, 'Mengubah status aktif akun'];
            }
            if ($method === 'POST')   return [ActivityAction::USER_CREATE, "Menambah akun \"{$entityName}\""];
            if ($method === 'PUT')    return [ActivityAction::USER_UPDATE, "Memperbarui akun \"{$entityName}\""];
            if ($method === 'DELETE') return [ActivityAction::USER_DELETE, 'Menghapus akun'];
        }

        if (str_contains($path, 'bidang')) {
            if ($method === 'POST')   return [ActivityAction::BIDANG_CREATE, "Menambah bidang \"{$entityName}\""];
            if ($method === 'PUT')    return [ActivityAction::BIDANG_UPDATE, "Memperbarui bidang \"{$entityName}\""];
            if ($method === 'DELETE') return [ActivityAction::BIDANG_DELETE, 'Menghapus bidang'];
        }

        if (str_contains($path, 'operator/pengaduan')) {
            if (str_contains($path, '/baca') && $method === 'POST') {
                return [ActivityAction::PENGADUAN_BACA, 'Membaca pengaduan'];
            }
            if (str_contains($path, '/balas') && $method === 'POST') {
                return [ActivityAction::PENGADUAN_BALAS, 'Membalas pengaduan'];
            }
            if (str_contains($path, '/status') && $method === 'PATCH') {
                return [ActivityAction::PENGADUAN_STATUS, 'Mengubah status pengaduan'];
            }
        }

        if (str_contains($path, 'admin/pengaduan')) {
            if (str_contains($path, '/forward') && $method === 'POST') {
                return [ActivityAction::PENGADUAN_FORWARD, 'Meneruskan pengaduan ke operator'];
            }
        }

        $methodLabel = match ($method) {
            'POST'         => 'Menambah',
            'PUT', 'PATCH' => 'Memperbarui',
            'DELETE'       => 'Menghapus',
            default        => 'Aksi',
        };

        return ['unknown.' . strtolower($method), "{$methodLabel} data via {$path}"];
    }
}