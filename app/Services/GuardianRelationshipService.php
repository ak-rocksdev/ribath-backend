<?php

namespace App\Services;

use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class GuardianRelationshipService
{
    public function list(Student $student): Collection
    {
        $schoolId = School::activeOrFail()->id;
        abort_unless($student->school_id === $schoolId, 404);

        return $student->guardians()
            ->where('users.school_id', $schoolId)
            ->wherePivot('school_id', $schoolId)
            ->orderBy('users.name')
            ->get(['users.id', 'users.name', 'users.email', 'users.is_active'])
            ->map(fn (User $guardian): array => [
                'id' => $guardian->id,
                'name' => $guardian->name,
                'email' => $guardian->email,
                'is_active' => $guardian->is_active,
            ]);
    }

    public function attach(Student $student, User $guardian): void
    {
        $schoolId = School::activeOrFail()->id;
        abort_unless($student->school_id === $schoolId && $guardian->school_id === $schoolId, 404);
        abort_unless($guardian->is_active && $guardian->hasRole('wali_santri'), 404);
        abort_if(DB::table('guardian_student')
            ->where('student_id', $student->id)->where('user_id', $guardian->id)
            ->where('school_id', '!=', $schoolId)->exists(), 404);

        DB::table('guardian_student')->insertOrIgnore([
            'student_id' => $student->id,
            'user_id' => $guardian->id,
            'school_id' => $schoolId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function detach(Student $student, User $guardian): void
    {
        $schoolId = School::activeOrFail()->id;
        abort_unless($student->school_id === $schoolId && $guardian->school_id === $schoolId, 404);
        DB::table('guardian_student')->where('student_id', $student->id)
            ->where('user_id', $guardian->id)->where('school_id', $schoolId)->delete();
    }
}
