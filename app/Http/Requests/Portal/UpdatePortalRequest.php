<?php

namespace App\Http\Requests\Portal;

use App\Http\Requests\Concerns\HasNameRegex;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * FormRequest untuk validasi pembaruan aplikasi portal.
 *
 * Membatasi akses ke pengguna dengan peran admin atau superadmin.
 * Aturan validasi utama:
 * - `nama`             : wajib, unik (mengabaikan ID yang diubah),
 *   panjang 2–100, cocok regex nama entitas.
 * - `deskripsi_singkat`: wajib, string, maksimal 255 karakter.
 * - `url`              : wajib, URL http/https, maksimal 500 karakter.
 * - `urutan`           : wajib, integer 1–999, unik (mengabaikan ID
 *   yang diubah).
 * - `status`           : wajib, boolean.
 * - `logo`             : opsional, PNG/JPG/JPEG/WEBP, maksimal 500 KB.
 *
 * Input `nama` dinormalisasi (trim & kolaps spasi) sebelum validasi.
 */
class UpdatePortalRequest extends FormRequest
{
    use HasNameRegex;

    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya pengguna dengan peran `superadmin` atau `admin` yang boleh
     * memperbarui aplikasi portal.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->hasRole('superadmin', 'admin');
    }

    /**
     * Mendefinisikan aturan validasi pembaruan aplikasi portal.
     *
     * Menggunakan `Rule::unique(...)->ignore($id)` pada `nama` dan
     * `urutan` agar record yang sedang diubah tidak dianggap duplikat.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $id = $this->route('portal');

        return [
            'nama' => [
                'required', 'string', 'min:2', 'max:100',
                Rule::unique('portal_aplikasi', 'nama')->ignore($id),
                'regex:' . $this->namaEntityRegex(),
            ],
            'deskripsi_singkat' => ['required', 'string', 'max:255'],
            'url'               => ['required', 'url:http,https', 'max:500'],
            'urutan' => [
                'required', 'integer', 'min:1', 'max:999',
                Rule::unique('portal_aplikasi', 'urutan')->ignore($id),
            ],
            'status' => ['required', 'boolean'],
            'logo'   => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:500'],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom berbahasa Indonesia untuk
     * seluruh field yang divalidasi.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama.required' => 'Nama aplikasi wajib diisi.',
            'nama.unique'   => 'Nama aplikasi sudah digunakan.',
            'nama.min'      => 'Nama aplikasi minimal 2 karakter.',
            'nama.max'      => 'Nama aplikasi maksimal 100 karakter.',
            'nama.regex'    => 'Nama aplikasi hanya boleh berisi huruf, angka, spasi, dan tanda baca umum.',
            'deskripsi_singkat.required' => 'Deskripsi singkat wajib diisi.',
            'deskripsi_singkat.max'      => 'Deskripsi maksimal 255 karakter.',
            'url.required' => 'URL aplikasi wajib diisi.',
            'url.url'      => 'Format URL tidak valid. Contoh: https://example.com',
            'urutan.required' => 'Urutan wajib diisi.',
            'urutan.unique'   => 'Urutan sudah digunakan aplikasi lain.',
            'status.required' => 'Status wajib dipilih.',
            'logo.mimes' => 'Logo harus PNG, JPG, JPEG, atau WEBP.',
            'logo.max'   => 'Ukuran logo maksimal 500 KB.',
        ];
    }

    /**
     * Menormalisasi `nama` (trim & kolaps spasi) sebelum validasi agar
     * unique constraint dan regex tidak tertipu spasi berlebih.
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('nama')) {
            $this->merge([
                'nama' => preg_replace('/\s+/u', ' ', trim($this->nama)),
            ]);
        }
    }
}