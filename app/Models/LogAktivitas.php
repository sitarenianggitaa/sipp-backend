<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class LogAktivitas extends Model
{
    use HasUuids, SoftDeletes;

    protected $table = 'log_aktivitas';

    protected $fillable = [
        'admin_id',
        'admin_name',
        'admin_role',
        'action',
        'description',
        'data',
        'deleted_by',
        'deletion_reason',
    ];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public function admin()
    {
        return $this->belongsTo(User::class, 'admin_id')->withTrashed();
    }

    public function deletedBy()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function scopeAktif($query)
    {
        return $query->whereNull('deleted_at');
    }

    public function scopeArsip($query)
    {
        return $query->onlyTrashed();
    }

    // Prefix action → nama modul (untuk filter UI).
    public static function modulDariAction(string $action): string
    {
        $prefix = explode('.', $action)[0] ?? 'lainnya';

        return match ($prefix) {
            'auth'                                   => 'Auth',
            'pengaturan'                             => 'Pengaturan',
            'portal'                                 => 'Portal',
            'layanan', 'dokumen', 'kategori_layanan' => 'Layanan',
            'pengaduan'                              => 'Pengaduan',
            'survei'                                 => 'Survei',
            'user', 'bidang'                         => 'Akun',
            'log'                                    => 'Log',
            'tracking'                               => 'Tracking',
            default                                  => 'Lainnya',
        };
    }

    // Last segment action → verb (dengan pengecualian export & password).
    public static function verbDariAction(string $action): string
    {
        if (str_contains($action, '.export.')) {
            return 'export';
        }

        if (str_contains($action, '.password.')) {
            if (str_ends_with($action, '.change'))  return 'change';
            if (str_ends_with($action, '.failed'))  return 'failed';
        }

        $parts = explode('.', $action);
        $last  = end($parts) ?: '';

        return match ($last) {
            'create'                  => 'create',
            'update'                  => 'update',
            'delete'                  => 'delete',
            'restore'                 => 'restore',
            'force_delete'            => 'force_delete',
            'toggle', 'toggle_status' => 'toggle',
            'login', 'success'        => 'login',
            'logout'                  => 'logout',
            'failed'                  => 'failed',
            'clone'                   => 'clone',
            'forward'                 => 'forward',
            'balas'                   => 'balas',
            'baca'                    => 'baca',
            'status'                  => 'status',
            'aktifkan'                => 'aktifkan',
            'nonaktifkan'             => 'nonaktifkan',
            default                   => 'other',
        };
    }

    // Verb → label ramah pengguna (Bahasa Indonesia).
    public static function labelDariAction(string $action): string
    {
        $verb = self::verbDariAction($action);

        return match ($verb) {
            'create'        => 'Menambahkan',
            'update'        => 'Mengubah',
            'delete'        => 'Menghapus',
            'restore'       => 'Memulihkan',
            'force_delete'  => 'Hapus Permanen',
            'toggle'        => 'Ubah Status',
            'login'         => 'Login',
            'logout'        => 'Logout',
            'failed'        => 'Gagal',
            'forgot'        => 'Lupa Password',
            'reset'         => 'Reset Password',
            'change'        => 'Ubah Password',
            'clone'         => 'Salin',
            'forward'       => 'Teruskan',
            'balas'         => 'Balas',
            'baca'          => 'Baca',
            'status'        => 'Ubah Status',
            'export'        => 'Ekspor',
            'aktifkan'      => 'Aktifkan',
            'nonaktifkan'   => 'Nonaktifkan',
            default         => 'Aksi Lainnya',
        };
    }
}