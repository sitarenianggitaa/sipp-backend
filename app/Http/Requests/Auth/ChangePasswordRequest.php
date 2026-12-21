<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * FormRequest untuk validasi permintaan ubah password pengguna.
 *
 * Memvalidasi input `current_password` (password lama) dan `password`
 * (password baru beserta konfirmasinya). 
 * 
 * Aturan utama:
 * - `current_password` wajib diisi dan berupa string.
 * - `password` wajib, string, harus sama dengan field konfirmasi
 *   (`password_confirmation`), harus berbeda dari `current_password`,
 *   serta memenuhi kebijakan minimal 8 karakter yang mengandung huruf,
 *   angka, dan simbol.
 *
 * Otorisasi request ini selalu diizinkan di level FormRequest; proteksi
 * akses sebenarnya ditangani oleh middleware `auth:sanctum` pada route.
 */

class ChangePasswordRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Selalu mengembalikan `true` karena proteksi autentikasi sudah
     * diterapkan pada level route (middleware `auth:sanctum`), bukan
     * pada FormRequest ini.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Mendefinisikan aturan validasi untuk permintaan ubah password.
     *
     * - `current_password` : wajib, string.
     * - `password`         : wajib, string, harus sama dengan field
     *   konfirmasi (`confirmed` → `password_confirmation`), harus
     *   berbeda dari `current_password`, dan memenuhi kebijakan
     *   `Password::min(8)->letters()->numbers()->symbols()`.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'password' => [
                'required', 'string', 'max:100', 'confirmed', 'different:current_password',
                Password::min(8)->letters()->numbers()->symbols(),
            ],
        ];
    }

/**
 * Mendefinisikan pesan error kustom untuk aturan validasi.
 * 
 * @return array<string, string>
 */
public function messages(): array
{
    return [
        'current_password.required' => 'Password lama wajib diisi.',
        'password.required' => 'Password baru wajib diisi.',
        'password.min' => 'Password minimal 8 karakter.',
        'password.max' => 'Password maksimal 100 karakter.',
        'password.confirmed' => 'Konfirmasi password tidak cocok.',
        'password.different' => 'Password baru harus berbeda dari password lama.',
    ];
}
}