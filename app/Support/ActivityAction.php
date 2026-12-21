<?php

namespace App\Support;

/**
 * Single source of truth untuk seluruh action string pada tabel activity_logs.
 *
 * Setiap konstanta merepresentasikan aksi yang dapat dicatat oleh sistem,
 * dengan format `{modul}.{entity}.{verb}` (contoh: `pengaduan.forward`,
 * `survei.periode.create`). Konstanta di kelas ini harus selalu
 * mencerminkan route/endpoint yang masih aktif; jika sebuah route dihapus,
 * konstanta terkait juga harus dihapus agar tidak ada developer baru yang
 * menggunakan action untuk route yang sudah tidak ada.
 *
 * Pengelompokan modul yang digunakan pada helper `modulPrefixes()`:
 * - Auth       : autentikasi (login, logout, ubah password)
 * - Pengaturan : pengaturan umum/beranda/aset
 * - Portal     : aplikasi portal
 * - Layanan    : layanan, dokumen, kategori layanan
 * - Pengaduan  : kategori pengaduan, forward, baca, balas, status, feedback
 * - Survei     : periode, pertanyaan, jenis layanan, responden, export
 * - Akun       : user dan bidang
 * - Log        : log aktivitas
 * - Tracking   : tracking (jika ada)
 */

final class ActivityAction
{
    // =========================================================
    // AUTH
    // =========================================================
    public const AUTH_LOGIN_SUCCESS          = 'auth.login.success';
    public const AUTH_LOGIN_FAILED           = 'auth.login.failed';
    public const AUTH_LOGOUT                 = 'auth.logout';
    public const AUTH_PASSWORD_CHANGE        = 'auth.password.change';
    public const AUTH_PASSWORD_CHANGE_FAILED = 'auth.password.change.failed';

    // =========================================================
    // PENGATURAN
    // =========================================================
    public const PENGATURAN_UPDATE = 'pengaturan.update';

    // =========================================================
    // PORTAL
    // =========================================================
    public const PORTAL_CREATE = 'portal.create';
    public const PORTAL_UPDATE = 'portal.update';
    public const PORTAL_DELETE = 'portal.delete';
    public const PORTAL_TOGGLE = 'portal.toggle';

    // =========================================================
    // KATEGORI LAYANAN
    // =========================================================
    public const KATEGORI_LAYANAN_CREATE = 'kategori_layanan.create';
    public const KATEGORI_LAYANAN_UPDATE = 'kategori_layanan.update';
    public const KATEGORI_LAYANAN_DELETE = 'kategori_layanan.delete';

    // =========================================================
    // LAYANAN
    // =========================================================
    public const LAYANAN_CREATE = 'layanan.create';
    public const LAYANAN_UPDATE = 'layanan.update';
    public const LAYANAN_DELETE = 'layanan.delete';
    public const LAYANAN_TOGGLE = 'layanan.toggle';
    public const LAYANAN_RESTORE = 'layanan.restore';

    // =========================================================
    // DOKUMEN
    // =========================================================
    public const DOKUMEN_CREATE = 'dokumen.create';
    public const DOKUMEN_DELETE = 'dokumen.delete';

    // =========================================================
    // USER / AKUN
    // =========================================================
    public const USER_CREATE         = 'user.create';
    public const USER_UPDATE         = 'user.update';
    public const USER_DELETE         = 'user.delete';
    public const USER_TOGGLE         = 'user.toggle';
    public const USER_RESET_PASSWORD = 'user.reset_password';

    // =========================================================
    // BIDANG
    // =========================================================
    public const BIDANG_CREATE = 'bidang.create';
    public const BIDANG_UPDATE = 'bidang.update';
    public const BIDANG_DELETE = 'bidang.delete';

    // =========================================================
    // PENGADUAN
    // =========================================================
    public const PENGADUAN_KATEGORI_CREATE = 'pengaduan.kategori.create';
    public const PENGADUAN_KATEGORI_UPDATE = 'pengaduan.kategori.update';
    public const PENGADUAN_KATEGORI_DELETE = 'pengaduan.kategori.delete';

