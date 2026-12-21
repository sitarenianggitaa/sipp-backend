<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * FormRequest untuk validasi pembaruan akun pengguna.
 *
 * Membatasi akses hanya untuk superadmin. Aturan validasi utama:
 * - `nip`      : wajib, string 18 digit angka, unik di tabel users
 *                (mengabaikan ID user yang sedang diubah).
 * - `name`     : wajib, string 2–255 karakter, hanya huruf, angka,
 *                spasi, dan tanda baca umum.
 * - `role`     : wajib, salah satu superadmin/admin/operator. Nilai
 *                `role` bersifat immutable dan akan di-drop di
 *                controller; validasi di sini hanya memastikan nilai
 *                yang dikirim tetap valid.
 * - `bidang_id`: opsional, harus ada di tabel `bidang` (belum dihapus),
 *                wajib bila `role = operator`.
 * - `is_active`: opsional, boolean.
 *
 * Password tidak diubah melalui endpoint ini; perubahan password
 * dilakukan via endpoint resetPassword.
 */
class UpdateUserRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya superadmin yang boleh memperbarui akun pengguna.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->isSuperAdmin();
    }

    /**
     * Mendefinisikan aturan validasi pembaruan akun pengguna.
     *
     * Field `password` sengaja tidak ada karena perubahan password
     * ditangani melalui endpoint resetPassword. Nilai `role` tetap
     * divalidasi agar formatnya benar, namun akan di-drop di controller
     * (immutable).
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $id = $this->route('user');

        return [
            'nip' => [
                'required', 'string', 'size:18', 'regex:/^[0-9]{18}$/',
                Rule::unique('users', 'nip')->ignore($id),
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
     * field `nip` dan `name`.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nip.size'   => 'NIP harus 18 digit.',
            'nip.regex'  => 'NIP hanya boleh berisi angka.',
            'nip.unique' => 'NIP sudah digunakan.',
            'name.regex' => 'Nama hanya boleh berisi huruf, angka, spasi, dan tanda baca umum.',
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