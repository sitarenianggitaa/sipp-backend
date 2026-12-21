<?php

namespace App\Http\Requests\Layanan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * FormRequest untuk validasi unggah dokumen pelayanan.
 *
 * Membatasi akses ke pengguna dengan peran admin atau superadmin. Aturan
 * validasi utama:
 * - `layanan_info_id` : wajib, string, harus merujuk pada record
 *   `layanan_info` yang belum di-soft-delete.
 * - `jenis`           : wajib, harus salah satu dari "SOP",
 *   "Standar Pelayanan", atau "Maklumat Pelayanan".
 * - `file`            : wajib, berupa file, dengan MIME/ekstensi
 *   pdf/doc/docx dan ukuran maksimal 10 MB (10240 KB).
 */
class StoreDokumenRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya pengguna dengan peran `superadmin` atau `admin` yang
     * diperbolehkan mengunggah dokumen pelayanan.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->hasRole('superadmin', 'admin');
    }

    /**
     * Mendefinisikan aturan validasi untuk unggah dokumen.
     *
     * - `layanan_info_id` : wajib, string, dan harus ada pada kolom `id`
     *   di tabel `layanan_info` untuk record yang belum di-soft-delete
     *   (deleted_at null).
     * - `jenis`           : wajib, salah satu dari `SOP`,
     *   `Standar Pelayanan`, atau `Maklumat Pelayanan`.
     * - `file`            : wajib, file, ekstensi/MIME pdf/doc/docx,
     *   ukuran maksimal 10 MB (10240 KB).
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'layanan_info_id' => [
                'required',
                'string',
                Rule::exists('layanan_info', 'id')->whereNull('deleted_at'),
            ],
            'jenis' => ['required', 'in:SOP,Standar Pelayanan,Maklumat Pelayanan'],
            'file' => ['required', 'file', 'mimes:pdf,doc,docx', 'max:10240'],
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
            'layanan_info_id.required' => 'Layanan wajib dipilih.',
            'layanan_info_id.exists' => 'Layanan tidak ditemukan atau sudah dihapus.',
            'jenis.required' => 'Jenis dokumen wajib dipilih.',
            'file.required' => 'File dokumen wajib diunggah.',
            'file.mimes' => 'Format file harus PDF, DOC, atau DOCX.',
            'file.max' => 'Ukuran file maksimal 10 MB.',
        ];
    }
}