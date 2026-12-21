<?php

namespace App\Http\Requests\Bidang;

use App\Http\Requests\Concerns\HasNameRegex;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * FormRequest untuk validasi pembuatan data Bidang baru.
 *
 * Membatasi akses hanya untuk pengguna dengan peran superadmin. Aturan
 * validasi utama:
 * - `nama_bidang` : wajib, string, panjang 3–255 karakter, unik di antara
 *   record yang belum di-soft-delete, dan harus cocok dengan pola nama
 *   entitas dari trait `HasNameRegex`.
 * - `deskripsi`   : opsional, string, maksimal 500 karakter.
 *
 * Input `nama_bidang` dinormalisasi terlebih dahulu (trim spasi di ujung
 * dan kolaps spasi berlebih menjadi satu spasi) sebelum divalidasi.
 */
class StoreBidangRequest extends FormRequest
{
    use HasNameRegex;

    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya superadmin yang boleh membuat data bidang baru.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->isSuperAdmin();
    }

    /**
     * Mendefinisikan aturan validasi untuk pembuatan bidang.
     *
     * - `nama_bidang` : wajib, string, minimal 3 karakter, maksimal 255,
     *   unik pada kolom `nama_bidang` di tabel `bidang` untuk record
     *   yang belum di-soft-delete (deleted_at null), serta harus cocok
     *   dengan regex nama entitas.
     * - `deskripsi`   : opsional, string, maksimal 500 karakter.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'nama_bidang' => [
                'required', 'string', 'min:3', 'max:255',
                Rule::unique('bidang', 'nama_bidang')->where('deleted_marker', 'ACTIVE'),
                'regex:' . $this->namaEntityRegex(),
            ],
            'deskripsi' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom untuk aturan validasi.
     *
     * Menyediakan pesan berbahasa Indonesia untuk:
     * - `nama_bidang.required` : nama bidang wajib diisi.
     * - `nama_bidang.unique`   : nama bidang sudah ada.
     * - `nama_bidang.regex`    : karakter nama bidang tidak valid.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama_bidang.required' => 'Nama bidang wajib diisi.',
            'nama_bidang.unique'   => 'Nama bidang sudah ada.',
            'nama_bidang.regex'    => 'Nama bidang hanya boleh berisi huruf, angka, spasi, dan tanda baca umum.',
        ];
    }

    /**
     * Menormalisasi input sebelum validasi dijalankan.
     *
     * Jika `nama_bidang` diisi, nilai tersebut di-trim dan seluruh
     * deretan spasi berlebih (termasuk whitespace Unicode) dikolaps
     * menjadi satu spasi tunggal. Ini mencegah kelulusan unique
     * constraint yang hanya berbeda pada spasi ganda/awal/akhir.
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('nama_bidang')) {
            $this->merge([
                'nama_bidang' => preg_replace('/\s+/u', ' ', trim($this->nama_bidang)),
            ]);
        }
    }
}