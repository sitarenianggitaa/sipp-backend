<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FormRequest untuk validasi pembuatan akun pengguna baru.
 *
 * Membatasi akses hanya untuk superadmin. Aturan validasi utama:
 * - `nip`      : wajib, string 18 digit angka, unik di tabel users.
 * - `name`     : wajib, string 2–255 karakter, hanya huruf, angka,
 *   spasi, dan tanda baca umum (mitigasi XSS/injeksi via nama).
 * - `role`     : wajib, salah satu dari superadmin/admin/operator.
 * - `bidang_id`: opsional, harus ada di tabel `bidang` (belum dihapus),
 *   wajib bila `role = operator`.
 * - `is_active`: opsional, boolean.
 *
 * Password tidak diminta dari input karena di-generate otomatis dari
 * NIP (8 digit terakhir) oleh UserController.
 */
class StoreUserRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya superadmin yang boleh membuat akun pengguna baru.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->isSuperAdmin();
    }

    /**
     * Mendefinisikan aturan validasi pembuatan akun pengguna.
     *
     * Field `password` sengaja tidak ada di sini karena password awal
     * di-generate otomatis dari NIP (8 digit terakhir) pada controller.
     * Validasi `name` memakai regex agar hanya memuat karakter wajar
     * untuk nama sehingga mengurangi risiko XSS/injeksi lewat nama.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'nip' => [
                'required', 'string', 'size:18', 'regex:/^[0-9]{18}$/',
                'unique:users,nip',
            ],
            'name' => [
                'required', 'string', 'min:2', 'max:255',
                'regex:/^[A-Za-z0-9\s\.\,\-\'\(\)]+$/u',
            ],
            'role' => ['required', 'in:superadmin,admin,operator'],
            'bidang_id' => [
                'nullable', 'string',
                \Illuminate\Validation\Rule::exists('bidang', 'id')->whereNull('deleted_at'),
                'required_if:role,operator',
            ],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom berbahasa Indonesia untuk
     * field `nip`, `name`, `role`, dan `bidang_id`.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nip.required' => 'NIP wajib diisi.',
            'nip.size'     => 'NIP harus 18 digit.',
            'nip.regex'    => 'NIP hanya boleh berisi angka.',
            'nip.unique'   => 'NIP sudah terdaftar.',
            'name.required' => 'Nama wajib diisi.',
            'name.min'     => 'Nama minimal 2 karakter.',
            'name.regex'   => 'Nama hanya boleh berisi huruf, angka, spasi, dan tanda baca umum.',
            'role.required' => 'Role wajib dipilih.',
            'bidang_id.required_if' => 'Bidang wajib diisi untuk operator.',
        ];
    }

    /**
     * Menormalisasi input sebelum validasi.
     *
     * Jika `role` bukan operator, `bidang_id` dipaksa `null` agar user
     * non-operator tidak menyimpan relasi bidang yang tidak relevan.
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        if ($this->role !== 'operator') {
            $this->merge(['bidang_id' => null]);
        }
    }
}