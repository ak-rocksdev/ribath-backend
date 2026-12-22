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
        $state = $request->validate([
            'state' => ['nullable', 'string', 'in:'.WaliFinanceService::BILL_STATE_OPEN.','.WaliFinanceService::BILL_STATE_SETTLED],
        ])['state'] ?? null;
        $bills = $this->finance->bills($request->user(), $student, $this->pageSize($request), $state);
        $response = $this->paginatedResponse($bills);
        $payload = $response->getData(true);
        $payload['meta']['summary'] = $this->finance->billSummary($request->user(), $student);

        return $response->setData($payload)->header('Cache-Control', 'private, no-store');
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
