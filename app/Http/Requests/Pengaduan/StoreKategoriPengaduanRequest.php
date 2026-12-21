<?php

namespace App\Http\Requests\Pengaduan;

use App\Http\Requests\Concerns\HasNameRegex;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * FormRequest untuk validasi pembuatan Kategori Pengaduan baru.
 *
 * Membatasi akses ke pengguna dengan peran admin atau superadmin.
 * Aturan validasi utama:
 * - `nama_kategori` : wajib, string, panjang 2–255 karakter, unik di
 *   antara kategori aktif (`deleted_marker = 'ACTIVE'`), dan harus
 *   cocok dengan pola nama entitas dari trait `HasNameRegex`.
 * - `urutan`        : opsional, integer, rentang 1–999 (akan diisi
 *   otomatis oleh model jika tidak dikirim).
 * - `bidang_id`     : wajib, string, harus ada di tabel `bidang`.
 *
 */
class StoreKategoriPengaduanRequest extends FormRequest
{
    use HasNameRegex;

    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya pengguna dengan peran `admin` atau `superadmin` yang
     * diperbolehkan menambah kategori pengaduan.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->hasRole('admin', 'superadmin');
    }

    /**
     * Mendefinisikan aturan validasi untuk pembuatan kategori pengaduan.
     *
     * - `nama_kategori` : wajib, string, minimal 2 karakter, maksimal
     *   255, unik pada kolom `nama_kategori` di tabel
     *   `kategori_pengaduan` untuk record aktif (`deleted_marker =
     *   'ACTIVE'`), serta harus cocok dengan regex nama entitas.
     * - `urutan`        : opsional, integer, minimal 1, maksimal 999.
     *   Jika tidak dikirim, nilai akan diisi otomatis oleh model hook.
     * - `bidang_id`     : wajib, string, harus ada pada kolom `id` di
     *   tabel `bidang`.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'nama_kategori' => [
                'required', 'string', 'min:2', 'max:255',
                Rule::unique('kategori_pengaduan', 'nama_kategori')
                    ->where('deleted_marker', 'ACTIVE'),
                'regex:' . $this->namaEntityRegex(),
            ],
            'urutan'    => ['nullable', 'integer', 'min:1', 'max:999'],
            'bidang_id' => ['required', 'string',
                            Rule::exists('bidang', 'id')->whereNull('deleted_at'),
                        ],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom untuk aturan validasi.
     *
     * Menyediakan pesan berbahasa Indonesia untuk field
     * `nama_kategori`, `urutan`, dan `bidang_id` (required, unique,
     * min/max, regex, integer, dan exists).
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
            'urutan.integer'  => 'Urutan harus berupa angka.',
            'urutan.min'      => 'Urutan minimal 1.',
            'urutan.max'      => 'Urutan maksimal 999.',
            'bidang_id.required' => 'Bidang wajib dipilih.',
            'bidang_id.exists'   => 'Bidang tidak ditemukan.',
        ];
    }

    /**
     * Menormalisasi input sebelum validasi dijalankan.
     *
     * Jika `nama_kategori` diisi, nilai tersebut di-trim dan seluruh
     * deretan spasi berlebih (termasuk whitespace Unicode) dikolaps
     * menjadi satu spasi tunggal, agar unique constraint dan regex
     * tidak tertipu oleh spasi ganda/awal/akhir.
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