<?php

namespace App\Console\Commands;

use App\Models\Pengaduan;
use App\Services\HariKerjaService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Command: pengaduan:auto-tutup
 *
 * Tujuan:
 *   Menutup otomatis pengaduan yang "mandek" karena timeout 2 hari kerja, yaitu:
 *   1) Pengaduan berstatus "baru" (belum diproses petugas) yang sudah lewat 2 hari kerja
 *      sejak created_at  -> close_type = "auto_baru"
 *   2) Pengaduan berstatus "menunggu_konfirmasi" yang sudah lewat 2 hari kerja
 *      sejak menunggu_konfirmasi_sejak -> close_type = "auto_konfirmasi"
 *
 * Cara pakai:
 *   Manual : php artisan pengaduan:auto-tutup
 *   Jadwal : daftarkan di scheduler (hourly seperti di routes/console.php).
 *
 * Catatan:
 *   - Perhitungan "2 hari kerja" dilakukan oleh HariKerjaService (skip Sabtu/Minggu).
 *   - Kolom close_type dipakai sebagai audit trail agar bisa dibedakan
 *     antara penutupan OTOMATIS vs penutupan MANUAL oleh petugas.
 *   - Command ini idempoten: dijalankan berkali-kali aman, karena setelah
 *     status berubah menjadi "selesai" data tidak lagi masuk filter.
 */
class AutoTutupPengaduan extends Command
{
    protected $signature   = 'pengaduan:auto-tutup';

    protected $description = 'Auto-close pengaduan baru & menunggu_konfirmasi yang timeout 2 hari kerja';

    /**
     * Entry point command.
     *
     * Alur:
     *   1) Tutup pengaduan status "baru" yang timeout    -> tutupBaru()
     *   2) Tutup pengaduan status "menunggu_konfirmasi"
     *      yang timeout                                  -> tutupMenungguKonfirmasi()
     *   3) Catat hasil ke log (audit & monitoring)
     *   4) Cetak ringkasan ke terminal
     *
     * @return int Command::SUCCESS (0) jika selesai tanpa error.
     */
    public function handle(HariKerjaService $hariKerja): int
    {
        $totalBaru       = $this->tutupBaru($hariKerja);
        $totalKonfirmasi = $this->tutupMenungguKonfirmasi($hariKerja);

        Log::info('pengaduan:auto-tutup selesai', [
            'baru'                => $totalBaru,
            'menunggu_konfirmasi' => $totalKonfirmasi,
            'waktu'               => now()->toIso8601String(),
        ]);

        $this->info("Ditutup: baru={$totalBaru}, menunggu_konfirmasi={$totalKonfirmasi}");
        return self::SUCCESS;
    }

    /**
     * Menutup pengaduan berstatus "baru" yang sudah lewat 2 HARI KERJA
     * sejak created_at. Setelah ditutup:
     *   - status             -> "selesai"
     *   - diselesaikan_pada  -> waktu sekarang
     *   - close_type         -> "auto_baru" (penanda penutupan otomatis)
     *
     * SQL pre-filter memakai buffer `subDays(2)` — bound minimal agar
     * semua pengaduan yang mungkin sudah lewat 2 hari kerja pasti
     * masuk kandidat:
     *   - Senin→Rabu (2 hari kalender)  -> Wed-2 = Mon -> masuk
     *   - Jumat→Selasa (4 hari kalender) -> Tue-2 = Sun -> masuk
     *
     * Verifikasi final (apakah benar-benar 2 HARI KERJA) dilakukan di
     * dalam loop via HariKerjaService::sudahLewat(). Buffer SQL hanya
     * menyaring kandidat kasar; bukan penentu akhir.
     *
     * @return int Jumlah pengaduan yang berhasil ditutup.
     */
    private function tutupBaru(HariKerjaService $hariKerja): int
    {
        $kandidat = Pengaduan::where('status', 'baru')
            ->where('created_at', '<=', Carbon::now('Asia/Makassar')->subDays(2))
            ->get(['id', 'status', 'created_at']);

        $count = 0;
        foreach ($kandidat as $p) {
            if (! $hariKerja->sudahLewat($p->created_at, 2)) {
                continue;
            }
            $p->update([
                'status'            => 'selesai',
                'diselesaikan_pada' => now(),
                'close_type'        => 'auto_baru',
            ]);
            $count++;
        }
        return $count;
    }

    /**
     * Menutup pengaduan berstatus "menunggu_konfirmasi" yang sudah lewat
     * 2 HARI KERJA sejak menunggu_konfirmasi_sejak.
     *
     * Guard `whereNotNull('menunggu_konfirmasi_sejak')` mencegah baris
     * dengan kolom NULL (data legacy sebelum migrasi) ikut terproses.
     * Buffer `subDays(2)` sama dengan `tutupBaru()`, dengan verifikasi
     * final di dalam loop via HariKerjaService::sudahLewat().
     *
     * @return int Jumlah pengaduan yang berhasil ditutup.
     */
    private function tutupMenungguKonfirmasi(HariKerjaService $hariKerja): int
    {
        $kandidat = Pengaduan::where('status', 'menunggu_konfirmasi')
            ->whereNotNull('menunggu_konfirmasi_sejak')
            ->where('menunggu_konfirmasi_sejak', '<=', Carbon::now('Asia/Makassar')->subDays(2))
            ->get(['id', 'status', 'menunggu_konfirmasi_sejak']);

        $count = 0;
        foreach ($kandidat as $p) {
            if (! $hariKerja->sudahLewat($p->menunggu_konfirmasi_sejak, 2)) {
                continue;
            }
            $p->update([
                'status'            => 'selesai',
                'diselesaikan_pada' => now(),
                'close_type'        => 'auto_konfirmasi',
            ]);
            $count++;
        }
        return $count;
    }
}