    public const PENGADUAN_FORWARD = 'pengaduan.forward';
    public const PENGADUAN_BACA    = 'pengaduan.baca';
    public const PENGADUAN_BALAS   = 'pengaduan.balas';
    public const PENGADUAN_STATUS  = 'pengaduan.status';

    public const PENGADUAN_FEEDBACK_CREATE = 'pengaduan.feedback.create';

    // =========================================================
    // SURVEI — PERIODE
    // =========================================================
    public const SURVEI_PERIODE_CREATE      = 'survei.periode.create';
    public const SURVEI_PERIODE_SETUP_TAHUN = 'survei.periode.setup_tahun';
    public const SURVEI_PERIODE_UPDATE      = 'survei.periode.update';
    public const SURVEI_PERIODE_DELETE      = 'survei.periode.delete';
    public const SURVEI_PERIODE_AKTIFKAN    = 'survei.periode.aktifkan';
    public const SURVEI_PERIODE_NONAKTIFKAN = 'survei.periode.nonaktifkan';

    // =========================================================
    // SURVEI — PERTANYAAN
    // =========================================================
    public const SURVEI_PERTANYAAN_CREATE = 'survei.pertanyaan.create';
    public const SURVEI_PERTANYAAN_UPDATE = 'survei.pertanyaan.update';
    public const SURVEI_PERTANYAAN_DELETE = 'survei.pertanyaan.delete';
    public const SURVEI_PERTANYAAN_TOGGLE = 'survei.pertanyaan.toggle_status';
    public const SURVEI_PERTANYAAN_CLONE  = 'survei.pertanyaan.clone';

    // =========================================================
    // SURVEI — JENIS LAYANAN
    // =========================================================
    public const SURVEI_JENIS_LAYANAN_CREATE = 'survei.jenis_layanan.create';
    public const SURVEI_JENIS_LAYANAN_UPDATE = 'survei.jenis_layanan.update';
    public const SURVEI_JENIS_LAYANAN_DELETE = 'survei.jenis_layanan.delete';
    public const SURVEI_JENIS_LAYANAN_TOGGLE = 'survei.jenis_layanan.toggle_status';

    // =========================================================
    // SURVEI — RESPONDEN
    // Restore & force-delete sudah dihapus. Hanya tersisa soft delete.
    // =========================================================
    public const SURVEI_RESPONDEN_DELETE = 'survei.responden.delete';
    public const SURVEI_RESPONDEN_RESTORE = 'survei.responden.restore';

    // =========================================================
    // SURVEI — EXPORT
    // =========================================================
    public const SURVEI_EXPORT_EXCEL = 'survei.export.excel';
    public const SURVEI_EXPORT_PDF   = 'survei.export.pdf';

    // =========================================================
    // HELPER
    // =========================================================

    // /**
    //  * Mengembalikan pemetaan nama modul ke daftar prefix action.
    //  *
    //  * Pemetaan ini dipakai untuk kebutuhan filter log aktivitas berdasarkan
    //  * modul. Setiap entri berisi nama modul sebagai key dan array prefix
    //  * action (string) sebagai value. Sebuah action dianggap termasuk modul
    //  * tertentu jika diawali oleh salah satu prefix pada daftar tersebut.
    //  *
    //  * Contoh: modul `Layanan` mencakup prefix `layanan`, `dokumen`, dan
    //  * `kategori_layanan`, sehingga action seperti `layanan.create`,
    //  * `dokumen.delete`, atau `kategori_layanan.update` akan terkelompok
    //  * ke modul `Layanan`.
    //  *
    //  * @return array<string, array<int, string>>
    //  */
    public static function modulPrefixes(): array
    {
        return [
            'Auth'       => ['auth'],
            'Pengaturan' => ['pengaturan'],
            'Portal'     => ['portal'],
            'Layanan'    => ['layanan', 'dokumen', 'kategori_layanan'],
            'Pengaduan'  => ['pengaduan'],
            'Survei'     => ['survei'],
            'Akun'       => ['user', 'bidang'],
            'Log'        => ['log'],
            'Tracking'   => ['tracking'],
        ];
    }
}