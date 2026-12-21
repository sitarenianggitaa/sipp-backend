<?php

namespace App\Http\Requests\Concerns;

/**
 * Trait penyedia regex whitelist untuk validasi field nama.
 *
 * Tujuan utama: mencegah XSS dan karakter kontrol berbahaya tanpa
 * memblokir karakter umum yang lazim dipakai pada nama resmi
 * (gelar, tanda baca, singkatan, dan sebagainya).
 *
 * Menyediakan dua pola regex:
 * - `namaEntityRegex()` : untuk nama entitas (bidang, kategori, jenis
 *   layanan, portal, judul) — mengizinkan huruf, angka, spasi, dan
 *   tanda baca umum (titik, koma, tanda hubung, apostrof, kurung,
 *   slash, ampersand, plus, titik dua) serta karakter Latin-1 (À-ÿ).
 * - `namaOrangRegex()`  : untuk nama orang (user, pengisi survei) —
 *   hanya huruf, spasi, titik, koma, tanda hubung, dan apostrof;
 *   angka dan simbol lain diblokir.
 *
 */
trait HasNameRegex
{
    // /**
    //  * Mengembalikan pola regex untuk validasi nama entitas (bidang,
    //  * kategori, jenis layanan, portal, judul).
    //  */
    protected function namaEntityRegex(): string
    {
        return '/^[A-Za-z0-9À-ÿ\s\.\,\-\'\(\)\/\&\+\:]+$/u';
    }

    // /**
    //  * Mengembalikan pola regex untuk validasi nama orang (user atau
    //  * pengisi survei).
    //  */
    protected function namaOrangRegex(): string
    {
        return '/^[A-Za-zÀ-ÿ\s\.\,\-\']+$/u';
    }
}