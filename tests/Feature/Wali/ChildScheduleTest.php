<?php

use App\Models\AcademicYear;
use App\Models\ClassLevel;
use App\Models\School;
use App\Models\Student;
use App\Models\SubjectBook;
use App\Models\Teacher;
use App\Models\TeachingSchedule;
use App\Models\TimeSlot;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

/*
 * Jadwal Anak: a wali reads the weekly schedule of the active Semester
 * Akademik for one of HIS linked children, and nobody else's. Ownership is
 * checked on every request, so a revoked link closes access at once even
 * while the token lives on.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    $this->school = School::factory()->create();
    $this->year = AcademicYear::factory()->create([
        'school_id' => $this->school->id,
        'is_active' => true,
        'active_semester' => 1,
    ]);
    $this->ibtida2 = ClassLevel::factory()->create(['school_id' => $this->school->id, 'slug' => 'ibtida_2', 'label' => 'Ibtida 2', 'sort_order' => 1]);
    $this->tsanawiyah1 = ClassLevel::factory()->create(['school_id' => $this->school->id, 'slug' => 'tsanawiyah_1', 'label' => 'Tsanawiyah 1', 'sort_order' => 2]);

    $this->wali = User::factory()->create(['school_id' => $this->school->id]);
    $this->wali->assignRole('wali_santri');
    $this->child = Student::factory()->create([
        'school_id' => $this->school->id,
        'status' => Student::STATUS_ACTIVE,
        'class_level' => 'ibtida_2',
        'class_level_id' => $this->ibtida2->id,
    ]);
    linkGuardian($this->child, $this->wali);
});

function linkGuardian(Student $student, User $guardian): void
{
    $student->guardians()->attach($guardian->id, ['school_id' => $student->school_id]);
}

/** @param  array<string, mixed>  $attributes */
function childSchedule(object $test, array $attributes = []): TeachingSchedule
{
    $classLevelIds = $attributes['class_level_ids'] ?? [$test->ibtida2->id];
    unset($attributes['class_level_ids']);

    return TeachingSchedule::factory()->create(array_merge([
        'school_id' => $test->school->id,
        'academic_year_id' => $test->year->id,
        'semester' => 1,
        'day_of_week' => 'monday',
        'time_slot_id' => TimeSlot::factory()->create(['school_id' => $test->school->id, 'sort_order' => 1]),
        'subject_book_id' => SubjectBook::factory()->create(['school_id' => $test->school->id]),
        'teacher_id' => Teacher::factory()->create(['school_id' => $test->school->id, 'user_id' => null]),
        'class_level_ids' => $classLevelIds,
    ], $attributes));
}

function scheduleUrl(Student $student): string
{
    return "/api/v1/wali/children/{$student->id}/schedule";
}

test('wali sees only own child schedule', function (): void {
    childSchedule($this);

    $this->actingAs($this->wali)->getJson(scheduleUrl($this->child))
        ->assertOk()
        ->assertJsonPath('data.student.id', $this->child->id)
        ->assertJsonPath('data.state', 'ready')
        ->assertJsonCount(1, 'data.schedules');

    // An account without the role or the permission is refused outright.
    $stranger = User::factory()->create(['school_id' => $this->school->id]);
    $this->actingAs($stranger)->getJson(scheduleUrl($this->child))->assertForbidden();

    // Another wali, a deleted child and a child of another school all read as "not found".
    $otherWali = User::factory()->create(['school_id' => $this->school->id]);
    $otherWali->assignRole('wali_santri');
    $this->actingAs($otherWali)->getJson(scheduleUrl($this->child))->assertNotFound();

    $deleted = Student::factory()->create(['school_id' => $this->school->id, 'class_level_id' => $this->ibtida2->id]);
    linkGuardian($deleted, $this->wali);
    $deleted->delete();
    $this->actingAs($this->wali)->getJson(scheduleUrl($deleted))->assertNotFound();

    $otherSchool = School::factory()->inactive()->create();
    $foreign = Student::factory()->create(['school_id' => $otherSchool->id]);
    $foreign->guardians()->attach($this->wali->id, ['school_id' => $otherSchool->id]);
    $this->actingAs($this->wali)->getJson(scheduleUrl($foreign))->assertNotFound();

    $this->actingAs($this->wali)->getJson('/api/v1/wali/children/'.fake()->uuid().'/schedule')->assertNotFound();
});

