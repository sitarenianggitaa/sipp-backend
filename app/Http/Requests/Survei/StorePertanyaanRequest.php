<?php

namespace App\Http\Requests\Survei;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * FormRequest untuk validasi pembuatan pertanyaan survei.
 *
 * Membatasi akses ke pengguna dengan peran admin atau superadmin.
 * Aturan validasi utama:
 * - `periode_id`      : wajib, harus merujuk periode yang belum dihapus.
 * - `teks_pertanyaan` : wajib, string maksimal 650, unik per periode
 *   pada record aktif (`deleted_marker = 'ACTIVE'`).
 * - `urutan`          : wajib, integer minimal 1, unik per periode
 *   pada record aktif.
 * - `status`          : wajib, boolean.
 * - `dipakai_untuk`   : wajib, array minimal 1 item, setiap item harus
 *   salah satu dari IKM/IPKP/IPAK.
 *
 * Input `teks_pertanyaan` di-trim sebelum validasi.
 */
class StorePertanyaanRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya pengguna dengan peran `superadmin` atau `admin` yang boleh
     * menambah pertanyaan survei.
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
     * Mendefinisikan aturan validasi pembuatan pertanyaan survei.
     *
     * Keunikan `teks_pertanyaan` dan `urutan` dibatasi pada `periode_id`
     * yang sama dan record aktif saja (`deleted_marker = 'ACTIVE'`),
     * sehingga pertanyaan yang sudah di-soft-delete tidak menghalangi
     * penggunaan kembali teks/urutan.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $periodeId = $this->input('periode_id');

        return [
            'periode_id' => [
                'required',
                Rule::exists('periode_survei', 'id')->whereNull('deleted_at'),
            ],

            'teks_pertanyaan' => [
                'required', 'string', 'max:650',
                Rule::unique('survei_pertanyaan', 'teks_pertanyaan')
                    ->where('periode_id', $periodeId)
                    ->where('deleted_marker', 'ACTIVE'),
            ],

            'urutan' => [
                'required', 'integer', 'min:1',
                Rule::unique('survei_pertanyaan', 'urutan')
                    ->where('periode_id', $periodeId)
                    ->where('deleted_marker', 'ACTIVE'),
            ],

            'status'          => ['required', 'boolean'],
            'dipakai_untuk'   => ['required', 'array', 'min:1'],
            'dipakai_untuk.*' => ['required', 'in:IKM,IPKP,IPAK'],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom berbahasa Indonesia untuk
     * seluruh field yang divalidasi.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'periode_id.required'      => 'Periode survei wajib dipilih.',
            'periode_id.exists'        => 'Periode survei tidak ditemukan atau sudah dihapus.',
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