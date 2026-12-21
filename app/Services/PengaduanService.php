<?php

namespace App\Services;

use App\Models\Pengaduan;
use App\Models\PengaduanBalasan;
use App\Models\KategoriPengaduan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Service untuk logika bisnis pengaduan.
 *
 * Menangani pembuatan kode tiket, pembuatan pengaduan, forward ke
 * operator, balasan operator/pengadu, perubahan status, feedback,
 * penandaan sudah dilihat, serta pembentukan query dan baris export.
 */
class PengaduanService
{
    /**
     * Membuat kode tiket unik berformat `PGD-YYYYMMDD-XXXX` dengan
     * percobaan ulang hingga 10 kali; melempar RuntimeException bila
     * tetap gagal.
     *
     * @return string
     */
    public function generateKodeTiket(): string
    {
        $prefix   = 'PGD-' . now()->format('Ymd') . '-';
        $maxRetry = 10;

        for ($i = 0; $i < $maxRetry; $i++) {
            $random = strtoupper(Str::random(4));
            $kode   = $prefix . $random;

            if (!Pengaduan::withTrashed()->where('kode_tiket', $kode)->exists()) {
                return $kode;
            }
        }

        throw new \RuntimeException(
            'Gagal generate kode tiket setelah ' . $maxRetry . ' percobaan. Coba lagi.'
        );
    }

