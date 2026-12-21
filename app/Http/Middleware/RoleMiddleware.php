<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware untuk membatasi akses berdasarkan role pengguna.
 *
 * Memeriksa keberadaan user terautentikasi, status aktif akun, dan
 * kecocokan role terhadap daftar role yang diizinkan. Menghasilkan
 * 401 jika belum login, 403 jika akun nonaktif atau role tidak cocok,
 * dan meneruskan request bila semua pemeriksaan lolos.
 */
class RoleMiddleware
{
    /**
     * Memvalidasi autentikasi, status aktif akun, dan role pengguna
     * terhadap daftar role yang diizinkan sebelum meneruskan request.
     *
     * @param  Request  $request
     * @param  Closure  $next
     * @param  string   ...$roles
     * @return Response
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'message' => 'Silakan login terlebih dahulu.',
            ], 401);
        }

        if (!$user->is_active) {
            return response()->json([
                'message' => 'Akun tidak aktif. Hubungi Super Admin.',
            ], 403);
        }

        if (!in_array($user->role, $roles)) {
            return response()->json([
                'message' => 'Akses ditolak. Role Anda tidak memiliki izin.',
            ], 403);
        }

        return $next($request);
    }
}