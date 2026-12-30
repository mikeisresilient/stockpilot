<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Services\Business\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function show(
        Request $request,
        Business $business,
        DashboardService $dashboardService
    ): JsonResponse {
        return response()->json(
            $dashboardService->summary($request->user(), $business)
        );
    }
}
