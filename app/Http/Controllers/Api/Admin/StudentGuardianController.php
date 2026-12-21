<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\User;
use App\Services\GuardianRelationshipService;
use Illuminate\Http\JsonResponse;

class StudentGuardianController extends Controller
{
    public function __construct(private GuardianRelationshipService $relationships) {}

    public function index(Student $student): JsonResponse
    {
        return $this->successResponse($this->relationships->list($student));
    }

    public function store(Student $student, User $user): JsonResponse
    {
        $this->relationships->attach($student, $user);

        return $this->successResponse();
    }

    public function destroy(Student $student, User $user): JsonResponse
    {
        $this->relationships->detach($student, $user);

        return $this->successResponse();
    }
}
