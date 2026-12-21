<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TrackingPilkbService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrackingPilkbPublikController extends Controller
{
    public function __construct(private TrackingPilkbService $service) {}

    /**
     * GET /api/public/tracking-pilkb/gabungan?tahun=2026
     * Halaman utama: kenaikan pangkat + pensiun per OPD.
     */
    public function gabungan(Request $request): JsonResponse
    {
        $tahun = $this->resolveTahun($request);
        if ($tahun instanceof JsonResponse) {
            return $tahun;
        }

        return response()->json($this->service->getMerged($tahun));
    }

    /**
     * GET /api/public/tracking-pilkb?jenis=pensiun&tahun=2026
     * GET /api/public/tracking-pilkb?jenis=kenaikan_pangkat&tahun=2026
     */
    public function index(Request $request): JsonResponse
    {
        $jenis = (string) $request->jenis;

        if (!in_array($jenis, TrackingPilkbService::VALID_JENIS, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Parameter jenis wajib diisi: '
                    . implode(' / ', TrackingPilkbService::VALID_JENIS),
            ], 422);
        }

        $tahun = $this->resolveTahun($request);
        if ($tahun instanceof JsonResponse) {
            return $tahun;
        }

        return response()->json($this->service->getByJenis($jenis, $tahun));
    }

    /**
     * Ambil & validasi tahun dari request.
     * Kembalikan int (valid) atau JsonResponse 422 (invalid).
     */
    private function resolveTahun(Request $request): int|JsonResponse
    {
        $tahun = (int) ($request->tahun
            ?? config('services.pilkb.periode_tahun', now()->year));

        $max = (int) now()->addYear()->year;

        if ($tahun < 2000 || $tahun > $max) {
            return response()->json([
                'success' => false,
                'message' => 'Parameter tahun tidak valid.',
            ], 422);
        }

        return $tahun;
    }
}