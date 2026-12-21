<?php

namespace App\Http\Controllers\Api\Operator;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        private DashboardService $service
    ) {}

    /**
     * GET /api/operator/dashboard
     * Untuk operator, hanya statistik pengaduan bidangnya.
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->service->operatorDashboard($request->user()),
        ]);
    }
}