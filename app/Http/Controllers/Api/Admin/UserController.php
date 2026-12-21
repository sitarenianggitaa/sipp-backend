<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Models\Pengaduan;
use App\Models\User;
use App\Services\LogAktivitasService;
use App\Support\ActivityAction;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Controller untuk mengelola akun pengguna via API admin.
 *
 * Menangani daftar, tambah, ubah, hapus (soft delete), reset password,
 * dan toggle status aktif akun. Beberapa aturan penting:
 * - Password awal (saat create/reset) = 8 digit terakhir NIP dan
 *   `must_change_password` diset true.
 * - Role bersifat immutable (tidak bisa diubah via update).
 * - Superadmin aktif/terakhir tidak boleh dinonaktifkan atau dihapus
 *   jika tidak ada superadmin lain.
 * - Operator yang masih memiliki pengaduan aktif tidak boleh
 *   dipindah bidang, dinonaktifkan, atau dihapus.
 * - Saat soft delete, NIP dimutasi dengan sufiks unik agar NIP asli
 *   bisa dipakai ulang tanpa melanggar unique constraint.
 *
 * Locking strategy (MySQL):
 * - Untuk operasi yang menyentuh user ber-role superadmin, seluruh
 *   baris superadmin dikunci dalam urutan `id` menaik. Ini
 *   men-serialisasi pengecekan "superadmin terakhir" tanpa risiko
 *   deadlock antar dua request konkuren.
 * - Untuk non-superadmin (operator/admin), baris target dikunci plus
 *   baris pengaduan operator saat perlu pengecekan aktifitas.
 */
class UserController extends Controller
{
    public function __construct(
        private LogAktivitasService $logService
    ) {}

