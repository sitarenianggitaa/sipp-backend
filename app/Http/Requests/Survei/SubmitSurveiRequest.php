<?php

namespace App\Http\Requests\Survei;

use App\Http\Requests\Concerns\HasNameRegex;
use App\Models\PeriodeSurvei;
use App\Models\Survei;
use App\Models\SurveiPertanyaan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Rules\Recaptcha;

/**
 * FormRequest untuk validasi submit survei publik.
 *
 * Endpoint bersifat publik (tanpa login), sehingga `authorize()` selalu
 * true. Validasi mencakup identitas responden, jenis layanan aktif,
 * jawaban per pertanyaan aktif pada periode aktif, serta anti-spam
 * (honeypot `website`, `form_loaded_at`, dan reCAPTCHA).
 *
 * Validasi lanjutan pada `withValidator()` memastikan: terdapat periode
 * aktif, jumlah jawaban tidak kurang dari jumlah pertanyaan aktif, dan
 * tidak ada duplikasi responden pada kombinasi (periode, nama, no HP,
 * jenis layanan) untuk record aktif.
 *
 * Input `nama_pengisi` dinormalisasi (trim & kolaps spasi); nilai
 * `is_disabilitas` dinormalisasi ke boolean; `jenis_disabilitas`
 * dipaksa null bila `is_disabilitas` false.
 */
class SubmitSurveiRequest extends FormRequest
{
    use HasNameRegex;

    private const PEKERJAAN_VALID = [
        'ASN',
        'Swasta',
        'Pelajar/Mahasiswa',
        'Pensiunan',
        'TNI',
        'Wirausaha',
        'Petani/Nelayan',
        'Lainnya',
        'POLRI',
        'Ibu Rumah Tangga',
        'Pekerja Lepas/Freelance',
    ];

    private const DISABILITAS_VALID = [
        'Fisik',
        'Mental',
        'Intelektual',
        'Sensorik',
    ];

