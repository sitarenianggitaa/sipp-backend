<?php

use Illuminate\Support\Facades\Schedule;

/**
 * Definisi jadwal (scheduler) aplikasi.
 *
 * Berkas ini mendaftarkan command artisan yang dijalankan secara
 * otomatis oleh scheduler Laravel. Saat ini hanya ada satu jadwal:
 * `pengaduan:auto-tutup` yang dijalankan setiap jam pada zona waktu
 * Asia/Makassar, dengan `withoutOverlapping()` agar eksekusi berikutnya
 * tidak berjalan tumpang tindih jika eksekusi sebelumnya belum selesai.
 */

Schedule::command('pengaduan:auto-tutup')
    ->hourly()
    ->timezone('Asia/Makassar')
    ->withoutOverlapping();