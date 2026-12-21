<?php

namespace App\Http\Requests\Pengaduan;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FormRequest untuk validasi perubahan status pengaduan oleh operator.
 *
 * Membatasi akses hanya untuk pengguna dengan peran `operator`.
 * Validasi inti memastikan nilai `status` yang dikirim merupakan salah
 * satu dari status yang boleh di-set langsung oleh operator melalui
 * endpoint ini: `diproses`, `menunggu_konfirmasi`, atau `selesai`.
 * Validasi transisi status yang sebenarnya (apakah perpindahan dari
 * status saat ini ke status baru diizinkan) dilakukan di
 * PengaduanService::ubahStatus(), bukan di sini.
 */
class UbahStatusPengaduanRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya pengguna dengan peran `operator` yang boleh mengubah
     * status pengaduan.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->hasRole('operator');
    }

    /**
     * Mendefinisikan aturan validasi untuk perubahan status pengaduan.
     *
     * - `status` : wajib, harus salah satu dari `diproses`,
     *   `menunggu_konfirmasi`, atau `selesai`.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'in:diproses,menunggu_konfirmasi'],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom untuk aturan validasi.
     *
     * Menyediakan pesan berbahasa Indonesia untuk:
     * - `status.required` : status wajib dipilih.
     * - `status.in`       : nilai harus salah satu dari status yang
     *   diizinkan.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Status wajib dipilih.',
            'status.in' => 'Status harus "diproses" atau "menunggu_konfirmasi".',
        ];
    }
}