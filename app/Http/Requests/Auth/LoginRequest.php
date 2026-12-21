<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FormRequest untuk validasi permintaan login pengguna.
 *
 * Memvalidasi input kredensial login berupa `nip` (NIP pengguna) dan
 * `password`. Aturan utama:
 * - `nip`      : wajib diisi, berupa string, maksimal 20 karakter.
 * - `password` : wajib diisi, berupa string, maksimal 100 karakter.
 *
 * Otorisasi request ini selalu diizinkan di level FormRequest, karena
 * endpoint login memang bersifat publik (tidak memerlukan autentikasi
 * terlebih dahulu).
 */
class LoginRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Selalu mengembalikan `true` karena endpoint login bersifat publik
     * dan belum memerlukan autentikasi.
     *
     * @return bool
     */
    public function authorize(): bool { return true; }

    /**
     * Mendefinisikan aturan validasi untuk permintaan login.
     *
     * - `nip`      : wajib, string, maksimal 20 karakter.
     * - `password` : wajib, string, maksimal 100 karakter.
     *
     * Batas panjang maksimum mencegah input berukuran berlebihan
     * sebelum diproses lebih lanjut oleh AuthController@login.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'nip' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom untuk aturan validasi.
     *
     * Menyediakan pesan berbahasa Indonesia untuk field yang wajib:
     * - `nip.required`      : NIP wajib diisi.
     * - `password.required` : Password wajib diisi.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nip.required' => 'NIP wajib diisi.',
            'password.required' => 'Password wajib diisi.',
        ];
    }
}