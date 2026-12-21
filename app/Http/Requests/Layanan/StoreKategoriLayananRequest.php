<?php

namespace App\Http\Requests\Layanan;

use App\Http\Requests\Concerns\HasNameRegex;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * FormRequest untuk validasi pembuatan Kategori Layanan baru.
 *
 * Membatasi akses ke pengguna dengan peran admin atau superadmin. Aturan
 * validasi utama:
 * - `nama_kategori` : wajib, string, panjang 2–255 karakter, unik di
 *   antara record yang belum di-soft-delete, dan harus cocok dengan
 *   pola nama entitas dari trait `HasNameRegex`.
 * - `urutan`        : wajib, integer, rentang 1–999.
 *
 * Input `nama_kategori` dinormalisasi terlebih dahulu (trim spasi di
 * ujung dan kolaps spasi berlebih) sebelum divalidasi.
 */
class StoreKategoriLayananRequest extends FormRequest
{
    use HasNameRegex;

    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya pengguna dengan peran `superadmin` atau `admin` yang
     * diperbolehkan menambah kategori layanan.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->hasRole('superadmin', 'admin');
    }

    /**
     * Mendefinisikan aturan validasi untuk pembuatan kategori layanan.
     *
     * - `nama_kategori` : wajib, string, minimal 2 karakter, maksimal
     *   255, unik pada kolom `nama_kategori` di tabel `kategori_layanan`
     *   untuk record yang belum di-soft-delete (deleted_at null),
     *   serta harus cocok dengan regex nama entitas.
     * - `urutan`        : wajib, integer, minimal 1, maksimal 999.
     *
     * Pengecekan unique dengan `whereNull('deleted_at')` konsisten
     * dengan pola penghapusan (soft delete) di controller destroy().
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'nama_kategori' => [
                'required', 'string', 'min:2', 'max:255',
                Rule::unique('kategori_layanan', 'nama_kategori')->whereNull('deleted_at'),
                'regex:' . $this->namaEntityRegex(),
            ],
            'urutan' => ['required', 'integer', 'min:1', 'max:999'],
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
            'nama_kategori.required' => 'Nama kategori wajib diisi.',
            'nama_kategori.unique'   => 'Nama kategori sudah digunakan.',
            'nama_kategori.min'      => 'Nama kategori minimal 2 karakter.',
            'nama_kategori.max'      => 'Nama kategori maksimal 255 karakter.',
            'nama_kategori.regex'    => 'Nama kategori hanya boleh berisi huruf, angka, spasi, dan tanda baca umum.',
            'urutan.required' => 'Urutan wajib diisi.',
            'urutan.integer'  => 'Urutan harus berupa angka.',
            'urutan.min'      => 'Urutan minimal 1.',
            'urutan.max'      => 'Urutan maksimal 999.',
        ];
    }

    /**
     * Menormalisasi input sebelum validasi dijalankan.
     *
     * Jika `nama_kategori` diisi, nilai tersebut di-trim dan seluruh
     * deretan spasi berlebih (termasuk whitespace Unicode) dikolaps
     * menjadi satu spasi tunggal. Ini mencegah lolosnya unique
     * constraint yang hanya berbeda pada spasi ganda/awal/akhir.
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('nama_kategori')) {
            $this->merge([
                'nama_kategori' => preg_replace('/\s+/u', ' ', trim($this->nama_kategori)),
            ]);
        }
    }
}