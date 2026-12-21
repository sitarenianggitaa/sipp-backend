<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * Service untuk perhitungan hari kerja untuk auto close pengaduan.
 *
 * Menggunakan zona waktu Asia/Makassar dan menganggap Sabtu/Minggu
 * sebagai bukan hari kerja.
 */
class HariKerjaService
{
    /**
     * Mengembalikan waktu sekarang pada zona Asia/Makassar.
     *
     * @return Carbon
     */
    public function sekarang(): Carbon
    {
        return Carbon::now('Asia/Makassar');
    }

    /**
     * Menentukan apakah tanggal tertentu adalah hari kerja
     * (bukan Sabtu/Minggu).
     *
     * @param  Carbon $tanggal
     * @return bool
     */
    public function isHariKerja(Carbon $tanggal): bool
    {
        return ! $tanggal->isWeekend();
    }

    /**
     * Menambahkan sejumlah N hari kerja dari tanggal mulai,
     * melewati Sabtu/Minggu.
     *
     * @param  Carbon $mulai
     * @param  int    $n
     * @return Carbon
     */
    public function tambahHariKerja(Carbon $mulai, int $n): Carbon
    {
        $tanggal  = $mulai->copy();
        $ditambah = 0;

        while ($ditambah < $n) {
            $tanggal->addDay();
            if ($this->isHariKerja($tanggal)) {
                $ditambah++;
            }
        }

        return $tanggal;
    }

    /**
     * Menghitung batas waktu N hari kerja dari tanggal acuan.
     *
     * @param  Carbon $acuan
     * @param  int    $n
     * @return Carbon
     */
    public function batasWaktu(Carbon $acuan, int $n): Carbon
    {
        return $this->tambahHariKerja($acuan, $n);
    }

    /**
     * Menentukan apakah waktu sekarang sudah melewati batas N hari
     * kerja dari tanggal acuan.
     *
     * @param  Carbon $acuan
     * @param  int    $n
     * @return bool
     */
    public function sudahLewat(Carbon $acuan, int $n): bool
    {
        return $this->batasWaktu($acuan, $n)->lte($this->sekarang());
    }
}