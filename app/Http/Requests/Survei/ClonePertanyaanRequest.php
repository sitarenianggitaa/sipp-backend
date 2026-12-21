<?php

namespace App\Http\Requests\Survei;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FormRequest untuk validasi permintaan clone pertanyaan antar periode
 * survei.
 *
 * Membatasi akses ke pengguna dengan peran admin atau superadmin.
 * Validasi inti memastikan periode sumber dan periode target valid
 * serta berbeda. Validasi tambahan (periode target harus kosong,
 * duplikat teks/urutan di sumber) ditangani di
 * SurveiPertanyaanController::clone().
 */
class ClonePertanyaanRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya pengguna dengan peran `superadmin` atau `admin` yang
     * diperbolehkan melakukan clone pertanyaan.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->hasRole('superadmin', 'admin');
    }

    /**
     * Mendefinisikan aturan validasi untuk clone pertanyaan.
     *
     * - `dari_periode_id` : wajib, harus ada di tabel `periode_survei`.
     * - `ke_periode_id`   : wajib, harus ada di tabel `periode_survei`,
     *   dan harus berbeda dari `dari_periode_id`.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'dari_periode_id' => ['required', 'exists:periode_survei,id'],
            'ke_periode_id' => ['required', 'exists:periode_survei,id', 'different:dari_periode_id'],
        ];
    }
}