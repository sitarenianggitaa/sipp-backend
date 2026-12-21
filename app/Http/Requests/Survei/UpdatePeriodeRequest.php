<?php

namespace App\Http\Requests\Survei;

use App\Models\PeriodeSurvei;
use Illuminate\Foundation\Http\FormRequest;

/**
 * FormRequest untuk validasi pembaruan periode survei.
 *
 * Membatasi akses ke pengguna dengan peran admin atau superadmin.
 * Aturan validasi utama:
 * - `nama`            : wajib, string, maksimal 100 karakter.
 * - `tahun`           : wajib, integer 2020–2100.
 * - `triwulan`        : wajib, integer 1–4.
 * - `tanggal_mulai`   : wajib, tanggal valid.
 * - `tanggal_selesai` : wajib, tanggal valid, setelah `tanggal_mulai`.
 * - `status`          : wajib, salah satu dari "aktif" atau "nonaktif".
 *
 * Validasi lanjutan memastikan kombinasi `(tahun, triwulan)` belum
 * dipakai periode lain (mengabaikan record yang sedang diubah).
 */
class UpdatePeriodeRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya pengguna dengan peran `superadmin` atau `admin` yang boleh
     * memperbarui periode survei.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->hasRole('superadmin', 'admin');
    }

    /**
     * Mendefinisikan aturan validasi untuk pembaruan periode survei.
     *
     * Keunikan kombinasi `(tahun, triwulan)` tidak diperiksa di sini,
     * melainkan pada `withValidator()` karena membutuhkan query ke DB
     * dengan pengecualian ID yang sedang diubah.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:100'],
            'tahun' => ['required', 'integer', 'min:2020', 'max:2100'],
            'triwulan' => ['required', 'integer', 'in:1,2,3,4'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after:tanggal_mulai'],
            'status' => ['required', 'in:aktif,nonaktif'],
        ];
    }

    /**
     * Menambahkan validasi lanjutan setelah aturan dasar dijalankan.
     *
     * Memastikan kombinasi `(tahun, triwulan)` belum dipakai periode
     * lain (mengabaikan ID periode yang sedang diubah). Jika duplikat
     * ditemukan, error ditambahkan pada field `triwulan`.
     *
     * @param  \Illuminate\Validation\Validator $validator
     * @return void
     */
    public function withValidator($validator): void
    {
        $id = $this->route('periode');
        $validator->after(function ($validator) use ($id) {
            $exists = PeriodeSurvei::where('tahun', $this->tahun)
                ->where('triwulan', $this->triwulan)
                ->where('id', '!=', $id)
                ->exists();
            if ($exists) {
                $validator->errors()->add('triwulan', "Triwulan {$this->triwulan} {$this->tahun} sudah ada.");
            }
        });
    }
}