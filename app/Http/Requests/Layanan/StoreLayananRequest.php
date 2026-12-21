<?php

namespace App\Http\Requests\Layanan;

use App\Http\Requests\Concerns\HasNameRegex;
use App\Models\LayananInfo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * FormRequest untuk validasi pembuatan data Layanan Informasi baru.
 *
 * Membatasi akses ke pengguna dengan peran admin atau superadmin.
 * Aturan validasi utama:
 * - `kategori_layanan_id` : wajib, string, harus merujuk pada record
 *   `kategori_layanan` yang belum di-soft-delete.
 * - `judul`               : wajib, string, panjang 3–255 karakter, dan
 *   harus cocok dengan pola nama entitas (`HasNameRegex`). Validasi
 *   tambahan memastikan judul unik di dalam kategori yang dipilih.
 * - `deskripsi`           : wajib, string, maksimal 500 karakter.
 * - `isi`                 : wajib, string (tanpa batas khusus).
 * - `syarat`              : wajib, array minimal 1 item; setiap item
 *   wajib string maksimal 255 karakter.
 * - `estimasi_waktu`      : wajib, string, maksimal 100 karakter.
 * - `status`              : wajib, salah satu dari "draft" atau
 *   "published".
 */
class StoreLayananRequest extends FormRequest
{
    use HasNameRegex;

    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Hanya pengguna dengan peran `superadmin` atau `admin` yang
     * diperbolehkan menambah layanan.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->hasRole('superadmin', 'admin');
    }

    /**
     * Mendefinisikan aturan validasi untuk pembuatan layanan.
     * Keunikan `judul` per kategori tidak ditangani di sini, melainkan
     * pada `withValidator()` karena membutuhkan query gabungan.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'kategori_layanan_id' => [
                'required', 'string',
                Rule::exists('kategori_layanan', 'id')->whereNull('deleted_at'),
            ],
            'judul' => [
                'required', 'string', 'min:3', 'max:255',
                'regex:' . $this->namaEntityRegex(),
            ],
            'deskripsi'      => ['required', 'string', 'max:500'],
            'isi'            => ['required', 'string'],
            'syarat'         => ['required', 'array', 'min:1'],
            'syarat.*'       => ['required', 'string', 'max:255'],
            'estimasi_waktu' => ['required', 'string', 'max:100'],
            'status'         => ['required', 'in:draft,published'],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom untuk aturan validasi.
     *
     * Menyediakan pesan berbahasa Indonesia untuk seluruh field:
     * kategori, judul, deskripsi, isi, syarat, estimasi waktu, dan
     * status. Pesan untuk `syarat.*` menjelaskan persyaratan per item
     * array (tidak boleh kosong, maksimal 255 karakter).
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kategori_layanan_id.required' => 'Kategori wajib dipilih.',
            'kategori_layanan_id.exists'   => 'Kategori tidak ditemukan atau sudah dihapus.',
            'judul.required' => 'Judul wajib diisi.',
            'judul.min'      => 'Judul minimal 3 karakter.',
            'judul.max'      => 'Judul maksimal 255 karakter.',
            'judul.regex'    => 'Judul hanya boleh berisi huruf, angka, spasi, dan tanda baca umum.',
            'deskripsi.required' => 'Deskripsi wajib diisi.',
            'deskripsi.max'      => 'Deskripsi maksimal 500 karakter.',
            'isi.required'       => 'Isi layanan wajib diisi.',
            'syarat.required'    => 'Minimal satu syarat wajib diisi.',
            'syarat.min'         => 'Minimal satu syarat wajib diisi.',
            'syarat.*.required'  => 'Setiap syarat tidak boleh kosong.',
            'syarat.*.max'       => 'Setiap syarat maksimal 255 karakter.',
            'estimasi_waktu.required' => 'Estimasi waktu wajib diisi.',
            'estimasi_waktu.max'      => 'Estimasi waktu maksimal 100 karakter.',
            'status.required' => 'Status wajib dipilih.',
            'status.in'       => 'Status harus draft atau published.',
        ];
    }

    /**
     * Menambahkan validasi lanjutan setelah aturan dasar dijalankan.
     *
     * Memastikan kombinasi `(kategori_layanan_id, judul)` belum ada di
     * tabel `layanan_info`. Pengecekan dilakukan sebagai validasi `after`
     * karena membutuhkan query yang tidak dapat diekspresikan hanya
     * dengan aturan `unique` biasa. Jika duplikat ditemukan, error
     * ditambahkan pada field `judul`.
     *
     * @param  \Illuminate\Validation\Validator $validator
     * @return void
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $exists = LayananInfo::where('kategori_layanan_id', $this->kategori_layanan_id)
                ->where('judul', $this->judul)
                ->exists();

            if ($exists) {
                $validator->errors()->add('judul', 'Judul ini sudah ada dalam kategori tersebut.');
            }
        });
    }

    /**
     * Menormalisasi input sebelum validasi dijalankan.
     *
     * - `judul`  : di-trim dan seluruh deretan spasi berlebih dikolaps
     *   menjadi satu spasi tunggal, agar unique constraint dan regex
     *   tidak tertipu oleh spasi ganda/awal/akhir.
     * - `syarat` : setiap item string di-trim, sehingga nilai yang
     *   hanya berisi whitespace akan tertangkap oleh aturan `required`.
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('judul')) {
            $this->merge([
                'judul' => preg_replace('/\s+/u', ' ', trim($this->judul)),
            ]);
        }

        if ($this->has('syarat') && is_array($this->syarat)) {
            $this->merge([
                'syarat' => array_map(
                    fn ($s) => is_string($s) ? trim($s) : $s,
                    $this->syarat
                ),
            ]);
        }
    }
}