<?php

namespace App\Http\Requests\Pengaduan;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FormRequest untuk validasi feedback kepuasan pengadu.
 *
 * Dipakai pada endpoint publik POST /api/public/pengaduan/{kode_tiket}/feedback
 * yang tidak memerlukan autentikasi (kode tiket berfungsi sebagai
 * kapabilitas akses). Aturan validasi utama:
 * - `status_kepuasan`   : wajib, salah satu dari "puas" atau "tidak_puas".
 * - `alasan_tidak_puas` : wajib diisi (required_if) jika `status_kepuasan`
 *   bernilai "tidak_puas"; opsional pada kasus lain; string maksimal
 *   1000 karakter.
 *
 * Setelah validasi lolos, PengaduanService::feedbackPengadu() akan
 * menutup pengaduan dengan status "selesai" dan `close_type = feedback`.
 */
class FeedbackPengaduanRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Selalu mengembalikan `true` karena endpoint feedback pengaduan
     * bersifat publik dan tidak memerlukan autentikasi; akses dikontrol
     * oleh kode tiket yang valid.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Mendefinisikan aturan validasi untuk feedback pengadu.
     *
     * - `status_kepuasan`   : wajib, harus salah satu dari `puas` atau
     *   `tidak_puas`.
     * - `alasan_tidak_puas` : wajib bila `status_kepuasan` bernilai
     *   `tidak_puas` (required_if), opsional pada kasus lain, berupa
     *   string dengan panjang maksimal 1000 karakter.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'status_kepuasan' => ['required', 'in:puas,tidak_puas'],
            'alasan_tidak_puas' => [
                'required_if:status_kepuasan,tidak_puas',
                'nullable',
                'string',
                'max:1000',
            ],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom untuk aturan validasi.
     *
     * Menyediakan pesan berbahasa Indonesia untuk:
     * - `status_kepuasan.required`     : status kepuasan wajib dipilih.
     * - `status_kepuasan.in`           : nilai harus "puas" atau "tidak_puas".
     * - `alasan_tidak_puas.required_if`: alasan wajib diisi jika memilih
     *   "tidak puas".
     * - `alasan_tidak_puas.max`        : alasan maksimal 1000 karakter.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status_kepuasan.required' => 'Status kepuasan wajib dipilih.',
            'status_kepuasan.in' => 'Status kepuasan harus "puas" atau "tidak_puas".',
            'alasan_tidak_puas.required_if' => 'Alasan wajib diisi jika Anda memilih "tidak puas".',
            'alasan_tidak_puas.
            ' => 'Alasan maksimal 1000 karakter.',
        ];
    }
}