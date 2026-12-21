<?php

namespace App\Http\Requests\Pengaduan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * FormRequest untuk validasi penerusan (forward) pengaduan ke operator.
 *
 * Membatasi akses ke pengguna dengan peran admin atau superadmin.
 * Validasi inti memastikan `operator_id` yang dikirim benar-benar
 * merujuk pada user aktif dengan peran `operator`. Pemeriksaan tambahan
 * mengenai kesesuaian bidang operator dengan kategori pengaduan
 * dilakukan di PengaduanService::forwardPengaduan(), bukan di sini.
 */
class ForwardPengaduanRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya pengguna dengan peran `admin` atau `superadmin` yang
     * diperbolehkan meneruskan pengaduan.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->hasRole('admin', 'superadmin');
    }

    /**
     * Mendefinisikan aturan validasi untuk penerusan pengaduan.
     *
     * - `operator_id` : wajib, string, dan harus ada pada kolom `id` di
     *   tabel `users` dengan `role = operator` serta `is_active = true`.
     *   Ini mencegah penerusan ke user non-operator atau akun nonaktif.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'operator_id' => [
                'required',
                'string',
                Rule::exists('users', 'id')
                    ->where('role', 'operator')
                    ->where('is_active', true),
            ],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom untuk aturan validasi.
     *
     * Menyediakan pesan berbahasa Indonesia untuk:
     * - `operator_id.required` : operator wajib dipilih.
     * - `operator_id.exists`   : operator tidak ditemukan atau tidak aktif.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'operator_id.required' => 'Operator wajib dipilih.',
            'operator_id.exists' => 'Operator tidak ditemukan atau tidak aktif.',
        ];
    }
}