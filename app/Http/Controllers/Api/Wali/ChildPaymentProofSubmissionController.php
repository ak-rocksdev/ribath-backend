<?php

namespace App\Http\Controllers\Api\Wali;

use App\Http\Controllers\Controller;
use App\Http\Requests\Keuangan\StorePaymentProofSubmissionRequest;
use App\Services\Keuangan\PaymentProofSubmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChildPaymentProofSubmissionController extends Controller
{
    public function __construct(private readonly PaymentProofSubmissionService $submissions) {}

    public function index(Request $request, string $student): JsonResponse
    {
        $submissions = $this->submissions->listings($request->user(), $student, max(1, min(50, $request->integer('per_page', 15))));

        return $this->paginatedResponse($submissions)->header('Cache-Control', 'private, no-store');
    }

    public function store(StorePaymentProofSubmissionRequest $request, string $student, string $bill): JsonResponse
    {
        $submission = $this->submissions->submit($request->user(), $student, $bill, $request->validated(), $request->file('proof'));

        return $this->successResponse($submission, 'Bukti pembayaran menunggu verifikasi.', 201)->header('Cache-Control', 'private, no-store');
    }

    public function proof(Request $request, string $student, string $submission): StreamedResponse
    {
        return $this->submissions->proof($request->user(), $student, $submission);
    }
}
