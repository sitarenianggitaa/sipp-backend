<?php

namespace App\Http\Requests\Survei;

use App\Models\PeriodeSurvei;
use Illuminate\Foundation\Http\FormRequest;

/**
 * FormRequest untuk validasi pembuatan periode survei.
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
 * Validasi lanjutan memastikan kombinasi `(tahun, triwulan)` belum ada
 * pada record aktif (`deleted_marker = 'ACTIVE'`), sehingga tidak
 * terjadi duplikasi periode.
 */
class StorePeriodeRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya pengguna dengan peran `superadmin` atau `admin` yang boleh
     * menambah periode survei.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->hasRole('superadmin', 'admin');
    }

    /**
     * Mendefinisikan aturan validasi untuk pembuatan periode survei.
     *
     * Keunikan kombinasi `(tahun, triwulan)` tidak diperiksa di sini,
     * melainkan pada `withValidator()` karena membutuhkan query ke DB
     * dan mempertimbangkan `deleted_marker`.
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
     * Memastikan kombinasi `(tahun, triwulan)` belum terdaftar pada
     * record aktif (`deleted_marker = 'ACTIVE'`). Pengecekan dilewati
     * jika `tahun`/`triwulan` bukan numerik (sudah akan ditangani oleh
     * aturan dasar). Jika duplikat ditemukan, error ditambahkan pada
     * field `triwulan`.
     *
     * @param  \Illuminate\Validation\Validator $validator
     * @return void
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (!is_numeric($this->tahun) || !is_numeric($this->triwulan)) {
                return;
            }

            $exists = PeriodeSurvei::where('tahun', (int) $this->tahun)
                ->where('triwulan', (int) $this->triwulan)
                ->where('deleted_marker', 'ACTIVE')
                ->exists();

            if ($exists) {
                $validator->errors()->add(
                    'triwulan',
                    "Triwulan {$this->triwulan} {$this->tahun} sudah ada."
                );
            }
        });
    }
}