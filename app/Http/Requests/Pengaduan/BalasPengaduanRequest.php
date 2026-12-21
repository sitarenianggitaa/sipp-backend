<?php

namespace App\Http\Requests\Pengaduan;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FormRequest untuk validasi permintaan balas pengaduan.
 *
 * Dipakai oleh dua jalur berbeda:
 * - Publik   : pengadu membalas pengaduan via kode tiket, tanpa login.
 * - Operator : operator membalas pengaduan dari dashboard, sudah login.
 *
 * Karena itu otorisasi di level FormRequest selalu diizinkan; proteksi
 * akses (jika diperlukan) ditangani di controller masing-masing.
 * Validasi inti mencakup isi balasan wajib (1–5000 karakter) dan
 * lampiran opsional berupa file PDF/JPG/JPEG/PNG dengan ukuran
 * maksimal 5 MB.
 */
class BalasPengaduanRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Selalu mengembalikan `true` karena endpoint balas pengaduan dipakai
     * baik oleh pengadu publik (tanpa login) maupun operator (sudah
     * login). Validasi konteks/akses dilakukan di controller terkait.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Mendefinisikan aturan validasi untuk balasan pengaduan.
     *
     * - `isi_balasan` : wajib, string, minimal 1 karakter, maksimal 5000.
     * - `lampiran`    : opsional, file, ekstensi/MIME pdf/jpg/jpeg/png,
     *   ukuran maksimal 5 MB (5120 KB).
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'isi_balasan' => ['required', 'string', 'min:1', 'max:5000'],
            'lampiran' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom untuk aturan validasi.
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'isi_balasan.required' => 'Isi balasan wajib diisi.',
            'isi_balasan.max' => 'Isi balasan maksimal 5000 karakter.',
            'lampiran.mimes' => 'Lampiran harus PDF, JPG, JPEG, atau PNG.',
            'lampiran.max' => 'Ukuran lampiran maksimal 5 MB.',
        ];
    }
}