<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blokir akses endpoint terproteksi selama user belum mengganti
 * password default (must_change_password = true).
 *
 * Middleware ini TIDAK dipasang pada route auth (me/logout/change-password)
 * sehingga FE tetap bisa cek sesi, logout, dan  ganti password.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->must_change_password) {
            return response()->json([
                'message' => 'Anda wajib mengganti password default terlebih dahulu.',
                'code'    => 'password_change_required',
            ], 403);
        }

        return $next($request);
    }
}