    /**
     * GET /api/admin/users
     *
     * Menampilkan daftar user aktif (non-trashed) dengan filter role,
     * status aktif, dan pencarian nama/NIP. Diurutkan berdasarkan
     * prioritas role (superadmin, admin, operator, lainnya) lalu nama,
     * dengan pagination.
     */
    public function index(Request $request): JsonResponse
    {
        $query = User::with('bidang:id,nama_bidang');

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }
        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }
        if ($request->filled('search')) {
            $q = $request->search;
            $query->where(fn($q2) => $q2->where('name', 'like', "%{$q}%")
                                    ->orWhere('nip', 'like', "%{$q}%"));
        }

        $query->orderByRaw("CASE role
            WHEN 'superadmin' THEN 1
            WHEN 'admin' THEN 2
            WHEN 'operator' THEN 3
            ELSE 4 END")
            ->orderBy('name');

        $perPage   = min((int) $request->get('per_page', 50), 200);
        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => collect($paginator->items())->map(fn ($u) => $this->formatUser($u)),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    /**
     * POST /api/admin/users
     *
     * Membuat akun baru. Password di-generate otomatis dari 8 digit
     * terakhir NIP, `must_change_password` diset true, status aktif
     * default true jika tidak dikirim, lalu dicatat ke log aktivitas.
     */
    public function store(StoreUserRequest $request): JsonResponse
    {
        $data = $request->validated();

        $data['password'] = Hash::make(User::defaultPasswordFromNip($data['nip']));
        $data['must_change_password'] = true;
        $data['is_active'] = $data['is_active'] ?? true;

        $user = User::create($data);

        $this->logService->log(
            $request->user(),
            ActivityAction::USER_CREATE,
            "Menambah akun baru: {$user->name} ({$user->role}, NIP {$user->nip})",
            ['user_id' => $user->id, 'nip' => $user->nip, 'role' => $user->role]
        );

        return response()->json([
            'message' => 'Akun berhasil ditambahkan. Password awal: 8 digit terakhir NIP.',
            'data' => $this->formatUser($user->load('bidang:id,nama_bidang')),
        ], 201);
    }

    /**
     * PUT /api/admin/users/{id}
     *
     * Memperbarui akun (nama, NIP, bidang, status aktif). Role diabaikan
     * (immutable) dan password tidak diproses di sini. Ditolak (422) jika
     * menonaktifkan superadmin aktif terakhir, atau jika operator yang
     * masih memiliki pengaduan aktif dipindah bidang / dinonaktifkan.
     *
     * Semua check + update dijalankan dalam satu transaksi dengan
     * lockForUpdate untuk mencegah race condition (mis. dua admin
     * menonaktifkan superadmin aktif terakhir secara bersamaan).
     */
    public function update(UpdateUserRequest $request, string $id): JsonResponse
    {
        $blocked = null;

        try {
            DB::transaction(function () use ($request, $id, &$blocked) {
                $user = $this->lockUserForUpdate($id);
                $data = $request->validated();
                unset($data['role']);

                // Check: menonaktifkan superadmin aktif terakhir.
                if (
                    $user->role === 'superadmin'
                    && $user->is_active
                    && array_key_exists('is_active', $data)
                    && !$data['is_active']
                ) {
                    $others = User::where('role', 'superadmin')
                        ->where('is_active', true)
                        ->where('id', '!=', $user->id)
                        ->count();

                    if ($others === 0) {
                        $blocked = 'Tidak bisa menonaktifkan. Ini Super Admin aktif terakhir.';
                        return;
                    }
                }

                // Check: operator dengan pengaduan aktif (pindah bidang / nonaktif).
                if ($user->role === 'operator') {
                    $needsCheck = false;

                    if (array_key_exists('bidang_id', $data)
                        && $data['bidang_id'] !== $user->bidang_id
                    ) {
                        $needsCheck = true;
                    }
                    if (array_key_exists('is_active', $data)
                        && !$data['is_active']
                        && $user->is_active
                    ) {
                        $needsCheck = true;
                    }

                    if ($needsCheck) {
                        $count = Pengaduan::where('operator_id', $user->id)
                            ->whereIn('status', ['baru_diteruskan', 'diproses', 'menunggu_konfirmasi'])
                            ->lockForUpdate()
                            ->count();

                        if ($count > 0) {
                            $blocked = "Tidak bisa memindahkan bidang atau menonaktifkan operator. " .
                                       "Masih ada {$count} pengaduan aktif.";
                            return;
                        }
                    }
                }

                $user->update($data);

                $this->logService->log(
                    $request->user(),
                    ActivityAction::USER_UPDATE,
                    "Memperbarui akun: {$user->name} (NIP {$user->nip})",
                    ['user_id' => $user->id, 'data' => $data]
                );
            });
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'User tidak ditemukan.'], 404);
        }

        if ($blocked) {
            return response()->json(['message' => $blocked], 422);
        }

        $user = User::with('bidang:id,nama_bidang')->findOrFail($id);

        return response()->json([
            'message' => 'Akun berhasil diperbarui.',
            'data' => $this->formatUser($user),
        ]);
    }

    /**
     * DELETE /api/admin/users/{id}
     *
     * Melakukan soft delete akun. Ditolak jika menghapus akun sendiri,
     * menghapus superadmin terakhir, atau menghapus operator yang masih
     * memiliki pengaduan aktif. Sebelum soft delete, seluruh token
     * dihapus dan NIP dimutasi dengan sufiks unik agar NIP asli dapat
     * dipakai ulang tanpa bentrok unique constraint.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        if ($id === $request->user()->id) {
            return response()->json(['message' => 'Tidak bisa menghapus akun sendiri.'], 422);
        }

        $blocked = null;

        try {
            DB::transaction(function () use ($request, $id, &$blocked) {
                $user = $this->lockUserForUpdate($id);
                $originalNip  = $user->nip;
                $originalName = $user->name;

                // Check: superadmin terakhir.
                if ($user->role === 'superadmin') {
                    $others = User::where('role', 'superadmin')
                        ->where('id', '!=', $user->id)
                        ->count();

                    if ($others === 0) {
                        $blocked = 'Tidak bisa menghapus Super Admin terakhir.';
                        return;
                    }
                }

                // Check: operator dengan pengaduan aktif.
                if ($user->role === 'operator') {
                    $count = Pengaduan::where('operator_id', $user->id)
                        ->whereIn('status', ['baru_diteruskan', 'diproses', 'menunggu_konfirmasi'])
                        ->lockForUpdate()
                        ->count();

                    if ($count > 0) {
                        $blocked = "Tidak bisa menghapus operator. Masih ada {$count} pengaduan aktif.";
                        return;
                    }
                }

                $user->tokens()->delete();
                $user->update([
                    'nip' => $originalNip . '_deleted_' . uniqid(),
                ]);
                $user->delete();

                $this->logService->log(
                    $request->user(),
                    ActivityAction::USER_DELETE,
                    "Menghapus akun (soft delete): {$originalName} (NIP {$originalNip})",
                    ['user_id' => $id, 'nip_asli' => $originalNip]
                );
            });
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'User tidak ditemukan.'], 404);
        }

        if ($blocked) {
            return response()->json(['message' => $blocked], 422);
        }

        return response()->json(['message' => 'Akun berhasil dihapus (soft delete).']);
    }

    /**
     * POST /api/admin/users/{id}/reset-password
     *
     * Mereset password user ke default (8 digit terakhir NIP) dan
     * menetapkan `must_change_password` true, serta mencabut seluruh
     * token agar user harus login ulang. Aksi dicatat ke log aktivitas.
     */
    public function resetPassword(Request $request, string $id): JsonResponse
    {
        $user = User::findOrFail($id);

        $newPassword = User::defaultPasswordFromNip($user->nip);

        DB::transaction(function () use ($user, $newPassword) {
            $user->update([
                'password' => Hash::make($newPassword),
                'must_change_password' => true,
            ]);
            $user->tokens()->delete();
        });

        $this->logService->log(
            $request->user(),
            ActivityAction::USER_RESET_PASSWORD,
            "Reset password ke default untuk: {$user->name} (NIP {$user->nip})",
            ['user_id' => $user->id, 'nip' => $user->nip]
        );

        return response()->json([
            'message' => 'Password berhasil direset ke 8 digit terakhir NIP. User wajib ganti saat login berikutnya.',
        ]);
    }

    /**
     * PATCH /api/admin/users/{id}/toggle-aktif
     *
     * Membalik status aktif akun. Ditolak jika menonaktifkan akun sendiri,
     * menonaktifkan superadmin aktif terakhir, atau menonaktifkan operator
     * yang masih memiliki pengaduan aktif. Saat dinonaktifkan, seluruh
     * token user dicabut.
     */
    public function toggleAktif(Request $request, string $id): JsonResponse
    {
        if ($id === $request->user()->id) {
            return response()->json(['message' => 'Tidak bisa menonaktifkan akun sendiri.'], 422);
        }

        $blocked   = null;
        $newStatus = null;

        try {
            DB::transaction(function () use ($request, $id, &$blocked, &$newStatus) {
                $user = $this->lockUserForUpdate($id);

                // Hanya perlu check bila sedang menonaktifkan (status
                // aktif saat ini). Aktivasi selalu boleh.
                if ($user->is_active) {
                    if ($user->role === 'superadmin') {
                        $others = User::where('role', 'superadmin')
                            ->where('is_active', true)
                            ->where('id', '!=', $user->id)
                            ->count();

                        if ($others === 0) {
                            $blocked = 'Tidak bisa menonaktifkan Super Admin aktif terakhir.';
                            return;
                        }
                    }

                    if ($user->role === 'operator') {
                        $count = Pengaduan::where('operator_id', $user->id)
                            ->whereIn('status', ['baru_diteruskan', 'diproses', 'menunggu_konfirmasi'])
                            ->lockForUpdate()
                            ->count();

                        if ($count > 0) {
                            $blocked = "Tidak bisa menonaktifkan operator. Masih ada {$count} pengaduan aktif.";
                            return;
                        }
                    }
                }

                $newStatus = !$user->is_active;
                $user->update(['is_active' => $newStatus]);

                if (!$newStatus) {
                    $user->tokens()->delete();
                }

                $this->logService->log(
                    $request->user(),
                    ActivityAction::USER_TOGGLE,
                    "Mengubah status aktif akun: {$user->name} → " . ($newStatus ? 'aktif' : 'nonaktif'),
                    ['user_id' => $id, 'is_active' => $newStatus]
                );
            });
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'User tidak ditemukan.'], 404);
        }

        if ($blocked) {
            return response()->json(['message' => $blocked], 422);
        }

        $user = User::with('bidang:id,nama_bidang')->findOrFail($id);

        return response()->json([
            'message' => $newStatus ? 'Akun diaktifkan.' : 'Akun dinonaktifkan.',
            'data' => $this->formatUser($user),
        ]);
    }

    /**
     * Mengunci baris user untuk UPDATE dalam transaksi yang sedang aktif.
     *
     * Untuk target ber-role superadmin: seluruh baris superadmin dikunci
     * dalam urutan `id` menaik. Ini men-serialisasi pengecekan "superadmin
     * terakhir" antar request konkuren tanpa risiko deadlock (dua request
     * akan selalu memperoleh lock dalam urutan yang sama).
     *
     * Untuk target non-superadmin (operator/admin): hanya baris target
     * yang dikunci. Tidak ada race antar operasi pada user berbeda.
     *
     * @param  string $id
     * @return User
     *
     * @throws ModelNotFoundException
     */
    private function lockUserForUpdate(string $id): User
    {
        // Peek role dulu (role immutable — safe tanpa lock) untuk
        // menentukan strategi penguncian.
        $target = User::findOrFail($id);

        if ($target->role === 'superadmin') {
            $locked = User::where('role', 'superadmin')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            return $locked->firstWhere('id', $id)
                ?? throw (new ModelNotFoundException)->setModel(User::class, [$id]);
        }

        return User::whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Memformat satu User menjadi array response, termasuk data bidang
     * dan timestamp ISO8601.
     */
    private function formatUser(User $user): array
    {
        return [
            'id'                   => $user->id,
            'nip'                  => $user->nip,
            'name'                 => $user->name,
            'role'                 => $user->role,
            'bidang_id'            => $user->bidang_id,
            'bidang'               => $user->bidang ? [
                'id'          => $user->bidang->id,
                'nama_bidang' => $user->bidang->nama_bidang,
            ] : null,
            'is_active'            => $user->is_active,
            'must_change_password' => (bool) $user->must_change_password,
            'last_login_at'        => $user->last_login_at?->toIso8601String(),
            'created_at'           => $user->created_at?->toIso8601String(),
            'updated_at'           => $user->updated_at?->toIso8601String(),
        ];
    }
}