    /**
     * Membuat pengaduan baru dalam transaksi dengan retry hingga 5 kali
     * bila terjadi tabrakan unique `kode_tiket`; melempar RuntimeException
     * bila semua percobaan gagal.
     *
     * @param  array $data
     * @return Pengaduan
     */
    public function createPengaduan(array $data): Pengaduan
    {
        $maxAttempts   = 5;
        $lastException = null;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                return DB::transaction(function () use ($data) {
                    return Pengaduan::create([
                        'kode_tiket'    => $this->generateKodeTiket(),
                        'kategori_id'   => $data['kategori_id'],
                        'isi_pengaduan' => $data['isi_pengaduan'],
                        'lampiran'      => $data['lampiran'] ?? null,
                        'status'        => 'baru',
                        'sudah_dilihat' => false,
                    ]);
                });
            } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                $lastException = $e;
                usleep(50_000 * $attempt);
                continue;
            } catch (\Illuminate\Database\QueryException $e) {
                if (in_array($e->getCode(), ['23000', '23505'], true)
                    && str_contains($e->getMessage(), 'kode_tiket')
                ) {
                    $lastException = $e;
                    usleep(50_000 * $attempt);
                    continue;
                }
                throw $e;
            }
        }

        \Log::error('createPengaduan: gagal setelah retry', [
            'attempts' => $maxAttempts,
            'error'    => $lastException?->getMessage(),
        ]);

        throw new \RuntimeException(
            'Gagal menyimpan pengaduan karena tabrakan kode tiket. Silakan coba lagi.'
        );
    }

    /**
     * Meneruskan pengaduan berstatus `baru` ke operator pada bidang yang
     * sesuai dengan kategori pengaduan, menggunakan row lock untuk
     * mencegah race condition. Melempar RuntimeException bila aturan
     * tidak terpenuhi.
     *
     * @param  Pengaduan $pengaduan
     * @param  string    $operatorId
     * @return Pengaduan
     */
    public function forwardPengaduan(Pengaduan $pengaduan, string $operatorId): Pengaduan
    {
        return DB::transaction(function () use ($pengaduan, $operatorId) {
            $pengaduan = Pengaduan::whereKey($pengaduan->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($pengaduan->status !== 'baru') {
                throw new \RuntimeException(
                    "Pengaduan sudah pernah di-forward (status: {$pengaduan->status})."
                );
            }

            $kategori = KategoriPengaduan::find($pengaduan->kategori_id);
            if (!$kategori) {
                throw new \RuntimeException('Kategori pengaduan tidak ditemukan.');
            }

            $operator = User::find($operatorId);
            if (!$operator || $operator->role !== 'operator') {
                throw new \RuntimeException('Operator tidak valid atau bukan role operator.');
            }

            if ($operator->bidang_id !== $kategori->bidang_id) {
                throw new \RuntimeException(
                    'Operator harus dari bidang yang sesuai dengan kategori pengaduan.'
                );
            }

            $pengaduan->update([
                'status'          => 'baru_diteruskan',
                'operator_id'     => $operatorId,
                'bidang_id'       => $kategori->bidang_id,
                'diteruskan_pada' => now(),
            ]);

            return $pengaduan->fresh();
        });
    }

    /**
     * Menyimpan balasan operator pada pengaduan yang ditugaskan kepadanya.
     * Menolak bila pengaduan selesai, sudah ada feedback, atau operator
     * bukan pemilik tugas; mengubah status `baru_diteruskan` menjadi
     * `diproses`.
     *
     * @param  Pengaduan $pengaduan
     * @param  User      $operator
     * @param  array     $data
     * @return PengaduanBalasan
     */
    public function balasOperator(Pengaduan $pengaduan, User $operator, array $data): PengaduanBalasan
    {
        return DB::transaction(function () use ($pengaduan, $operator, $data) {
            if ($pengaduan->operator_id !== $operator->id) {
                throw new \RuntimeException('Anda tidak ditugaskan untuk pengaduan ini.');
            }

            if ($pengaduan->status === 'selesai') {
                throw new \RuntimeException('Pengaduan sudah selesai.');
            }

            if ($pengaduan->status_kepuasan !== null) {
                throw new \RuntimeException(
                    'Pengadu sudah memberi feedback. Pengaduan tidak bisa dibalas lagi.'
                );
            }

            $balasan = PengaduanBalasan::create([
                'pengaduan_id' => $pengaduan->id,
                'penulis_tipe' => 'operator',
                'penulis_id'   => $operator->id,
                'penulis_nama' => $operator->name,
                'isi_balasan'  => $data['isi_balasan'],
                'lampiran'     => $data['lampiran'] ?? null,
            ]);

            if ($pengaduan->status === 'baru_diteruskan') {
                $pengaduan->update(['status' => 'diproses']);
            }

            return $balasan;
        });
    }

    /**
     * Menyimpan balasan dari pengadu. Menolak bila pengaduan sudah selesai
     * atau pengadu sudah mengirim feedback.
     *
     * @param  Pengaduan $pengaduan
     * @param  array     $data
     * @return PengaduanBalasan
     */
    public function balasPengadu(Pengaduan $pengaduan, array $data): PengaduanBalasan
    {
        return DB::transaction(function () use ($pengaduan, $data) {
            if ($pengaduan->status === 'selesai') {
                throw new \RuntimeException('Pengaduan sudah selesai, tidak bisa dibalas lagi.');
            }

            if ($pengaduan->status_kepuasan !== null) {
                throw new \RuntimeException(
                    'Anda sudah mengirim feedback. Pengaduan tidak bisa dibalas lagi.'
                );
            }

            return PengaduanBalasan::create([
                'pengaduan_id' => $pengaduan->id,
                'penulis_tipe' => 'pengadu',
                'penulis_id'   => null,
                'penulis_nama' => 'Pengadu',
                'isi_balasan'  => $data['isi_balasan'],
                'lampiran'     => $data['lampiran'] ?? null,
            ]);
        });
    }

    /**
     * Mengubah status pengaduan sesuai transisi yang diizinkan, memastikan
     * operator pemilik tugas, sudah ada balasan operator sebelum menuju
     * `menunggu_konfirmasi`/`selesai`, dan feedback tersedia sebelum
     * `selesai`. Melempar RuntimeException bila aturan dilanggar.
     *
     * @param  Pengaduan $pengaduan
     * @param  User      $operator
     * @param  string    $newStatus
     * @return Pengaduan
     */
    public function ubahStatus(Pengaduan $pengaduan, User $operator, string $newStatus): Pengaduan
    {
        return DB::transaction(function () use ($pengaduan, $operator, $newStatus) {
            $pengaduan = Pengaduan::whereKey($pengaduan->id)->lockForUpdate()->firstOrFail();

            if ($pengaduan->operator_id !== $operator->id) {
                throw new \RuntimeException('Anda tidak ditugaskan untuk pengaduan ini.');
            }

            $allowedTransitions = [
                'baru_diteruskan' => ['diproses', 'menunggu_konfirmasi'],
                'diproses'        => ['menunggu_konfirmasi'],
            ];

            if (
                !isset($allowedTransitions[$pengaduan->status])
                || !in_array($newStatus, $allowedTransitions[$pengaduan->status], true)
            ) {
                throw new \RuntimeException(
                    "Tidak bisa ubah status dari '{$pengaduan->status}' ke '{$newStatus}'."
                );
            }

            if ($newStatus === 'menunggu_konfirmasi') {
                $sudahBalas = $pengaduan->balasan()->where('penulis_tipe', 'operator')->exists();
                if (!$sudahBalas) {
                    throw new \RuntimeException(
                        'Balas pengaduan terlebih dahulu sebelum meminta konfirmasi pengadu.'
                    );
                }
            }

            $data = ['status' => $newStatus];
            if ($newStatus === 'menunggu_konfirmasi') {
                $data['menunggu_konfirmasi_sejak'] = now();
            }

            $pengaduan->update($data);
            return $pengaduan->fresh();
        });
    }

    /**
     * Menyimpan feedback pengadu (hanya saat status `menunggu_konfirmasi`
     * dan belum pernah feedback), lalu menutup pengaduan dengan
     * `close_type = feedback`.
     *
     * @param  Pengaduan   $pengaduan
     * @param  string      $statusKepuasan
     * @param  string|null $alasan
     * @return Pengaduan
     */
    public function feedbackPengadu(Pengaduan $pengaduan, string $statusKepuasan, ?string $alasan): Pengaduan
    {
        return DB::transaction(function () use ($pengaduan, $statusKepuasan, $alasan) {
            $pengaduan = Pengaduan::whereKey($pengaduan->id)->lockForUpdate()->firstOrFail();

            if ($pengaduan->status !== 'menunggu_konfirmasi') {
                throw new \RuntimeException('Feedback hanya bisa diberikan saat status "menunggu konfirmasi".');
            }
            if ($pengaduan->status_kepuasan !== null) {
                throw new \RuntimeException('Anda sudah mengirim feedback. Feedback tidak dapat diubah.');
            }

            $pengaduan->update([
                'status_kepuasan'     => $statusKepuasan,
                'alasan_tidak_puas'   => $alasan,
                'kepuasan_diisi_pada' => now(),
                'status'              => 'selesai',
                'diselesaikan_pada'   => now(),
                'close_type'          => 'feedback',
            ]);

            return $pengaduan->fresh();
        });
    }

    /**
     * Menandai pengaduan sebagai sudah dilihat bila belum ditandai.
     *
     * @param  Pengaduan $pengaduan
     * @return void
     */
    public function tandaiSudahDilihat(Pengaduan $pengaduan): void
    {
        if (!$pengaduan->sudah_dilihat) {
            $pengaduan->update(['sudah_dilihat' => true]);
        }
    }

    /**
     * Membangun query export berdasarkan filter tanggal/tahun/bulan,
     * bidang, dan `close_type` (mendukung nilai `auto` untuk
     * `auto_baru` + `auto_konfirmasi`).
     *
     * @param  array $filters
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function buildExportQuery(array $filters): \Illuminate\Database\Eloquent\Builder
    {
        $query = Pengaduan::query();

        if (!empty($filters['dari']) || !empty($filters['sampai'])) {
            if (!empty($filters['dari'])) {
                $query->whereDate('created_at', '>=', $filters['dari']);
            }
            if (!empty($filters['sampai'])) {
                $query->whereDate('created_at', '<=', $filters['sampai']);
            }
        } elseif (!empty($filters['tahun'])) {
            $query->whereYear('created_at', $filters['tahun']);

            if (!empty($filters['bulan'])) {
                $query->whereMonth('created_at', $filters['bulan']);
            }
        }

        if (!empty($filters['bidangId'])) {
            $query->where('bidang_id', $filters['bidangId']);
        }

        if (!empty($filters['close_type'])) {
            if ($filters['close_type'] === 'auto') {
                $query->whereIn('close_type', ['auto_baru', 'auto_konfirmasi']);
            } elseif (in_array($filters['close_type'], ['feedback', 'auto_baru', 'auto_konfirmasi'], true)) {
                $query->where('close_type', $filters['close_type']);
            }
        }

        return $query;
    }

    /**
     * Memformat satu pengaduan menjadi baris export, termasuk tanggal
     * tindak lanjut dari balasan operator pertama dan label keterangan.
     *
     * @param  Pengaduan $p
     * @param  int       $no
     * @return array
     */
        public function formatExportRow(Pengaduan $p, int $no): array
    {
        $balasanPertama = $p->balasan->first();

        return [
            'no'                     => $no,
            'tanggal_penerimaan'     => $p->created_at?->format('d/m/Y') ?? '-',
            'kode_tiket'             => $p->kode_tiket,
            'bidang'                 => $p->bidang?->nama_bidang ?? '-',
            'kategori'               => $p->kategori?->nama_kategori ?? '-',
            'uraian_pengaduan'       => $p->isi_pengaduan,
            'tanggal_tindak_lanjut'  => $balasanPertama?->created_at?->format('d/m/Y') ?? '-',
            'uraian_tindak_lanjut'   => $balasanPertama?->isi_balasan ?? '-',
            'close_type'             => $this->labelCloseType($p->close_type),
            'keterangan'             => $this->labelKeterangan($p),
        ];
    }

    private function labelCloseType(?string $closeType): string
    {
        return match ($closeType) {
            'feedback'                     => 'Feedback',
            'auto_baru', 'auto_konfirmasi' => 'Otomatis',
            default                        => '-',
        };
    }

    /**
     * Menghasilkan label keterangan pengaduan berdasarkan `close_type`
     * dan status.
     *
     * @param  Pengaduan $p
     * @return string
     */
    private function labelKeterangan(Pengaduan $p): string
    {
        return match (true) {
            $p->close_type === 'auto_baru'
                => 'Ditutup Otomatis - Admin Tidak Forward',
            $p->close_type === 'auto_konfirmasi'
                => 'Ditutup Otomatis - Pengadu Tidak Konfirmasi',
            $p->status === 'selesai' && $p->status_kepuasan === 'puas'
                => 'Selesai (Puas)',
            $p->status === 'selesai' && $p->status_kepuasan === 'tidak_puas'
                => 'Selesai (Tidak Puas)',
            $p->status === 'baru'                => 'Baru',
            $p->status === 'baru_diteruskan'     => 'Diteruskan ke Operator',
            $p->status === 'diproses'            => 'Sedang Diproses',
            $p->status === 'menunggu_konfirmasi' => 'Menunggu Konfirmasi Pengadu',
            $p->status === 'selesai'             => 'Selesai',
            default                              => $p->status,
        };
    }
}