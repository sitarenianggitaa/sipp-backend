<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __construct(
        private DashboardService $service
    ) {}

    /**
     * GET /api/admin/dashboard
     * Untuk admin + superadmin.
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->service->adminDashboard(),
        ]);
    }
}