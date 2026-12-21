<?php

namespace App\Http\Requests\Pengaturan;

use App\Http\Requests\Concerns\HasNameRegex;
use Illuminate\Foundation\Http\FormRequest;

/**
 * FormRequest untuk validasi pembaruan pengaturan aplikasi.
 *
 * Membatasi akses ke pengguna dengan peran admin atau superadmin.
 * Menangani validasi field:
 * - Kontak (alamat, telepon, email, jam) — semua opsional.
 * - Beranda (jumlah pegawai, toggle kartu) — opsional.
 * - Kepala badan (nama, NIP, jabatan, pangkat) — opsional.
 *
 * Nama kepala badan divalidasi dengan regex nama orang dari trait
 * `HasNameRegex` agar hanya berisi huruf, spasi, dan tanda baca umum.
 * Field lain memakai aturan tipe dan batas panjang yang sesuai.
 */
class UpdatePengaturanRequest extends FormRequest
{
    use HasNameRegex;

    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya pengguna dengan peran `superadmin` atau `admin` yang
     * diperbolehkan memperbarui pengaturan.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->hasRole('superadmin', 'admin');
    }

    /**
     * Mendefinisikan aturan validasi untuk pembaruan pengaturan.
     *
     * Semua field bersifat opsional (`nullable`). Aturan per grup:
     * - Kontak: string dengan batas panjang, email harus format valid.
     * - Beranda: jumlah pegawai integer 1–999999, toggle kartu boolean.
     * - Kepala badan: nama dengan regex nama orang, field lain string
     *   dengan batas panjang masing-masing.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'kontak_alamat'  => ['nullable', 'string', 'max:500'],
            'kontak_telepon' => ['nullable', 'string', 'max:50'],
            'kontak_email'   => ['nullable', 'email', 'max:255'],
            'kontak_jam'     => ['nullable', 'string', 'max:255'],

            'jumlah_pegawai'  => ['nullable', 'integer', 'min:1', 'max:999999'],
            'kartu_pengaduan' => ['nullable', 'boolean'],
            'kartu_survei'    => ['nullable', 'boolean'],
            'kartu_pegawai'   => ['nullable', 'boolean'],
            'kartu_kontak'    => ['nullable', 'boolean'],

            'kepala_badan_nama' => [
                'nullable', 'string', 'max:255',
                'regex:' . $this->namaOrangRegex(),
            ],
            'kepala_badan_nip'     => ['nullable', 'string', 'max:50'],
            'kepala_badan_jabatan' => ['nullable', 'string', 'max:500'],
            'kepala_badan_pangkat' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom untuk aturan validasi.
     *
     * Hanya menyediakan pesan untuk aturan yang memerlukan penjelasan
     * tambahan: format email kontak, tipe/rentang jumlah pegawai, dan
     * regex nama kepala badan. Field lain memakai pesan default Laravel.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kontak_email.email'         => 'Format email kontak tidak valid.',
            'jumlah_pegawai.integer'     => 'Jumlah pegawai harus berupa angka.',
            'jumlah_pegawai.min'         => 'Jumlah pegawai minimal 1.',
            'jumlah_pegawai.max'         => 'Jumlah pegawai maksimal 999999.',
            'kepala_badan_nama.regex'    => 'Nama kepala badan hanya boleh berisi huruf, spasi, dan tanda baca umum.',
        ];
    }
}