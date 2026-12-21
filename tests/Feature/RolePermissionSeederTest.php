<?php

use App\Models\School;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

test('seeder creates roles and permissions', function () {
    $this->seed(RolePermissionSeeder::class);

    expect(Role::where('name', 'super_admin')->exists())->toBeTrue()
        ->and(Role::where('name', 'pengurus_pesantren')->exists())->toBeTrue()
        ->and(Role::where('name', 'ustadz')->exists())->toBeTrue()
        ->and(Role::where('name', 'wali_santri')->exists())->toBeTrue()
        ->and(Role::count())->toBe(4);

    expect(Permission::where('name', 'view-users')->exists())->toBeTrue()
        ->and(Permission::where('name', 'create-users')->exists())->toBeTrue()
        ->and(Permission::where('name', 'edit-users')->exists())->toBeTrue()
        ->and(Permission::where('name', 'delete-users')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-roles')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-settings')->exists())->toBeTrue()
        ->and(Permission::where('name', 'view-registrations')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-registrations')->exists())->toBeTrue()
        ->and(Permission::where('name', 'view-registration-periods')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-registration-periods')->exists())->toBeTrue()
        ->and(Permission::where('name', 'view-students')->exists())->toBeTrue()
        ->and(Permission::where('name', 'create-students')->exists())->toBeTrue()
        ->and(Permission::where('name', 'edit-students')->exists())->toBeTrue()
        ->and(Permission::where('name', 'delete-students')->exists())->toBeTrue()
        ->and(Permission::where('name', 'view-teachers')->exists())->toBeTrue()
        ->and(Permission::where('name', 'create-teachers')->exists())->toBeTrue()
        ->and(Permission::where('name', 'edit-teachers')->exists())->toBeTrue()
        ->and(Permission::where('name', 'delete-teachers')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-class-levels')->exists())->toBeTrue()
        ->and(Permission::where('name', 'view-academic-years')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-academic-years')->exists())->toBeTrue()
        ->and(Permission::where('name', 'view-time-slots')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-time-slots')->exists())->toBeTrue()
        ->and(Permission::where('name', 'view-subject-books')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-subject-books')->exists())->toBeTrue()
        ->and(Permission::where('name', 'view-subject-categories')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-subject-categories')->exists())->toBeTrue()
        ->and(Permission::where('name', 'view-schedules')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-schedules')->exists())->toBeTrue()
        ->and(Permission::where('name', 'view-own-child-schedules')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-school-profile')->exists())->toBeTrue()
        ->and(Permission::where('name', 'view-cashbook')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-cashbook')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-fee-types')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-fee-schedules')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-student-fees')->exists())->toBeTrue()
        ->and(Permission::where('name', 'view-student-fees')->exists())->toBeTrue()
        ->and(Permission::where('name', 'record-payments')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-grading-settings')->exists())->toBeTrue()
        ->and(Permission::where('name', 'view-grades')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-grades')->exists())->toBeTrue()
        ->and(Permission::where('name', 'view-attendance')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-attendance')->exists())->toBeTrue()
        ->and(Permission::where('name', 'view-memorization')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-memorization')->exists())->toBeTrue()
        ->and(Permission::where('name', 'view-own-grades')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-own-grades')->exists())->toBeTrue()
        ->and(Permission::where('name', 'view-own-attendance')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-own-attendance')->exists())->toBeTrue()
        ->and(Permission::where('name', 'view-own-memorization')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage-own-memorization')->exists())->toBeTrue()
        ->and(Permission::count())->toBe(51);
});

test('seeder assigns permissions to pengurus_pesantren', function () {
    $this->seed(RolePermissionSeeder::class);

    $pengurusPesantren = Role::findByName('pengurus_pesantren');

    expect($pengurusPesantren->hasPermissionTo('view-users'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('manage-settings'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('view-registrations'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('manage-registrations'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('view-registration-periods'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('manage-registration-periods'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('view-students'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('create-students'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('edit-students'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('delete-students'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('view-teachers'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('create-teachers'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('edit-teachers'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('delete-teachers'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('manage-class-levels'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('view-academic-years'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('manage-academic-years'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('view-time-slots'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('manage-time-slots'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('view-subject-books'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('manage-subject-books'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('view-subject-categories'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('manage-subject-categories'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('view-schedules'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('manage-schedules'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('manage-school-profile'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('view-cashbook'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('manage-cashbook'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('manage-fee-types'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('manage-fee-schedules'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('manage-student-fees'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('view-student-fees'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('record-payments'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('manage-grading-settings'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('view-grades'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('manage-grades'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('view-attendance'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('manage-attendance'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('view-memorization'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('manage-memorization'))->toBeTrue()
        ->and($pengurusPesantren->hasPermissionTo('delete-users'))->toBeFalse()
        ->and($pengurusPesantren->hasPermissionTo('manage-own-grades'))->toBeFalse();
});

test('seeder gives the ustadz role only the own-scope permissions and view-academic-years', function () {
    $this->seed(RolePermissionSeeder::class);

    $ustadz = Role::findByName('ustadz');

    expect($ustadz->permissions->pluck('name')->sort()->values()->all())->toBe([
        'manage-own-attendance',
        'manage-own-grades',
        'manage-own-memorization',
        'view-academic-years',
        'view-own-attendance',
        'view-own-grades',
        'view-own-memorization',
    ]);
});

test('seeder grants wali schedule permission without removing existing permissions', function () {
    $this->seed(RolePermissionSeeder::class);
    $wali = Role::findByName('wali_santri');
    $wali->givePermissionTo('view-students');
    $this->seed(RolePermissionSeeder::class);
    expect($wali->fresh()->hasPermissionTo('view-own-child-schedules'))->toBeTrue()
        ->and($wali->fresh()->hasPermissionTo('view-students'))->toBeTrue();
});

test('seeder creates the ustadz role on the same guard as the other roles', function () {
    $this->seed(RolePermissionSeeder::class);

    expect(Role::findByName('ustadz')->guard_name)
        ->toBe(Role::findByName('super_admin')->guard_name)
        ->toBe(Role::findByName('pengurus_pesantren')->guard_name);
});

test('seeder creates admin user with super_admin role', function () {
    $this->seed(RolePermissionSeeder::class);

    $adminUser = User::where('email', 'akhabsy110@gmail.com')->first();

    expect($adminUser)->not->toBeNull()
        ->and($adminUser->name)->toBe('Abdul Kadir Habsyi')
        ->and($adminUser->hasRole('super_admin'))->toBeTrue();
});

test('seeder gives the default admin the active school when a school exists', function () {
    $inactiveSchool = School::factory()->inactive()->create();
    $activeSchool = School::factory()->create();

    $this->seed(RolePermissionSeeder::class);

    expect(User::where('email', 'akhabsy110@gmail.com')->value('school_id'))
        ->toBe($activeSchool->id)
        ->not->toBe($inactiveSchool->id);
});

test('seeder creates the default admin without a school when no school exists', function () {
    $this->seed(RolePermissionSeeder::class);

    expect(User::where('email', 'akhabsy110@gmail.com')->value('school_id'))->toBeNull();
});

test('seeder is idempotent', function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(RolePermissionSeeder::class);

    expect(Role::count())->toBe(4)
        ->and(Permission::count())->toBe(51)
        ->and(Role::findByName('ustadz')->permissions()->count())->toBe(7)
        ->and(User::where('email', 'akhabsy110@gmail.com')->count())->toBe(1);
});

// ── The default admin's password comes from SEED_ADMIN_PASSWORD ──────────

/**
 * Runs the seeder as if APP_ENV were $environment, with SEED_ADMIN_PASSWORD
 * set to $seedAdminPassword. Called directly: `db:seed` would stop at the
 * production confirmation prompt.
 */
function seedRolesAndPermissionsIn($testCase, string $environment, ?string $seedAdminPassword): void
{
    config(['app.seed_admin_password' => $seedAdminPassword]);
    app()->detectEnvironment(fn () => $environment);

    (new RolePermissionSeeder)->run();
}

test('the default admin gets the password from SEED_ADMIN_PASSWORD', function () {
    seedRolesAndPermissionsIn($this, 'production', 'kata-sandi-dari-env-789');

    $adminUser = User::where('email', 'akhabsy110@gmail.com')->firstOrFail();
    expect(Hash::check('kata-sandi-dari-env-789', $adminUser->password))->toBeTrue()
        ->and($adminUser->must_change_password)->toBeFalse()
        ->and($adminUser->hasRole('super_admin'))->toBeTrue();
});

test('in production without SEED_ADMIN_PASSWORD no admin is created, while roles and permissions are', function () {
    seedRolesAndPermissionsIn($this, 'production', null);

    expect(User::where('email', 'akhabsy110@gmail.com')->exists())->toBeFalse()
        ->and(User::count())->toBe(0)
        ->and(Role::count())->toBe(4)
        ->and(Permission::count())->toBe(51);

    seedRolesAndPermissionsIn($this, 'production', '');

    expect(User::count())->toBe(0);
});

test('in production without SEED_ADMIN_PASSWORD an existing admin keeps his password and his role', function () {
    $existingAdmin = User::factory()->create([
        'email' => 'akhabsy110@gmail.com',
        'password' => Hash::make('password-yang-sudah-ada'),
    ]);

    seedRolesAndPermissionsIn($this, 'production', null);

    expect(Hash::check('password-yang-sudah-ada', $existingAdmin->fresh()->password))->toBeTrue()
        ->and($existingAdmin->fresh()->hasRole('super_admin'))->toBeTrue()
        ->and(User::count())->toBe(1);
});

test('outside production without SEED_ADMIN_PASSWORD the admin gets the documented development password', function () {
    seedRolesAndPermissionsIn($this, 'local', null);

    $adminUser = User::where('email', 'akhabsy110@gmail.com')->firstOrFail();
    expect(Hash::check(RolePermissionSeeder::DEVELOPMENT_ADMIN_PASSWORD, $adminUser->password))->toBeTrue()
        ->and($adminUser->must_change_password)->toBeFalse();
});

test('the seeder never overwrites the password of an existing admin', function () {
    seedRolesAndPermissionsIn($this, 'production', 'kata-sandi-pertama-111');
    seedRolesAndPermissionsIn($this, 'production', 'kata-sandi-kedua-222');

    expect(Hash::check('kata-sandi-pertama-111', User::where('email', 'akhabsy110@gmail.com')->firstOrFail()->password))->toBeTrue()
        ->and(User::where('email', 'akhabsy110@gmail.com')->count())->toBe(1);
});
