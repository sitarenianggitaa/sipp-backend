<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;

/**
 * Aturan validasi untuk memverifikasi token Google reCAPTCHA.
 *
 * Mendukung bypass token khusus non-production untuk keperluan QA.
 * Jika secret belum dikonfigurasi, validasi dilewati di non-production
 * dan menghasilkan error di production. Verifikasi dilakukan dengan
 * mengirim token ke endpoint siteverify Google; kegagalan HTTP atau
 * respons `success` yang false akan memicu pesan error validasi.
 */
class Recaptcha implements ValidationRule
{
    /**
     * Memvalidasi token reCAPTCHA: menangani bypass token QA (hanya
     * non-production), memastikan secret tersedia, memanggil endpoint
     * siteverify, dan menandai kegagalan melalui callback `$fail`.
     *
     * @param  string  $attribute
     * @param  mixed   $value
     * @param  Closure $fail
     * @return void
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {

        $bypass = config('services.recaptcha.bypass_token');
        if ($bypass && !app()->isProduction() && is_string($value) && hash_equals($bypass, $value)) {
            return;
        }
        $secret = config('services.recaptcha.secret');

        if (! $secret) {
            if (app()->isProduction()) {
                $fail('Verifikasi captcha belum dikonfigurasi.');
            }
            return;
        }

        try {
            $response = Http::asForm()->timeout(5)->post(
                'https://www.google.com/recaptcha/api/siteverify',
                [
                    'secret'   => $secret,
                    'response' => $value,
                    'remoteip' => request()->ip(),
                ]
            );
        } catch (\Throwable $e) {
            $fail('Verifikasi captcha gagal. Silakan coba lagi.');
            return;
        }

        if (! $response->json('success')) {
            $fail('Verifikasi captcha tidak valid. Silakan centang ulang.');
        }
    }
}