    /**
     * Menentukan apakah pengguna diizinkan mengirim request ini.
     *
     * Selalu `true` karena endpoint submit survei bersifat publik.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Mendefinisikan aturan validasi untuk submit survei.
     *
     * Poin penting:
     * - `jenis_layanan_survei_id` harus aktif.
     * - Identitas responden divalidasi (nama, no HP, umur 20–65,
     *   pendidikan, tanggal, pekerjaan, disabilitas).
     * - `jawaban.*.pertanyaan_id` harus milik periode aktif dan aktif,
     *   serta `distinct` agar responden tidak menjawab pertanyaan yang
     *   sama dua kali.
     * - `jawaban.*.nilai` integer 1–6.
     * - Anti-spam: `website` (honeypot), `form_loaded_at`, dan
     *   `captcha_token` (reCAPTCHA, wajib bila secret dikonfigurasi).
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $periodeAktifId = PeriodeSurvei::aktifSekarang()?->id;

        return [
            'jenis_layanan_survei_id' => [
                'required',
                Rule::exists('jenis_layanan_survei', 'id')->where('status', true),
            ],
            'nama_pengisi' => [
                'required', 'string', 'min:2', 'max:255',
                'regex:' . $this->namaOrangRegex(),
            ],
            'no_hp' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s]{8,20}$/'],
            'jenis_kelamin' => ['required', 'in:L,P'],
            'umur' => ['required', 'integer', 'min:20', 'max:65'],
            'pendidikan_terakhir' => [
                'required', 'string',
                'in:Tidak sekolah,SD/Sederajat,SMP/Sederajat,SMA/Sederajat,D1/D2/D3,D4/S1,S2,S3',
            ],
            'tanggal_menerima_layanan' => ['required', 'date', 'before_or_equal:today'],
            'pekerjaan' => ['required', 'string', Rule::in(self::PEKERJAAN_VALID)],
            'is_disabilitas' => ['required', 'boolean'],
            'jenis_disabilitas' => [
                'nullable', 'required_if:is_disabilitas,true',
                'string', Rule::in(self::DISABILITAS_VALID),
            ],
            'saran' => ['nullable', 'string', 'max:2000'],

            'jawaban' => ['required', 'array', 'min:1'],
            'jawaban.*.pertanyaan_id' => [
                'required',
                'distinct',
                Rule::exists('survei_pertanyaan', 'id')
                    ->where('periode_id', $periodeAktifId)
                    ->where('status', true)
                    ->whereNull('deleted_at'),
            ],
            'jawaban.*.nilai' => ['required', 'integer', 'min:1', 'max:6'],

            'website'        => ['nullable', 'string', 'max:255'],
            'form_loaded_at' => ['required', 'integer'],
            'captcha_token' => [
                config('services.recaptcha.secret') ? 'required' : 'nullable',
                'string',
                new Recaptcha(),
            ],
        ];
    }

    /**
     * Mendefinisikan pesan error kustom berbahasa Indonesia untuk
     * aturan yang memerlukan penjelasan tambahan (nama, umur, no HP,
     * tanggal, pekerjaan, pendidikan, disabilitas, jawaban, captcha,
     * dan `form_loaded_at`).
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama_pengisi.regex' => 'Nama hanya boleh berisi huruf, spasi, dan tanda baca umum.',
            'umur.min' => 'Umur minimal 20 tahun.',
            'umur.max' => 'Umur maksimal 65 tahun.',
            'jenis_layanan_survei_id.exists' => 'Jenis layanan tidak tersedia atau sudah dinonaktifkan.',
            'no_hp.regex' => 'Format nomor HP tidak valid. Gunakan angka, spasi, + atau - (minimal 8 digit).',
            'form_loaded_at.required' => 'Form tidak valid. Silakan refresh halaman.',
            'form_loaded_at.integer' => 'Form tidak valid. Silakan refresh halaman.',
            'tanggal_menerima_layanan.before_or_equal' => 'Tanggal menerima layanan tidak boleh melebihi hari ini.',
            'pekerjaan.in' => 'Pilihan pekerjaan tidak valid.',
            'jenis_disabilitas.required_if' => 'Jenis disabilitas wajib diisi jika Anda penyandang disabilitas/pendamping.',
            'jenis_disabilitas.in' => 'Jenis disabilitas tidak valid.',
            'pendidikan_terakhir.in' => 'Pilihan pendidikan tidak valid.',
            'jawaban.*.nilai.max' => 'Nilai jawaban maksimal 6.',
            'captcha_token.required' => 'Silakan centang "Saya bukan robot" terlebih dahulu.',
        ];
    }

    /**
     * Menormalisasi input sebelum validasi:
     * - `nama_pengisi` di-trim & spasinya dikolaps.
     * - `is_disabilitas` dikonversi ke boolean.
     * - `jenis_disabilitas` dipaksa null bila `is_disabilitas = false`.
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('nama_pengisi')) {
            $this->merge([
                'nama_pengisi' => preg_replace('/\s+/u', ' ', trim($this->nama_pengisi)),
            ]);
        }

        if ($this->has('is_disabilitas')) {
            $this->merge([
                'is_disabilitas' => filter_var($this->is_disabilitas, FILTER_VALIDATE_BOOLEAN),
            ]);
        }

        if ($this->has('is_disabilitas') && $this->is_disabilitas === false) {
            $this->merge(['jenis_disabilitas' => null]);
        }
    }

    /**
     * Menambahkan validasi lanjutan setelah aturan dasar:
     * - Memastikan ada periode survei aktif.
     * - Memastikan jumlah jawaban tidak kurang dari jumlah pertanyaan
     *   aktif (memakai perbandingan `<` agar transisi frontend lama
     *   tidak gagal total).
     * - Memastikan tidak ada duplikasi responden aktif pada kombinasi
     *   (periode, nama, no HP, jenis layanan) — konsisten dengan unique
     *   constraint `uniq_responden_per_layanan` di level DB.
     *
     * @param  \Illuminate\Validation\Validator $validator
     * @return void
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $periodeAktif = PeriodeSurvei::aktifSekarang();
            if (!$periodeAktif) {
                $validator->errors()->add('periode', 'Tidak ada periode survei aktif.');
                return;
            }

            if (is_array($this->jawaban) && count($this->jawaban) > 0) {
                $jumlahPertanyaanAktif = SurveiPertanyaan::where('periode_id', $periodeAktif->id)
                    ->where('status', true)
                    ->count();

                if (count($this->jawaban) < $jumlahPertanyaanAktif) {
                    $validator->errors()->add(
                        'jawaban',
                        "Masih ada pertanyaan yang belum dijawab. " .
                        "Diharapkan {$jumlahPertanyaanAktif} jawaban, diterima " . count($this->jawaban) . "."
                    );
                }
            }

            $exists = Survei::where('periode_id', $periodeAktif->id)
                ->where('nama_pengisi', $this->nama_pengisi)
                ->where('no_hp', $this->no_hp)
                ->where('jenis_layanan_survei_id', $this->jenis_layanan_survei_id)
                ->where('deleted_marker', 'ACTIVE') 
                ->exists();

            if ($exists) {
                $validator->errors()->add(
                    'jenis_layanan_survei_id',
                    'Anda sudah mengisi survei untuk layanan ini di periode ini.'
                );
            }
        });
    }
}