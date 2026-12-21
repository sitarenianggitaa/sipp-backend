<?php

namespace App\Http\Requests\Portal;

use App\Http\Requests\Concerns\HasNameRegex;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * FormRequest untuk validasi pembuatan aplikasi portal baru.
 *
 * Membatasi akses ke pengguna dengan peran admin atau superadmin.
 * Aturan validasi utama:
 * - `nama`             : wajib, unik, panjang 2–100, cocok regex nama entitas.
 * - `deskripsi_singkat`: wajib, string, maksimal 255 karakter.
 * - `url`              : wajib, URL http/https, maksimal 500 karakter.
 * - `urutan`           : wajib, integer 1–999, unik antar aplikasi.
 * - `status`           : wajib, boolean.
 * - `logo`             : opsional, PNG/JPG/JPEG/WEBP, maksimal 500 KB.
 */
class StorePortalRequest extends FormRequest
{
    use HasNameRegex;

    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya pengguna dengan peran `superadmin` atau `admin` yang
     * diperbolehkan menambah aplikasi portal.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->hasRole('superadmin', 'admin');
    }

    /**
     * Mendefinisikan aturan validasi untuk pembuatan aplikasi portal.
     *
     * Termasuk validasi `unique` pada `nama` dan `urutan` di tabel
     * `portal_aplikasi`, serta regex nama entitas pada `nama`. File
     * logo bersifat opsional.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'nama' => [
                'required', 'string', 'min:2', 'max:100',
                'unique:portal_aplikasi,nama',
                'regex:' . $this->namaEntityRegex(),
            ],
            'deskripsi_singkat' => ['required', 'string', 'max:255'],
            'url'               => ['required', 'url:http,https', 'max:500'],
            'urutan'            => ['required', 'integer', 'min:1', 'max:999', Rule::unique('portal_aplikasi', 'urutan')],
            'status'            => ['required', 'boolean'],
            'logo'              => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:500'],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom untuk aturan validasi.
     *
     * Hanya menyertakan pesan untuk aturan yang memerlukan penjelasan
     * tambahan: nama (required/unique/regex), url (format), dan urutan
     * (unique). Field lain memakai pesan default Laravel.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama.required' => 'Nama aplikasi wajib diisi.',
            'nama.unique'   => 'Nama aplikasi sudah digunakan.',
            'nama.regex'    => 'Nama aplikasi hanya boleh berisi huruf, angka, spasi, dan tanda baca umum.',
            'url.url'       => 'Format URL tidak valid.',
            'urutan.unique' => 'Urutan sudah digunakan aplikasi lain.',
        ];
    }
}