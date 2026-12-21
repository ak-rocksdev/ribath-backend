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
    $this->guardian = User::factory()->create(['school_id' => $this->school->id, 'password' => bcrypt('synthetic-password')]);
    $this->guardian->assignRole('wali_santri');
});

test('session lists every linked nondeleted child and removes access when role is revoked', function (): void {
    $active = Student::factory()->create(['school_id' => $this->school->id, 'status' => 'active']);
    $graduated = Student::factory()->create(['school_id' => $this->school->id, 'status' => 'graduated']);
    $deleted = Student::factory()->create(['school_id' => $this->school->id]);
    $foreign = Student::factory()->create(['school_id' => School::factory()->inactive()->create()->id]);
    foreach ([$active, $graduated, $deleted, $foreign] as $student) {
        DB::table('guardian_student')->insert(['student_id' => $student->id, 'user_id' => $this->guardian->id, 'school_id' => $this->school->id]);
    }
    $deleted->delete();
    $login = $this->postJson('/api/v1/auth/login', ['email' => $this->guardian->email, 'password' => 'synthetic-password']);
    $login->assertOk()->assertJsonCount(2, 'data.user.children');
    $token = $login->json('data.token');
    $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonCount(2, 'data.children');
    $this->guardian->removeRole('wali_santri');
    $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.children', []);
});

test('account without wali role or in a different school has no child summaries', function (): void {
    $student = Student::factory()->create(['school_id' => $this->school->id]);
    DB::table('guardian_student')->insert(['student_id' => $student->id, 'user_id' => $this->guardian->id, 'school_id' => $this->school->id]);
    $this->guardian->update(['school_id' => School::factory()->inactive()->create()->id]);
    $this->actingAs($this->guardian)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.children', []);
});
