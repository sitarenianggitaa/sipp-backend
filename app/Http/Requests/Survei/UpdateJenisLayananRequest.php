<?php

namespace App\Http\Requests\Survei;

use App\Http\Requests\Concerns\HasNameRegex;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * FormRequest untuk validasi pembaruan Jenis Layanan Survei.
 *
 * Membatasi akses ke pengguna dengan peran admin atau superadmin.
 * Aturan validasi utama:
 * - `nama_jenis` : wajib, string 2–255 karakter, unik di antara record
 *   aktif (`deleted_marker = 'ACTIVE'`) dengan mengabaikan ID yang
 *   sedang diubah, dan cocok dengan regex nama entitas.
 * - `urutan`     : opsional, integer minimal 1.
 * - `status`     : wajib, boolean.
 *
 * Input `nama_jenis` dinormalisasi (trim & kolaps spasi) sebelum
 * validasi.
 */
class UpdateJenisLayananRequest extends FormRequest
{
    use HasNameRegex;

    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya pengguna dengan peran `superadmin` atau `admin` yang boleh
     * memperbarui jenis layanan survei.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->hasAnyRole(['superadmin', 'admin']);
    }

    /**
     * Menormalisasi `nama_jenis` (trim & kolaps spasi) sebelum
     * validasi agar unique constraint dan regex tidak tertipu spasi
     * berlebih.
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('nama_jenis')) {
            $this->merge([
                'nama_jenis' => preg_replace('/\s+/u', ' ', trim((string) $this->nama_jenis)),
            ]);
        }
    }

    /**
     * Mendefinisikan aturan validasi pembaruan jenis layanan survei.
     *
     * Keunikan `nama_jenis` hanya diperiksa pada record aktif
     * (`deleted_marker = 'ACTIVE'`) dan mengabaikan ID yang sedang
     * diubah melalui `Rule::unique(...)->ignore($id)`.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $id = $this->route('jenis_layanan');

        return [
            'nama_jenis' => [
                'required', 'string', 'min:2', 'max:255',
                Rule::unique('jenis_layanan_survei', 'nama_jenis')
                    ->where('deleted_marker', 'ACTIVE')
                    ->ignore($id),
                'regex:' . $this->namaEntityRegex(),
            ],
            'urutan' => ['sometimes', 'integer', 'min:1'],
            'status' => ['required', 'boolean'],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom berbahasa Indonesia untuk
     * field `nama_jenis`, `urutan`, dan `status`.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama_jenis.required' => 'Nama jenis layanan wajib diisi.',
            'nama_jenis.unique'   => 'Nama jenis layanan sudah digunakan.',
            'nama_jenis.min'      => 'Nama jenis layanan minimal 2 karakter.',
            'nama_jenis.max'      => 'Nama jenis layanan maksimal 255 karakter.',
            'nama_jenis.regex'    => 'Nama jenis layanan hanya boleh berisi huruf, angka, spasi, dan tanda baca umum.',
            'urutan.integer'      => 'Urutan harus berupa angka.',
            'urutan.min'          => 'Urutan minimal 1.',
            'status.required'     => 'Status wajib dipilih.',
        ];
    }
}