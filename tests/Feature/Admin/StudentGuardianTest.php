<?php

use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->school = School::factory()->create();
    $this->seed(RolePermissionSeeder::class);
    Role::firstOrCreate(['name' => 'wali_santri', 'guard_name' => 'web']);
    $this->admin = User::factory()->create(['school_id' => $this->school->id]);
    $this->admin->assignRole('super_admin');
});

test('admin can link multiple guardians and revoke only one', function (): void {
    $student = Student::factory()->create(['school_id' => $this->school->id]);
    $otherStudent = Student::factory()->create(['school_id' => $this->school->id]);
    $first = User::factory()->create(['school_id' => $this->school->id]);
    $second = User::factory()->create(['school_id' => $this->school->id]);
    $first->assignRole('wali_santri');
    $second->assignRole('wali_santri');
    $this->actingAs($this->admin);

    $this->putJson("/api/v1/students/{$student->id}/guardians/{$first->id}")->assertOk();
    $this->putJson("/api/v1/students/{$student->id}/guardians/{$first->id}")->assertOk();
    $this->putJson("/api/v1/students/{$student->id}/guardians/{$second->id}")->assertOk();
    $this->putJson("/api/v1/students/{$otherStudent->id}/guardians/{$first->id}")->assertOk();
    $this->getJson("/api/v1/students/{$student->id}/guardians")
        ->assertOk()->assertJsonCount(2, 'data');

    $this->deleteJson("/api/v1/students/{$student->id}/guardians/{$first->id}")->assertOk();
    $this->deleteJson("/api/v1/students/{$student->id}/guardians/{$first->id}")->assertOk();
    $this->getJson("/api/v1/students/{$student->id}/guardians")
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $second->id);
    $this->getJson("/api/v1/students/{$otherStudent->id}/guardians")
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first->id);
    $this->assertDatabaseHas('users', ['id' => $first->id, 'deleted_at' => null]);
});

test('linking rejects ineligible accounts and cross school students', function (): void {
    $student = Student::factory()->create(['school_id' => $this->school->id]);
    $otherSchool = School::factory()->inactive()->create();
    $otherStudent = Student::factory()->create(['school_id' => $otherSchool->id]);
    $wrongRole = User::factory()->create(['school_id' => $this->school->id]);
    $inactive = User::factory()->inactive()->create(['school_id' => $this->school->id]);
    $otherSchoolGuardian = User::factory()->create(['school_id' => $otherSchool->id]);
    $deleted = User::factory()->create(['school_id' => $this->school->id]);
    foreach ([$inactive, $otherSchoolGuardian, $deleted] as $guardian) {
        $guardian->assignRole('wali_santri');
    }
    $deleted->delete();
    $this->actingAs($this->admin);

    foreach ([$wrongRole, $inactive, $otherSchoolGuardian, $deleted] as $guardian) {
        $this->putJson("/api/v1/students/{$student->id}/guardians/{$guardian->id}")->assertNotFound();
    }
    $this->getJson("/api/v1/students/{$otherStudent->id}/guardians")->assertNotFound();
    expect(DB::table('guardian_student')->count())->toBe(0);
});

test('guardian relationships require both student and user permissions', function (): void {
    $student = Student::factory()->create(['school_id' => $this->school->id]);
    $guardian = User::factory()->create(['school_id' => $this->school->id]);
    $guardian->assignRole('wali_santri');
    $studentOnly = User::factory()->create(['school_id' => $this->school->id]);
    $studentOnly->givePermissionTo('view-students', 'edit-students');
    $usersOnly = User::factory()->create(['school_id' => $this->school->id]);
    $usersOnly->givePermissionTo('view-users');

    foreach ([$studentOnly, $usersOnly] as $account) {
        $this->actingAs($account)->getJson("/api/v1/students/{$student->id}/guardians")->assertForbidden();
        $this->actingAs($account)->putJson("/api/v1/students/{$student->id}/guardians/{$guardian->id}")->assertForbidden();
        $this->actingAs($account)->deleteJson("/api/v1/students/{$student->id}/guardians/{$guardian->id}")->assertForbidden();
    }
    expect(DB::table('guardian_student')->count())->toBe(0);
});

