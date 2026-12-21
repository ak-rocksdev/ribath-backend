<?php

namespace App\Services;

use App\Exceptions\ActiveSemesterUnavailableException;
use App\Models\AcademicYear;
use App\Models\School;
use App\Models\Student;
use App\Models\TeachingSchedule;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Jadwal Anak: the weekly schedule of the active Semester Akademik for one
 * child of the requesting wali. Every request re-checks the wali role, the
 * active school and the guardian_student link, so a revoked link closes
 * access on the next request even while the token lives on. Nothing the
 * client sends (wali, kelas, semester) is taken as authority.
 */
class WaliScheduleService
{
    public function __construct(private TeachingScheduleService $teachingScheduleService) {}

    /**
     * @return array{student: array{id: string, full_name: string, status: string}, academic_year: array{id: string, name: string}, semester: int, state: 'ready'|'no_class'|'inactive', schedules: array<int, array<string, mixed>>}
     */
    public function forChild(User $wali, Student $student): array
    {
        $schoolId = School::activeOrFail()->id;
        abort_unless($this->isLinkedChild($wali, $student, $schoolId), 404);

        $academicYear = $this->activeAcademicYear($schoolId);
        $semester = (int) $academicYear->active_semester;

        $state = match (true) {
            $student->status !== Student::STATUS_ACTIVE => 'inactive',
            $student->class_level_id === null => 'no_class',
            default => 'ready',
        };

        $schedules = $state === 'ready'
            ? $this->teachingScheduleService
                ->listActiveSchedulesForClassLevel($student->class_level_id, $academicYear->id, $semester)
                ->map(fn (TeachingSchedule $schedule): array => $this->present($schedule))
                ->all()
            : [];

        return [
            'student' => ['id' => $student->id, 'full_name' => $student->full_name, 'status' => $student->status],
            'academic_year' => ['id' => $academicYear->id, 'name' => $academicYear->name],
            'semester' => $semester,
            'state' => $state,
            'schedules' => $schedules,
        ];
    }

    private function isLinkedChild(User $wali, Student $student, string $schoolId): bool
    {
        return $wali->school_id === $schoolId
            && $student->school_id === $schoolId
            && $wali->hasRole('wali_santri')
            && DB::table('guardian_student')
                ->where('user_id', $wali->id)
                ->where('student_id', $student->id)
                ->where('school_id', $schoolId)
                ->exists();
    }

    private function activeAcademicYear(string $schoolId): AcademicYear
    {
        $active = AcademicYear::where('school_id', $schoolId)->where('is_active', true)->limit(2)->get();

        if ($active->count() !== 1 || ! in_array((int) $active->first()->active_semester, [1, 2], true)) {
            throw new ActiveSemesterUnavailableException;
        }

        return $active->first();
    }

    /** @return array<string, mixed> */
    private function present(TeachingSchedule $schedule): array
    {
        return [
            'id' => $schedule->id,
            'day_of_week' => $schedule->day_of_week,
            'time_slot' => [
                'label' => $schedule->timeSlot?->label,
                'type' => $schedule->timeSlot?->type,
                'start_time' => $schedule->timeSlot?->start_time,
                'end_time' => $schedule->timeSlot?->end_time,
                'sort_order' => $schedule->timeSlot?->sort_order,
            ],
            'subject_book' => $schedule->subjectBook ? ['title' => $schedule->subjectBook->title] : null,
            'teacher' => $schedule->teacher ? ['full_name' => $schedule->teacher->full_name] : null,
        ];
    }
}
