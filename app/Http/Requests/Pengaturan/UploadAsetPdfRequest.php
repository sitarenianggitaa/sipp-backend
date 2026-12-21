<?php

namespace App\Http\Requests\Pengaturan;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FormRequest untuk validasi unggah aset PDF (kop surat, logo BKPSDM,
 * logo BSrE).
 *
 * Membatasi akses ke pengguna dengan peran admin atau superadmin.
 * Aturan validasi bergantung pada nilai `jenis`:
 * - `kop`           : file PNG/JPG/JPEG, maksimal 2 MB.
 * - `bkpsdm`/`bsre` : file PNG (transparan, untuk watermark), maksimal 1 MB.
 */
class UploadAsetPdfRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya pengguna dengan peran `superadmin` atau `admin` yang
     * diperbolehkan mengunggah aset PDF.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->hasRole('superadmin', 'admin');
    }

    /**
     * Mendefinisikan aturan validasi untuk unggah aset PDF.
     *
     * - `jenis` : wajib, salah satu dari `kop`, `bkpsdm`, `bsre`.
     * - `file`  : wajib, file, dengan MIME/ekstensi yang bergantung
     *   pada `jenis` (kop: png/jpg/jpeg; bkpsdm & bsre: png) dan batas
     *   ukuran sesuai jenis (kop maks 2 MB; lainnya maks 1 MB).
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        $mimes = match ($this->input('jenis')) {
            'kop'            => 'png,jpg,jpeg',
            'bkpsdm', 'bsre' => 'png',
            default          => 'png,jpg,jpeg',
        };

        $max = $this->input('jenis') === 'kop' ? 2048 : 1024;

        return [
            'jenis' => ['required', 'in:kop,bkpsdm,bsre'],
            'file'  => ['required', 'file', "mimes:{$mimes}", "max:{$max}"],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom untuk aturan validasi.
     *
     * Menyediakan pesan berbahasa Indonesia untuk field `jenis` dan
     * `file` beserta penjelasan format dan batas ukuran per jenis aset.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'jenis.required' => 'Jenis aset wajib dipilih.',
            'jenis.in'       => 'Jenis aset harus salah satu dari: kop, bkpsdm, bsre.',
            'file.required'  => 'File wajib diunggah.',
            'file.mimes'     => 'Format tidak sesuai. Kop: PNG/JPG. Logo BKPSDM & BSrE: wajib PNG.',
            'file.max'       => 'Ukuran file terlalu besar (Kop maks 2 MB, Logo maks 1 MB).',
        ];
    }
}