<?php

namespace App\Http\Controllers\Api\Wali;

use App\Http\Controllers\Controller;
use App\Services\Keuangan\WaliFinanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChildFinanceController extends Controller
{
    public function __construct(private readonly WaliFinanceService $finance) {}

    public function bills(Request $request, string $student): JsonResponse
    {
        $bills = $this->finance->bills($request->user(), $student, $this->pageSize($request));

        return $this->paginatedResponse($bills)->header('Cache-Control', 'private, no-store');
    }

    public function payments(Request $request, string $student): JsonResponse
    {
        $payments = $this->finance->payments($request->user(), $student, $this->pageSize($request));

        return $this->paginatedResponse($payments)->header('Cache-Control', 'private, no-store');
    }

    private function pageSize(Request $request): int
    {
        return max(1, min(50, $request->integer('per_page', 15)));
    }
}
