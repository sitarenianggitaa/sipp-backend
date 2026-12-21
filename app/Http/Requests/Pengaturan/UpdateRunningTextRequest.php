<?php

namespace App\Http\Requests\Pengaturan;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FormRequest untuk validasi pembaruan running text beranda.
 *
 * Membatasi akses ke pengguna dengan peran admin atau superadmin.
 * Aturan validasi utama:
 * - `running_text`       : wajib, string, maksimal 500 karakter.
 * - `running_text_aktif` : wajib, boolean (menentukan running text
 *   ditampilkan atau tidak).
 */
class UpdateRunningTextRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya pengguna dengan peran `superadmin` atau `admin` yang
     * diperbolehkan memperbarui running text.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->hasRole('superadmin', 'admin');
    }

    /**
     * Mendefinisikan aturan validasi untuk pembaruan running text.
     *
     * - `running_text`       : wajib, string, maksimal 500 karakter.
     * - `running_text_aktif` : wajib, boolean.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'running_text' => ['required', 'string', 'max:500'],
            'running_text_aktif' => ['required', 'boolean'],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom untuk aturan validasi.
     *
     * Menyediakan pesan berbahasa Indonesia untuk:
     * - `running_text.required`       : teks running wajib diisi.
     * - `running_text.max`            : teks running maksimal 500 karakter.
     * - `running_text_aktif.required` : status running text wajib dipilih.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'running_text.required' => 'Teks running wajib diisi.',
            'running_text.max' => 'Teks running maksimal 500 karakter.',
            'running_text_aktif.required' => 'Status running text wajib dipilih.',
        ];
    }
}