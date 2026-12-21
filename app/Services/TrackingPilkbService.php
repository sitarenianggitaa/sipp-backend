<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TrackingPilkbService
{
    public const JENIS_PN = 'pensiun';
    public const JENIS_KP = 'kenaikan_pangkat';

    public const VALID_JENIS = [self::JENIS_PN, self::JENIS_KP];

    /**
     * Ambil data satu jenis dari upstream.
     * Response:
     * {
     *   success: bool,
     *   jenis: "pensiun" | "kenaikan_pangkat",
     *   periode_tahun: int,
     *   total: int,
     *   data: [ { kode_ukerja, nama_opd, jumlah, status, rincian_status } ],
     *   message?: string
     * }
     */
    public function getByJenis(string $jenis, int $tahun): array
    {
        if (!in_array($jenis, self::VALID_JENIS, true)) {
            return [
                'success' => false,
                'jenis'   => $jenis,
                'message' => 'Jenis tidak dikenal.',
            ];
        }

        $cfg = config("services.pilkb.{$jenis}");
        if (empty($cfg['url']) || empty($cfg['token'])) {
            return [
                'success'       => false,
                'jenis'         => $jenis,
                'periode_tahun' => $tahun,
                'total'         => 0,
                'data'          => [],
                'message'       => 'Konfigurasi belum lengkap.',
            ];
        }

        try {
            $res = Http::withToken($cfg['token'])
                ->acceptJson()
                ->timeout((int) config('services.pilkb.timeout', 10))
                ->get($cfg['url'], ['periode_tahun' => $tahun]);

            if (!$res->successful()) {
                Log::warning('Tracking PILKB upstream error', [
                    'jenis'  => $jenis,
                    'status' => $res->status(),
                ]);
                return [
                    'success'       => false,
                    'jenis'         => $jenis,
                    'periode_tahun' => $tahun,
                    'total'         => 0,
                    'data'          => [],
                    'message'       => 'Upstream mengembalikan status ' . $res->status(),
                ];
            }

            $body = $res->json() ?? [];
            $ok   = (bool) ($body['success'] ?? true);
            $rows = is_array($body['data'] ?? null) ? $body['data'] : [];

            if (!$ok) {
                return [
                    'success'       => false,
                    'jenis'         => $jenis,
                    'periode_tahun' => $tahun,
                    'total'         => 0,
                    'data'          => [],
                    'message'       => $body['message'] ?? 'Upstream gagal.',
                ];
            }

            return [
                'success'       => true,
                'jenis'         => $jenis,
                'periode_tahun' => $tahun,
                'total'         => count($rows),
                'data'          => $rows,
            ];
        } catch (\Throwable $e) {
            Log::warning('Tracking PILKB request gagal', ['error' => $e->getMessage()]);
            return [
                'success'       => false,
                'jenis'         => $jenis,
                'periode_tahun' => $tahun,
                'total'         => 0,
                'data'          => [],
                'message'       => 'Gagal menghubungi layanan tracking.',
            ];
        }
    }

    /**
     * Gabungan pensiun + kenaikan_pangkat per OPD.
     */
    public function getMerged(int $tahun): array
    {
        $kp = $this->getByJenis(self::JENIS_KP, $tahun);
        $pn = $this->getByJenis(self::JENIS_PN, $tahun);

        $kpOk = $kp['success'];
        $pnOk = $pn['success'];

        if (!$kpOk && !$pnOk) {
            return [
                'success'       => false,
                'periode_tahun' => $tahun,
                'total'         => 0,
                'data'          => [],
                'message'       => $kp['message'] ?? $pn['message'] ?? 'Upstream gagal.',
            ];
        }

        $byKode = [];

        if ($kpOk) {
            foreach ($kp['data'] as $row) {
                $byKode[$row['kode_ukerja']] = [
                    'kode_ukerja'      => $row['kode_ukerja'],
                    'nama_opd'         => $row['nama_opd'],
                    'kenaikan_pangkat' => $this->buildJenis($row),
                    'pensiun'          => $this->emptyJenis(),
                ];
            }
        }

        if ($pnOk) {
            foreach ($pn['data'] as $row) {
                if (!isset($byKode[$row['kode_ukerja']])) {
                    $byKode[$row['kode_ukerja']] = [
                        'kode_ukerja'      => $row['kode_ukerja'],
                        'nama_opd'         => $row['nama_opd'],
                        'kenaikan_pangkat' => $this->emptyJenis(),
                        'pensiun'          => $this->emptyJenis(),
                    ];
                }
                $byKode[$row['kode_ukerja']]['pensiun'] = $this->buildJenis($row);
            }
        }

        $data = array_values($byKode);
        usort($data, fn($a, $b) =>
            ($b['kenaikan_pangkat']['jumlah'] + $b['pensiun']['jumlah'])
            <=> ($a['kenaikan_pangkat']['jumlah'] + $a['pensiun']['jumlah'])
        );

        $result = [
            'success'       => true,
            'periode_tahun' => $tahun,
            'total'         => count($data),
            'data'          => $data,
        ];

        if (!$kpOk || !$pnOk) {
            $result['warnings'] = array_values(array_filter([
                !$kpOk ? 'kenaikan_pangkat: ' . ($kp['message'] ?? 'gagal') : null,
                !$pnOk ? 'pensiun: ' . ($pn['message'] ?? 'gagal') : null,
            ]));
        }

        return $result;
    }

    /** Petakan satu baris upstream → struktur per-jenis. */
    private function buildJenis(array $row): array
    {
        return [
            'jumlah'         => (int) ($row['jumlah'] ?? 0),
            'status'         => (string) ($row['status'] ?? ''),
            'rincian_status' => $row['rincian_status'] ?? $this->emptyStatus(),
        ];
    }

    /** Struktur per-jenis kosong (untuk OPD yang hanya ada di satu upstream). */
    private function emptyJenis(): array
    {
        return [
            'jumlah'         => 0,
            'status'         => '',
            'rincian_status' => $this->emptyStatus(),
        ];
    }

    /** Placeholder rincian_status default (semua 0). */
    private function emptyStatus(): array
    {
        return ['menunggu_fo' => 0, 'diproses' => 0, 'btl' => 0, 'selesai' => 0];
    }
}