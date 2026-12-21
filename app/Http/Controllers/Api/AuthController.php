<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\LogAktivitasService;
use App\Support\ActivityAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Controller autentikasi API (login, logout, me, ubah password).
 *
 * Login dilindungi dua lapis rate limiter (per IP dan per NIP+IP),
 * mitigasi timing attack via dummy hash saat NIP tidak ditemukan, dan
 * pencatatan log aktivitas untuk setiap percobaan login, logout, serta
 * perubahan password.
 */

class AuthController extends Controller
{
    private static ?string $dummyHash = null;

    /**
     * Menyuntikkan LogAktivitasService untuk pencatatan aksi autentikasi.
     *
     * @param  LogAktivitasService $logService
     */
    public function __construct(
        private LogAktivitasService $logService
    ) {}

    /**
     * POST /api/auth/login
     *
     * Memproses login dengan dua lapis rate limiter: per IP (anti password
     * spraying, 30 percobaan/menit) dan per NIP+IP (anti brute-force akun,
     * 5 percobaan/menit). Saat NIP tidak ditemukan, `Hash::check` tetap
     * dijalankan terhadap dummy hash untuk mitigasi timing attack. Jika
     * berhasil, `last_login_at` diperbarui secara quiet, token baru dibuat,
     * dan aktivitas dicatat ke log.
     *
     * @param  LoginRequest $request
     * @return JsonResponse
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $data  = $request->validated();
        $ip    = $request->ip();
        $nip   = $data['nip'];

        $ipKey  = 'login:ip:'  . $ip;
        $nipKey = 'login:nip:' . $nip . '|' . $ip;

        if (RateLimiter::tooManyAttempts($ipKey, 30)) {
            $secs = RateLimiter::availableIn($ipKey);
            return response()->json([
                'message'     => "Terlalu banyak percobaan login dari IP ini. Coba lagi dalam {$secs} detik.",
                'retry_after' => $secs,
            ], 429)->header('Retry-After', (string) $secs);
        }

        if (RateLimiter::tooManyAttempts($nipKey, 5)) {
            $secs = RateLimiter::availableIn($nipKey);
            return response()->json([
                'message'     => "Terlalu banyak percobaan untuk NIP ini. Coba lagi dalam {$secs} detik.",
                'retry_after' => $secs,
            ], 429)->header('Retry-After', (string) $secs);
        }

        $user = User::where('nip', $nip)->first();

        if (!$user || !Hash::check($data['password'], $user->password)) {
            if (!$user) {
                Hash::check($data['password'], self::dummyHash());
            }

            RateLimiter::hit($ipKey, 60);
            RateLimiter::hit($nipKey, 60);

            $this->logService->log(
                null,
                ActivityAction::AUTH_LOGIN_FAILED,
                "Login GAGAL - NIP: {$nip}",
                [
                    'nip'         => $nip,
                    'user_exists' => $user !== null,
                    'reason'      => !$user ? 'user_not_found' : 'wrong_password',
                    'ip'          => $ip,
                    'user_agent'  => $request->userAgent(),
                ]
            );

            throw ValidationException::withMessages([
                'nip' => ['NIP atau password salah.'],
            ]);
        }

        if (!$user->is_active) {
            RateLimiter::hit($ipKey, 60);

            $this->logService->log(
                null,
                ActivityAction::AUTH_LOGIN_FAILED,
                "Login GAGAL - akun nonaktif: NIP {$user->nip}",
                [
                    'nip'        => $user->nip,
                    'user_id'    => $user->id,
                    'reason'     => 'account_inactive',
                    'ip'         => $ip,
                    'user_agent' => $request->userAgent(),
                ]
            );

            return response()->json([
                'message' => 'Akun tidak aktif. Hubungi Super Admin.',
            ], 403);
        }

        RateLimiter::clear($ipKey);
        RateLimiter::clear($nipKey);

        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        $newToken = $user->createToken('auth-token');

        $this->logService->log(
            $user,
            ActivityAction::AUTH_LOGIN_SUCCESS,
            "Login berhasil: {$user->name} ({$user->role})",
            [
                'user_id'    => $user->id,
                'nip'        => $user->nip,
                'role'       => $user->role,
                'token_id'   => $newToken->accessToken->id,
                'ip'         => $ip,
                'user_agent' => $request->userAgent(),
            ]
        );

        return response()->json([
            'message' => 'Login berhasil',
            'data'    => [
                'user'                 => $this->formatUser($user),
                'token'                => $newToken->plainTextToken,
                'token_type'           => 'Bearer',
                'must_change_password' => $user->must_change_password,
            ],
        ]);
    }

    /**
     * GET /api/auth/me
     *
     * Menampilkan data user yang sedang terautentikasi.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->formatUser($request->user()),
        ]);
    }

    /**
     * POST /api/auth/logout
     *
     * Mencatat aktivitas logout, lalu menghapus token akses yang sedang
     * digunakan.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        $this->logService->log(
            $user,
            ActivityAction::AUTH_LOGOUT,
            "Logout: {$user->name} ({$user->role})",
            [
                'user_id'    => $user->id,
                'nip'        => $user->nip,
                'role'       => $user->role,
                'ip'         => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]
        );

        $user->currentAccessToken()->delete();

        return response()->json(['message' => 'Logout berhasil']);
    }

    /**
     * POST /api/auth/change-password
     *
     * Mengubah password user. Ditolak bila password lama salah; pada
     * keberhasilan, `must_change_password` diset false, seluruh token
     * kecuali token saat ini dicabut, dan aktivitas dicatat ke log.
     *
     * @param  ChangePasswordRequest $request
     * @return JsonResponse
     */
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        if (!Hash::check($data['current_password'], $user->password)) {
            $this->logService->log(
                $user,
                ActivityAction::AUTH_PASSWORD_CHANGE_FAILED,
                'Gagal mengubah password - password lama salah',
                ['user_id' => $user->id, 'ip' => $request->ip()]
            );

            throw ValidationException::withMessages([
                'current_password' => ['Password lama tidak sesuai.'],
            ]);
        }