test('schedule uses active semester and includes combined class', function (): void {
    $subuh = TimeSlot::factory()->create(['school_id' => $this->school->id, 'type' => TimeSlot::TYPE_PRAYER_BASED, 'label' => "Ba'da Subuh", 'start_time' => null, 'end_time' => null, 'sort_order' => 1]);
    $isya = TimeSlot::factory()->create(['school_id' => $this->school->id, 'type' => TimeSlot::TYPE_PRAYER_BASED, 'label' => "Ba'da Isya", 'start_time' => null, 'end_time' => null, 'sort_order' => 9]);

    $sundayIsya = childSchedule($this, ['day_of_week' => 'sunday', 'time_slot_id' => $isya->id]);
    $mondayIsya = childSchedule($this, ['day_of_week' => 'monday', 'time_slot_id' => $isya->id, 'class_level_ids' => [$this->ibtida2->id, $this->tsanawiyah1->id]]);
    $mondaySubuh = childSchedule($this, ['day_of_week' => 'monday', 'time_slot_id' => $subuh->id]);

    // Not for this child: other semester, other class, inactive, other year.
    childSchedule($this, ['semester' => 2]);
    childSchedule($this, ['class_level_ids' => [$this->tsanawiyah1->id]]);
    childSchedule($this, ['is_active' => false]);
    $pastYear = AcademicYear::factory()->create(['school_id' => $this->school->id, 'is_active' => false]);
    childSchedule($this, ['academic_year_id' => $pastYear->id]);

    $response = $this->actingAs($this->wali)->getJson(scheduleUrl($this->child))->assertOk();

    $response->assertJsonPath('data.academic_year.id', $this->year->id)
        ->assertJsonPath('data.semester', 1)
        ->assertJsonPath('data.state', 'ready');
    expect(collect($response->json('data.schedules'))->pluck('id')->all())
        ->toBe([$mondaySubuh->id, $mondayIsya->id, $sundayIsya->id]);
    $response->assertJsonPath('data.schedules.0.time_slot.label', "Ba'da Subuh")
        ->assertJsonPath('data.schedules.0.time_slot.type', TimeSlot::TYPE_PRAYER_BASED)
        ->assertJsonPath('data.schedules.0.time_slot.start_time', null);

    $first = $response->json('data.schedules.0');
    expect(array_keys($first))->toEqualCanonicalizing(['id', 'day_of_week', 'time_slot', 'subject_book', 'teacher'])
        ->and(array_keys($first['time_slot']))->toEqualCanonicalizing(['label', 'type', 'start_time', 'end_time', 'sort_order'])
        ->and(array_keys($first['subject_book']))->toBe(['title'])
        ->and(array_keys($first['teacher']))->toBe(['full_name']);
});

test('missing class, inactive child and missing active semester are distinct', function (): void {
    childSchedule($this);

    // Jadwal kosong yang sebenarnya: ready dengan [].
    $empty = Student::factory()->create(['school_id' => $this->school->id, 'status' => Student::STATUS_ACTIVE, 'class_level_id' => $this->tsanawiyah1->id]);
    linkGuardian($empty, $this->wali);
    $this->actingAs($this->wali)->getJson(scheduleUrl($empty))
        ->assertOk()->assertJsonPath('data.state', 'ready')->assertJsonPath('data.schedules', []);

    $noClass = Student::factory()->create(['school_id' => $this->school->id, 'status' => Student::STATUS_ACTIVE, 'class_level' => null, 'class_level_id' => null]);
    linkGuardian($noClass, $this->wali);
    $this->actingAs($this->wali)->getJson(scheduleUrl($noClass))
        ->assertOk()->assertJsonPath('data.state', 'no_class')->assertJsonPath('data.schedules', []);

    $graduated = Student::factory()->create(['school_id' => $this->school->id, 'status' => Student::STATUS_GRADUATED, 'class_level_id' => $this->ibtida2->id]);
    linkGuardian($graduated, $this->wali);
    $this->actingAs($this->wali)->getJson(scheduleUrl($graduated))
        ->assertOk()->assertJsonPath('data.state', 'inactive')->assertJsonPath('data.schedules', []);

    $this->year->update(['is_active' => false]);
    $this->actingAs($this->wali)->getJson(scheduleUrl($this->child))
        ->assertStatus(503)
        ->assertExactJson([
            'success' => false,
            'message' => 'Semester aktif belum tersedia',
            'code' => 'ACTIVE_SEMESTER_UNAVAILABLE',
        ]);

    // Two active years is not a single active period either.
    $this->year->update(['is_active' => true]);
    AcademicYear::factory()->create(['school_id' => $this->school->id, 'is_active' => true]);
    $this->actingAs($this->wali)->getJson(scheduleUrl($this->child))
        ->assertStatus(503)->assertJsonPath('code', 'ACTIVE_SEMESTER_UNAVAILABLE');
});

test('revoked relation cannot access with existing token', function (): void {
    childSchedule($this);
    $token = $this->wali->createToken('test')->plainTextToken;
    $headers = ['Authorization' => "Bearer {$token}"];

    $this->getJson(scheduleUrl($this->child), $headers)->assertOk();

    $admin = User::factory()->create(['school_id' => $this->school->id]);
    $admin->assignRole('super_admin');
    $this->actingAs($admin)->deleteJson("/api/v1/students/{$this->child->id}/guardians/{$this->wali->id}")->assertOk();

    app('auth')->forgetGuards();
    $this->getJson(scheduleUrl($this->child), $headers)->assertNotFound();

    // Broad permissions do not stand in for the relationship.
    app('auth')->forgetGuards();
    $this->actingAs($admin)->getJson(scheduleUrl($this->child))->assertNotFound();

    // A linked account whose wali role was removed is refused too.
    linkGuardian($this->child, $this->wali);
    $this->wali->removeRole('wali_santri');
    app('auth')->forgetGuards();
    $this->getJson(scheduleUrl($this->child), $headers)->assertForbidden();
});
