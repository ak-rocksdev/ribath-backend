<?php

namespace App\Services;

use App\Models\ImpersonationSession;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class AuthService
{
    public function attemptLogin(string $email, string $password): ?array
    {
        $user = User::where('email', $email)->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            return null;
        }

        if (! $user->is_active) {
            return null;
        }

        $token = $user->createToken('auth-token')->plainTextToken;

        return [
            'user' => $this->userPayload($user),
            'token' => $token,
            'session_timeout_minutes' => config('auth.frontend_session_timeout'),
            'token_expires_in_minutes' => config('sanctum.expiration'),
        ];
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()->delete();
    }

    public function getAuthenticatedUser(User $user): array
    {
        return $this->userPayload($user) + [
            'session_timeout_minutes' => config('auth.frontend_session_timeout'),
            'token_expires_in_minutes' => config('sanctum.expiration'),
        ];
    }

    /**
     * Satu-satunya tempat bentuk user ditulis.
     *
     * Respons login dan /auth/me dulu menyusunnya sendiri-sendiri, dan field
     * yang lupa ditambahkan di salah satunya membuat "baru login" berbeda dari
     * "setelah refresh". Dikunci oleh tests/Feature/Auth/AuthPayloadShapeTest.php.
     */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'is_active' => $user->is_active,
            'must_change_password' => $user->must_change_password,
            'roles' => $user->getRoleNames(),
            'permissions' => $user->getAllPermissions()->pluck('name'),
            'teacher' => $this->linkedTeacherSummary($user),
            'children' => $this->linkedChildrenSummary($user),
            'impersonation' => $this->impersonationState($user),
        ];
    }

    /**
     * Keadaan penyamaran sesi ini. UI memakainya untuk memasang spanduk yang
     * mengingatkan bahwa tindakan saat ini tercatat atas nama orang lain.
     *
     * Dibaca langsung dari tabel, bukan lewat ImpersonationService, karena
     * service itu sendiri memanggil AuthService untuk menyusun payload —
     * memanggil baliknya akan melingkar.
     *
     * @return array<string, mixed>
     */
    private function impersonationState(User $user): array
    {
        $token = $user->currentAccessToken();

        // TransientToken (sesi tanpa token sungguhan, mis. actingAs) tidak punya
        // properti `name`; membacanya langsung melempar dan membuat /auth/me 500.
        if (! $token instanceof PersonalAccessToken || $token->name !== config('impersonation.token_name')) {
            // Bukan sesi samaran. UI tetap perlu tahu apakah akun ini boleh
            // memulai penyamaran, supaya tombolnya tidak ditawarkan kepada
            // orang yang pasti akan ditolak.
            return ['active' => false, 'can_start' => $this->mayStartImpersonation($user)];
        }

        $sesi = ImpersonationSession::with('impersonator')
            ->where('impersonated_id', $user->id)
            ->whereNull('ended_at')
            ->latest('started_at')
            ->first();

        if (! $sesi) {
            return ['active' => false, 'can_start' => $this->mayStartImpersonation($user)];
        }

        return [
            'active' => true,
            // Tidak boleh berantai: sesi samaran tidak memulai penyamaran baru.
            'can_start' => false,
            'by' => [
                'id' => $sesi->impersonator->id,
                'name' => $sesi->impersonator->name,
                'email' => $sesi->impersonator->email,
            ],
        ];
    }

    /**
     * Syaratnya dua, bukan salah satu: super_admin DAN ada di daftar izin.
     * Aturan yang sama ditegakkan ulang di ImpersonationService saat penyamaran
     * benar-benar dimulai — yang di sini hanya menentukan tampil atau tidaknya UI.
     */
    private function mayStartImpersonation(User $user): bool
    {
        $diizinkan = config('impersonation.allowed_emails', []);

        return $diizinkan !== []
            && in_array($user->email, $diizinkan, true)
            && $user->hasRole('super_admin');
    }

    /**
     * The Ustadz linked to an Akun Ustadz — the Ustadz penyimak the Log
     * Setoran form locks to — or null for an account without one.
     *
     * @return array{id: string, full_name: string}|null
     */
    private function linkedTeacherSummary(User $user): ?array
    {
        $linkedTeacher = $user->teacher;

        return $linkedTeacher === null ? null : [
            'id' => $linkedTeacher->id,
            'full_name' => $linkedTeacher->full_name,
        ];
    }

    /**
     * The Santri an Akun Wali is the guardian of — what the portal's child card
     * reads, and the identity every later wali screen scopes itself by. Always a
     * list, empty for an account with none: the frontend renders one card per
     * entry, so a silent single-pick would hide a child from his parent.
     *
     * A Santri who has left or graduated stays on the list with his status; only
     * a soft-deleted record drops out.
     *
     * @return list<array{id: string, full_name: string, class_level: string|null, program: string, status: string, entry_date: string|null}>
     */
    private function linkedChildrenSummary(User $user): array
    {
        $schoolId = School::where('is_active', true)->value('id');
        if ($schoolId === null || $user->school_id !== $schoolId || ! $user->roles()->where('name', 'wali_santri')->exists()) {
            return [];
        }

        return $user->guardianStudents()
            ->where('students.school_id', $schoolId)
            ->wherePivot('school_id', $schoolId)
            ->with('classLevel')
            ->orderBy('students.entry_date')
            ->orderBy('students.full_name')
            ->orderBy('students.id')
            ->get()
            ->map(fn (Student $child): array => [
                'id' => $child->id,
                'full_name' => $child->full_name,
                'class_level' => $child->classLevel?->label,
                'program' => $child->program,
                'status' => $child->status,
                'entry_date' => $child->entry_date?->toDateString(),
            ])
            ->all();
    }

    /**
     * The user's own password change; it also completes a required one (wajib
     * ganti password). Every other session of the account is signed out — a
     * token obtained with the old (e.g. temporary) password must not outlive
     * it — while the session that made the change keeps working. Without a
     * token session (null) every token is revoked.
     */
    public function changePassword(User $user, string $newPassword, ?PersonalAccessToken $currentAccessToken): void
    {
        DB::transaction(function () use ($user, $newPassword, $currentAccessToken) {
            $user->update([
                'password' => Hash::make($newPassword),
                'must_change_password' => false,
            ]);

            $user->tokens()
                ->when($currentAccessToken !== null, fn ($tokensQuery) => $tokensQuery->whereKeyNot($currentAccessToken->getKey()))
                ->delete();
        });
    }
}
