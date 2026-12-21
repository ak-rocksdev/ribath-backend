<?php

namespace App\Http\Controllers\Api\Wali;

use App\Exceptions\ActiveSemesterUnavailableException;
use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\WaliScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Jadwal Anak: GET /wali/children/{student}/schedule.
 */
class ChildScheduleController extends Controller
{
    public function __construct(private WaliScheduleService $waliScheduleService) {}

    public function show(Request $request, Student $student): JsonResponse
    {
        try {
            $schedule = $this->waliScheduleService->forChild($request->user(), $student);
        } catch (ActiveSemesterUnavailableException) {
            return $this->errorResponse('Semester aktif belum tersedia', code: 503, errorCode: 'ACTIVE_SEMESTER_UNAVAILABLE');
        }

        return $this->successResponse($schedule, 'Jadwal anak berhasil diambil');
    }
}