        $user->update([
            'password'             => Hash::make($data['password']),
            'must_change_password' => false,
        ]);

        $currentTokenId = $request->user()->currentAccessToken()->id;
        $user->tokens()->where('id', '!=', $currentTokenId)->delete();

        $this->logService->log(
            $user,
            ActivityAction::AUTH_PASSWORD_CHANGE,
            'Mengubah password akun sendiri',
            [
                'user_id'              => $user->id,
                'ip'                   => $request->ip(),
                'other_tokens_revoked' => true,
            ]
        );

        return response()->json([
            'message' => 'Password berhasil diubah.',
        ]);
    }

    /**
     * Memformat data User untuk response autentikasi, termasuk data bidang.
     *
     * @param  User $user
     * @return array
     */
    private function formatUser(User $user): array
    {
        return [
            'id'                   => $user->id,
            'nip'                  => $user->nip,
            'name'                 => $user->name,
            'role'                 => $user->role,
            'bidang_id'            => $user->bidang_id,
            'is_active'            => $user->is_active,
            'must_change_password' => (bool) $user->must_change_password,
            'last_login_at'        => $user->last_login_at,
            'bidang'               => $user->bidang ? [
                'id'          => $user->bidang->id,
                'nama_bidang' => $user->bidang->nama_bidang,
            ] : null,
        ];
    }

    /**
     * Menghasilkan (dan menyimpan sementara) hash dummy untuk mitigasi
     * timing attack saat NIP tidak ditemukan. Nilainya di-cache per proses
     * dengan cost bcrypt sesuai konfigurasi.
     *
     * @return string
     */
    private static function dummyHash(): string
    {
        return self::$dummyHash ??= Hash::make(Str::random(32));
    }
}