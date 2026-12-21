<?php

namespace App\Http\Requests\Pengaturan;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FormRequest untuk validasi unggah logo utama website.
 *
 * Membatasi akses ke pengguna dengan peran admin atau superadmin.
 * File logo wajib diunggah dengan format PNG/JPG/JPEG/WEBP dan ukuran
 * maksimal 500 KB.
 */
class UploadLogoRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya pengguna dengan peran `superadmin` atau `admin` yang
     * diperbolehkan mengunggah logo.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->hasRole('superadmin', 'admin');
    }

    /**
     * Mendefinisikan aturan validasi untuk unggah logo.
     *
     * - `logo` : wajib, file, format png/jpg/jpeg/webp, maksimal 500 KB.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:500'],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom untuk aturan validasi.
     *
     * Menyediakan pesan berbahasa Indonesia untuk:
     * - `logo.required` : file logo wajib diunggah.
     * - `logo.mimes`    : format harus PNG, JPG, JPEG, atau WEBP.
     * - `logo.max`      : ukuran maksimal 500 KB.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'logo.required' => 'File logo wajib diunggah.',
            'logo.mimes' => 'Format file harus PNG, JPG, JPEG, atau WEBP.',
            'logo.max' => 'Ukuran file maksimal 500 KB.',
        ];
    }
}