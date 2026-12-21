<?php

namespace App\Http\Requests\LogAktivitas;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FormRequest untuk validasi permintaan penghapusan (soft delete) log
 * aktivitas.
 *
 * Membatasi akses hanya untuk pengguna dengan peran superadmin. Satu-
 * satunya input yang divalidasi adalah `reason` (alasan penghapusan),
 * yang wajib diisi dengan panjang 5–500 karakter. Alasan ini nantinya
 * disimpan sebagai bagian dari meta-log (audit trail) oleh
 * LogAktivitasService::softDelete().
 */
class DeleteLogRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya superadmin yang diperbolehkan menghapus log aktivitas,
     * karena penghapusan log merupakan operasi audit yang sensitif.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->isSuperAdmin();
    }

    /**
     * Mendefinisikan aturan validasi untuk penghapusan log.
     *
     * - `reason` : wajib, string, minimal 5 karakter, maksimal 500
     *   karakter. Batas minimal memastikan alasan cukup deskriptif,
     *   sedangkan batas maksimal mencegah input berlebihan yang tidak
     *   perlu disimpan pada meta-log.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom untuk aturan validasi.
     *
     * Menyediakan pesan berbahasa Indonesia untuk:
     * - `reason.required` : alasan penghapusan wajib diisi.
     * - `reason.min`      : minimal 5 karakter.
     * - `reason.max`      : maksimal 500 karakter.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Alasan penghapusan wajib diisi.',
            'reason.min' => 'Alasan minimal 5 karakter.',
            'reason.max' => 'Alasan maksimal 500 karakter.',
        ];
    }
}