<?php

namespace App\Http\Requests\Pengaduan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * FormRequest untuk validasi pembuatan pengaduan publik.
 *
 * Endpoint bersifat publik (tanpa login). Validasi inti:
 * - `kategori_id`  : wajib, harus merujuk pada kategori aktif.
 * - `isi_pengaduan`: wajib, string 20–5000 karakter. Teks bebas;
 *   XSS di-escape saat render dan SQL injection dicegah oleh Eloquent.
 * - `lampiran`     : opsional, file PDF/JPG/JPEG/PNG maks 2 MB.
 *
 */
class StorePengaduanRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Selalu `true` karena endpoint pengaduan publik tidak memerlukan
     * autentikasi.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Mendefinisikan aturan validasi pembuatan pengaduan.
     *
     * - `kategori_id`  : wajib, string, harus ada pada `kategori_pengaduan`
     *   yang belum di-soft-delete.
     * - `isi_pengaduan`: wajib, string, minimal 20, maksimal 5000.
     * - `lampiran`     : opsional, file pdf/jpg/jpeg/png maks 5 MB.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'kategori_id' => [
                'required', 'string',
                Rule::exists('kategori_pengaduan', 'id')->whereNull('deleted_at'),
            ],
            'isi_pengaduan' => ['required', 'string', 'min:20', 'max:5000'],
            'lampiran' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:2048'],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom untuk aturan validasi.
     *
     * Menyediakan pesan berbahasa Indonesia untuk field `kategori_id`,
     * `isi_pengaduan`, dan `lampiran`.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kategori_id.required' => 'Kategori pengaduan wajib dipilih.',
            'kategori_id.exists'   => 'Kategori pengaduan tidak ditemukan.',
            'isi_pengaduan.required' => 'Isi pengaduan wajib diisi.',
            'isi_pengaduan.min'      => 'Isi pengaduan minimal 20 karakter.',
            'isi_pengaduan.max'      => 'Isi pengaduan maksimal 5000 karakter.',
            'lampiran.mimes'         => 'Lampiran harus PDF, JPG, JPEG, atau PNG.',
            'lampiran.max'           => 'Ukuran lampiran maksimal 2 MB.',
        ];
    }

    /**
     * Menormalisasi input sebelum validasi.
     *
     * `isi_pengaduan` di-trim agar input yang hanya berisi spasi tidak
     * lolos dari aturan minimal 20 karakter.
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('isi_pengaduan')) {
            $this->merge([
                'isi_pengaduan' => trim($this->isi_pengaduan),
            ]);
        }
    }
}