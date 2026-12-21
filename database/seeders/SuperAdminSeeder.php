<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeder untuk membuat akun superadmin pertama.
 *
 * Sifat: idempotent — aman dijalankan berkali-kali. Jika superadmin
 * dengan NIP yang sama sudah ada, tidak akan membuat duplikat.
 *
 * Kredensial diambil dari .env:
 * - SEED_SUPERADMIN_NIP      : 18 digit NIP (default: 199001012020011001)
 * - SEED_SUPERADMIN_NAME     : nama lengkap (default: Super Admin)
 * - SEED_SUPERADMIN_PASSWORD : password awal (WAJIB diisi di .env untuk prod)
 *
 * `must_change_password` diset true agar superadmin wajib ganti password
 * saat login pertama kali.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $nip  = env('SEED_SUPERADMIN_NIP', '199001012020011001');
        $name = env('SEED_SUPERADMIN_NAME', 'Super Admin');
        $password = env('SEED_SUPERADMIN_PASSWORD');

        // Validasi NIP 18 digit
        if (!preg_match('/^[0-9]{18}$/', $nip)) {
            throw new \RuntimeException(
                "SEED_SUPERADMIN_NIP harus 18 digit angka. Diberikan: '{$nip}'"
            );
        }

        // Password: dari env, atau fallback ke 8 digit terakhir NIP
        if (empty($password)) {
            $password = User::defaultPasswordFromNip($nip);
            $this->command->warn(
                'SEED_SUPERADMIN_PASSWORD tidak di-set. Memakai default: 8 digit terakhir NIP.'
            );
        }

        // Idempotent: kalau NIP sudah ada (termasuk yang di-soft-delete),
        // update ke superadmin aktif, atau skip.
        $user = User::withTrashed()->where('nip', $nip)->first();

        if ($user) {
            $this->command->info(
                "Superadmin dengan NIP {$nip} sudah ada (nama: {$user->name}). " .
                "Tidak ada perubahan. Gunakan force atau hapus manual jika perlu reset."
            );
            return;
        }

        $user = User::create([
            'nip'                  => $nip,
            'name'                 => $name,
            'password'             => Hash::make($password),
            'role'                 => 'superadmin',
            'bidang_id'            => null, // superadmin tidak butuh bidang
            'is_active'            => true,
            'must_change_password' => true,
        ]);

        $this->command->info('==================================================');
        $this->command->info('Superadmin berhasil dibuat.');
        $this->command->info('==================================================');
        $this->command->info("NIP    : {$user->nip}");
        $this->command->info("Nama   : {$user->name}");
        $this->command->info("Role   : {$user->role}");
        $this->command->info("Password awal: (lihat .env SEED_SUPERADMIN_PASSWORD)");
        $this->command->info('WAJIB ganti password saat login pertama.');
        $this->command->info('==================================================');
    }
}