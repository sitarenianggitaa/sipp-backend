<?php

namespace App\Http\Requests\Pengaduan;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FormRequest untuk validasi pengecekan status pengaduan publik.
 *
 * Endpoint cek status bersifat publik (tanpa login) dan menerima kode
 * tiket sebagai parameter rute `{kode_tiket}`. Nilai dari rute tersebut
 * dipetakan ke field validasi `kode_tiket` agar dapat divalidasi
 * formatnya terhadap pola `PGD-YYYYMMDD-XXXX` (XXXX = 4 karakter
 * alfanumerik uppercase), konsisten dengan konstanta
 * `KODE_TIKET_REGEX` di PengaduanPublikController dan generator kode
 * tiket di PengaduanService.
 */
class CekStatusPengaduanRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Selalu mengembalikan `true` karena endpoint cek status pengaduan
     * bersifat publik dan tidak memerlukan autentikasi.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Mendefinisikan aturan validasi untuk pengecekan status pengaduan.
     *
     * - `kode_tiket` : wajib, string, dan harus cocok dengan pola
     *   `PGD-YYYYMMDD-XXXX`. Validasi format dijalankan sebelum query
     *   ke database untuk mencegah query dengan string acak.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'kode_tiket' => [
                'required', 'string',
                'regex:/^PGD-\d{8}-[A-Z0-9]{4}$/',
            ],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom untuk aturan validasi.
     *
     * Menyediakan pesan berbahasa Indonesia untuk:
     * - `kode_tiket.required` : kode tiket wajib diisi.
     * - `kode_tiket.regex`    : format kode tiket tidak valid, beserta
     *   contoh format yang benar.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kode_tiket.required' => 'Kode tiket wajib diisi.',
            'kode_tiket.regex'    => 'Format kode tiket tidak valid. Contoh: PGD-20261114-A1B2.',
        ];
    }

    /**
     * Memetakan parameter rute `{kode_tiket}` ke field validasi
     * `kode_tiket` sebelum validasi dijalankan.
     *
     * Controller mengakses nilai melalui `$request->route('kode_tiket')`,
     * sehingga field `kode_tiket` di sini hanya berfungsi sebagai target
     * validasi format, bukan sebagai sumber nilai utama di controller.
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'kode_tiket' => $this->route('kode_tiket'),
        ]);
    }
}