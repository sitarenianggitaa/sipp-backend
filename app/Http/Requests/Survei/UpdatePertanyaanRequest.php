<?php

namespace App\Http\Requests\Survei;

use App\Models\SurveiPertanyaan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * FormRequest untuk validasi pembaruan pertanyaan survei.
 *
 * Membatasi akses ke pengguna dengan peran admin atau superadmin.
 * Aturan validasi utama:
 * - `teks_pertanyaan` : wajib, string maksimal 650, unik per periode
 *   pada record aktif (`deleted_marker = 'ACTIVE'`) dengan mengabaikan
 *   ID pertanyaan yang sedang diubah.
 * - `urutan`          : wajib, integer minimal 1, unik per periode pada
 *   record aktif dengan mengabaikan ID yang sedang diubah.
 * - `status`          : wajib, boolean.
 * - `dipakai_untuk`   : wajib, array minimal 1 item, setiap item harus
 *   salah satu dari IKM/IPKP/IPAK.
 *
 * Periode acuan (`periode_id`) diambil dari record pertanyaan yang
 * sedang diubah agar cakupan keunikan `teks_pertanyaan` dan `urutan`
 * tetap konsisten pada periode tersebut. Input `teks_pertanyaan`
 * di-trim sebelum validasi.
 */
class UpdatePertanyaanRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya pengguna dengan peran `superadmin` atau `admin` yang boleh
     * memperbarui pertanyaan survei.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->hasAnyRole(['superadmin', 'admin']);
    }

    /**
     * Menormalisasi `teks_pertanyaan` dengan trim sebelum validasi.
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('teks_pertanyaan')) {
            $this->merge([
                'teks_pertanyaan' => trim((string) $this->teks_pertanyaan),
            ]);
        }
    }

    /**
     * Mendefinisikan aturan validasi pembaruan pertanyaan survei.
     *
     * `periode_id` diambil dari record pertanyaan yang sedang diubah
     * (bukan dari input), lalu dipakai sebagai cakupan pengecekan
     * `unique` pada `teks_pertanyaan` dan `urutan`. Keduanya hanya
     * diperiksa pada record aktif (`deleted_marker = 'ACTIVE'`) dan
     * mengabaikan ID pertanyaan yang sedang diubah.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $id         = $this->route('id');
        $pertanyaan = SurveiPertanyaan::find($id);
        $periodeId  = $pertanyaan?->periode_id;

        return [
            'teks_pertanyaan' => [
                'required', 'string', 'max:650',
                Rule::unique('survei_pertanyaan', 'teks_pertanyaan')
                    ->where('periode_id', $periodeId)
                    ->where('deleted_marker', 'ACTIVE')
                    ->ignore($id),
            ],

            'urutan' => [
                'required', 'integer', 'min:1',
                Rule::unique('survei_pertanyaan', 'urutan')
                    ->where('periode_id', $periodeId)
                    ->where('deleted_marker', 'ACTIVE')
                    ->ignore($id),
            ],

            'status'          => ['required', 'boolean'],
            'dipakai_untuk'   => ['required', 'array', 'min:1'],
            'dipakai_untuk.*' => ['required', 'in:IKM,IPKP,IPAK'],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom berbahasa Indonesia untuk
     * field `teks_pertanyaan`, `urutan`, `status`, dan `dipakai_untuk`.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'teks_pertanyaan.required' => 'Teks pertanyaan wajib diisi.',
            'teks_pertanyaan.max'      => 'Teks pertanyaan maksimal 650 karakter.',
            'teks_pertanyaan.unique'   => 'Teks pertanyaan ini sudah ada pada periode ini.',
            'urutan.unique'            => 'Nomor urutan ini sudah dipakai oleh pertanyaan lain di periode ini.',
            'urutan.min'               => 'Urutan minimal 1.',
            'status.required'          => 'Status wajib dipilih.',
            'dipakai_untuk.required'   => 'Kategori pemakaian wajib dipilih minimal satu.',
            'dipakai_untuk.*.in'       => 'Kategori pemakaian tidak valid.',
        ];
    }
}