<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ImpersonationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ImpersonationController extends Controller
{
    public function __construct(private readonly ImpersonationService $impersonation) {}

    public function start(Request $request, User $user): JsonResponse
    {
        $hasil = $this->impersonation->start($request->user(), $user, $request->ip());

        return $this->successResponse($hasil, "Sekarang menyamar sebagai {$user->name}.");
    }

    public function stop(Request $request): JsonResponse
    {
        $hasil = $this->impersonation->stop($request->user());

        return $this->successResponse($hasil, 'Kembali ke akun Anda sendiri.');
    }
}