test('student endpoints hide other schools and do not expose guardian accounts', function (): void {
    $guardian = User::factory()->create(['school_id' => $this->school->id]);
    $guardian->assignRole('wali_santri');
    $student = Student::factory()->create(['school_id' => $this->school->id]);
    $foreignStudent = Student::factory()->create(['school_id' => School::factory()->inactive()->create()->id]);
    $student->guardians()->attach($guardian->id, ['school_id' => $this->school->id]);
    $reader = User::factory()->create(['school_id' => $this->school->id]);
    $reader->givePermissionTo('view-students');

    $this->actingAs($reader)->getJson('/api/v1/students')
        ->assertOk()->assertJsonMissing(['id' => $foreignStudent->id])->assertDontSee($guardian->email);
    $this->getJson("/api/v1/students/{$student->id}")
        ->assertOk()->assertJsonMissingPath('data.guardians')->assertDontSee($guardian->email);
    $this->getJson("/api/v1/students/{$foreignStudent->id}")->assertNotFound();
});

test('user relationships are scoped to active school including the pivot', function (): void {
    $guardian = User::factory()->create(['school_id' => $this->school->id]);
    $foreignSchool = School::factory()->inactive()->create();
    $foreignGuardian = User::factory()->create(['school_id' => $foreignSchool->id]);
    $local = Student::factory()->create(['school_id' => $this->school->id]);
    $foreign = Student::factory()->create(['school_id' => $foreignSchool->id]);
    $wrongPivot = Student::factory()->create(['school_id' => $this->school->id]);
    $local->guardians()->attach($guardian->id, ['school_id' => $this->school->id]);
    $foreign->guardians()->attach($guardian->id, ['school_id' => $this->school->id]);
    $wrongPivot->guardians()->attach($guardian->id, ['school_id' => $foreignSchool->id]);

    $this->actingAs($this->admin)->getJson("/api/v1/users/{$foreignGuardian->id}/relationships")->assertNotFound();
    $this->getJson("/api/v1/users/{$guardian->id}/relationships")
        ->assertOk()->assertJsonCount(1, 'data.guardian_students')
        ->assertJsonPath('data.guardian_students.0.id', $local->id);
});

test('legacy single guardian field is rejected even when null', function (string $method): void {
    $student = Student::factory()->create(['school_id' => $this->school->id]);
    $this->actingAs($this->admin);

    $response = $method === 'create'
        ? $this->postJson('/api/v1/students', [
            'full_name' => 'Synthetic Student',
            'birth_date' => '2012-01-01',
            'gender' => 'L',
            'program' => 'regular',
            'entry_date' => '2025-07-01',
            'guardian_user_id' => null,
        ])
        : $this->putJson("/api/v1/students/{$student->id}", ['guardian_user_id' => null]);

    $response->assertUnprocessable()->assertJsonValidationErrors('guardian_user_id');
})->with(['create', 'update']);

test('manual student creation atomically links multiple existing guardians', function (): void {
    $first = User::factory()->create(['school_id' => $this->school->id]);
    $second = User::factory()->create(['school_id' => $this->school->id]);
    $first->assignRole('wali_santri');
    $second->assignRole('wali_santri');
    $payload = [
        'full_name' => 'Synthetic New Student',
        'birth_date' => '2012-01-01',
        'gender' => 'L',
        'program' => 'regular',
        'entry_date' => '2025-07-01',
        'guardian_user_ids' => [$first->id, $second->id],
    ];
    $this->actingAs($this->admin)->postJson('/api/v1/students', $payload)
        ->assertCreated()->assertJsonPath('data.full_name', 'Synthetic New Student');
    $student = Student::where('full_name', 'Synthetic New Student')->firstOrFail();
    $this->assertDatabaseHas('guardian_student', ['student_id' => $student->id, 'user_id' => $first->id]);
    $this->assertDatabaseHas('guardian_student', ['student_id' => $student->id, 'user_id' => $second->id]);

    $payload['full_name'] = 'Synthetic Invalid Student';
    $payload['guardian_user_ids'] = [$first->id, 9999999];
    $this->postJson('/api/v1/students', $payload)->assertUnprocessable();
    $this->assertDatabaseMissing('students', ['full_name' => 'Synthetic Invalid Student']);

    unset($payload['guardian_user_ids']);
    $payload['guardian_user_id'] = $first->id;
    $this->postJson('/api/v1/students', $payload)->assertUnprocessable();
    $this->putJson("/api/v1/students/{$student->id}", ['guardian_user_id' => null])->assertUnprocessable();
});

test('non-numeric or oversized guardian ids are a validation error, not a server error', function (mixed $badId): void {
    $this->actingAs($this->admin)->postJson('/api/v1/students', [
        'full_name' => 'Santri Validasi',
        'birth_date' => '2014-01-01',
        'gender' => 'L',
        'program' => 'regular',
        'guardian_user_ids' => [$badId],
    ])->assertUnprocessable()->assertJsonValidationErrors('guardian_user_ids.0');

    $this->assertDatabaseMissing('students', ['full_name' => 'Santri Validasi']);
})->with(['abc', '99999999999999999999']);
