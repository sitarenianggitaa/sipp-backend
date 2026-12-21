<?php

use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\LogAktivitasMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {

            $trustedProxies = array_filter(
            array_map('trim', explode(',', env('TRUSTED_PROXIES', '')))
        );

        $middleware->trustProxies(
            at: $trustedProxies ?: null,
            headers: \Illuminate\Http\Request::HEADER_X_FORWARDED_FOR
                | \Illuminate\Http\Request::HEADER_X_FORWARDED_HOST
                | \Illuminate\Http\Request::HEADER_X_FORWARDED_PORT
                | \Illuminate\Http\Request::HEADER_X_FORWARDED_PROTO
        );
        
        $middleware->api(prepend: [
            \App\Http\Middleware\ForceJsonResponse::class,
            \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
        ]);

        $middleware->alias([
            'role'          => RoleMiddleware::class,
            'log.aktivitas' => LogAktivitasMiddleware::class,
            'password.changed' => \App\Http\Middleware\EnsurePasswordChanged::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {

        $exceptions->shouldRenderJsonWhen(function (Request $request, \Throwable $e) {
            if ($request->is('api/*')) {
                return true;
            }
            return $request->expectsJson();
        });

        // 429 — rate limit (dengan info retry_after dalam Bahasa Indonesia)
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $headers    = $e->getHeaders();
                $retryAfter = (int) ($headers['Retry-After'] ?? 60);

                return response()->json([
                    'message'     => "Terlalu banyak percobaan. Silakan coba lagi dalam {$retryAfter} detik.",
                    'retry_after' => $retryAfter,
                ], 429, $headers);
            }
        });

        // 401 — belum login / token invalid
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Anda harus login terlebih dahulu. Silakan login kembali.',
                ], 401);
            }
        });

        // 403 — tidak punya izin
        $exceptions->render(function (AuthorizationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Anda tidak memiliki izin untuk melakukan aksi ini.',
                ], 403);
            }
        });

        // 404 — model not found
        $exceptions->render(function (ModelNotFoundException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $model = class_basename($e->getModel());

                $labels = [
                    'User'               => 'Akun',
                    'Bidang'             => 'Bidang',
                    'LayananInfo'        => 'Layanan',
                    'DokumenPelayanan'   => 'Dokumen',
                    'KategoriLayanan'    => 'Kategori layanan',
                    'KategoriPengaduan'  => 'Kategori pengaduan',
                    'Pengaduan'          => 'Pengaduan',
                    'PengaduanBalasan'   => 'Balasan pengaduan',
                    'PortalAplikasi'     => 'Aplikasi portal',
                    'PeriodeSurvei'      => 'Periode survei',
                    'Survei'             => 'Responden survei',
                    'SurveiPertanyaan'   => 'Pertanyaan survei',
                    'JenisLayananSurvei' => 'Jenis layanan survei',
                    'LogAktivitas'       => 'Log aktivitas',
                    'LogPenghapusan'     => 'Meta log',
                    'Pengaturan'         => 'Pengaturan',
                ];

                return response()->json([
                    'message' => ($labels[$model] ?? 'Data') . ' tidak ditemukan.',
                ], 404);
            }
        });

        // 404 — endpoint tidak ada
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Endpoint yang Anda akses tidak ditemukan.',
                ], 404);
            }
        });

        // 405 — method HTTP salah
        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Metode HTTP tidak diizinkan untuk endpoint ini.',
                ], 405);
            }
        });

        // 422 — validasi
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Data yang Anda kirim tidak valid. Silakan periksa kembali.',
                    'errors'  => $e->errors(),
                ], 422);
            }
        });

        // 422/500 — QueryException (Duplicate, FK, Not Null)
        $exceptions->render(function (QueryException $e, Request $request) {
            if (!$request->is('api/*') && !$request->expectsJson()) {
                return null;
            }

            $message = $e->getMessage();

            if (str_contains($message, 'Duplicate entry') || str_contains($message, 'uniq_')) {
                return response()->json([
                    'message' => 'Data sudah ada. Tidak bisa ditambahkan.',
                ], 422);
            }

            if (
                str_contains($message, 'foreign key constraint')
                || str_contains($message, 'Cannot delete or update a parent row')
                || str_contains($message, 'Cannot add or update a child row')
            ) {
                return response()->json([
                    'message' => 'Data tidak bisa diproses karena masih terkait dengan data lain.',
                ], 422);
            }

            if (str_contains($message, 'cannot be null')) {
                return response()->json([
                    'message' => 'Ada data wajib yang belum diisi.',
                ], 422);
            }

            return response()->json([
                'message' => 'Terjadi kesalahan pada database. Silakan coba lagi.',
            ], 500);
        });

        // Catch-all 500 — HANYA produksi
        $exceptions->render(function (\Throwable $e, Request $request) {
            if (
                ($request->is('api/*') || $request->expectsJson())
                && !config('app.debug')
            ) {
                return response()->json([
                    'message' => 'Terjadi kesalahan pada server. Silakan coba lagi beberapa saat lagi.',
                ], 500);
            }
        });
    })->create();