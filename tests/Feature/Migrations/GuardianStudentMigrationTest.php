<?php

use App\Models\School;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Run schema changes outside RefreshDatabase's transaction on an isolated connection. */
function withGuardianMigrationDatabase(Closure $test): void
{
    $originalConnection = DB::getDefaultConnection();
    $schema = null;
    $admin = null;

    if (getenv('RIBATH_MIGRATION_TEST_PG') === '1') {
        $config = config('database.connections.pgsql');
        $config['database'] = 'ribath_wali_santri_test';
        $config['search_path'] = 'public';
        config(['database.connections.guardian_migration_admin' => $config]);
        $admin = DB::connection('guardian_migration_admin');
        if ($admin->scalar('select current_database()') !== 'ribath_wali_santri_test') {
            throw new RuntimeException('Refusing to modify a non-test database.');
        }
        $schema = 'guardian_migration_'.bin2hex(random_bytes(8));
        $admin->statement('CREATE SCHEMA "'.$schema.'"');
        $config['search_path'] = $schema;
    } else {
        $config = [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ];
    }

    config(['database.connections.guardian_migration_test' => $config]);
    DB::setDefaultConnection('guardian_migration_test');

    try {
        Artisan::call('migrate', ['--database' => 'guardian_migration_test', '--force' => true]);
        expect(Schema::hasTable('guardian_student'))->toBeTrue();
        $migration = require database_path('migrations/2026_12_21_000001_create_guardian_student_table.php');
        $migration->down();
        $test($migration);
    } finally {
        DB::purge('guardian_migration_test');
        DB::setDefaultConnection($originalConnection);
        if ($schema !== null) {
            $admin->statement('DROP SCHEMA "'.$schema.'" CASCADE');
            DB::purge('guardian_migration_admin');
        }
    }
}

function insertLegacyGuardianStudent(string $schoolId, int $guardianId, bool $deleted = false): string
{
    $studentId = (string) Str::uuid();
    DB::table('students')->insert([
        'id' => $studentId,
        'school_id' => $schoolId,
        'guardian_user_id' => $guardianId,
        'full_name' => 'Synthetic Student',
        'birth_date' => '2012-01-01',
        'gender' => 'L',
        'program' => 'regular',
        'status' => 'active',
        'entry_date' => '2025-07-01',
        'deleted_at' => $deleted ? now() : null,
    ]);

    return $studentId;
}

test('backfill preserves existing links including soft deleted students', function () {
    withGuardianMigrationDatabase(function ($migration): void {
        $school = School::factory()->create();
        $guardian = User::factory()->create(['school_id' => $school->id]);
        $activeId = insertLegacyGuardianStudent($school->id, $guardian->id);
        $deletedId = insertLegacyGuardianStudent($school->id, $guardian->id, true);
        $parentId = (string) Str::uuid();
        DB::table('student_parents')->insert([
            'id' => $parentId,
            'student_id' => $activeId,
            'relation' => 'father',
            'name' => 'Synthetic Parent',
        ]);

        $migration->up();

        $this->assertDatabaseHas('student_parents', ['id' => $parentId, 'student_id' => $activeId]);
        expect(Schema::hasColumn('students', 'guardian_user_id'))->toBeFalse();
        expect(DB::table('guardian_student')->count())->toBe(2);
        foreach ([$activeId, $deletedId] as $studentId) {
            $this->assertDatabaseHas('guardian_student', [
                'student_id' => $studentId,
                'user_id' => $guardian->id,
                'school_id' => $school->id,
            ]);
        }
    });
});

test('backfill rolls back schema and data when insertion fails and can be retried', function () {
    withGuardianMigrationDatabase(function ($migration): void {
        $school = School::factory()->create();
        $guardian = User::factory()->create(['school_id' => $school->id]);
        $studentId = insertLegacyGuardianStudent($school->id, $guardian->id);
        $failOnce = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$failOnce): void {
            if ($failOnce && str_contains(strtolower($query), 'insert into "guardian_student"')) {
                $failOnce = false;
                throw new RuntimeException('Synthetic backfill failure');
            }
        });

        expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'Synthetic backfill failure');
        expect(Schema::hasTable('guardian_student'))->toBeFalse();
        expect(Schema::hasColumn('students', 'guardian_user_id'))->toBeTrue();
        $this->assertDatabaseHas('students', ['id' => $studentId, 'guardian_user_id' => $guardian->id]);
        $migration->up();
        $this->assertDatabaseHas('guardian_student', ['student_id' => $studentId, 'user_id' => $guardian->id]);
    });
});

test('failure after backfill preserves source and related records on retry', function (): void {
    withGuardianMigrationDatabase(function ($migration): void {
        $school = School::factory()->create();
        $guardian = User::factory()->create(['school_id' => $school->id]);
        $studentId = insertLegacyGuardianStudent($school->id, $guardian->id);
        $parentId = (string) Str::uuid();
        DB::table('student_parents')->insert([
            'id' => $parentId, 'student_id' => $studentId, 'relation' => 'father', 'name' => 'Synthetic Parent',
        ]);
        $failOnce = true;
        $driver = DB::getDriverName();
        DB::connection()->beforeExecuting(function (string $query) use (&$failOnce, $driver): void {
            $query = strtolower($query);
            $isAfterBackfill = $driver === 'sqlite'
                ? str_contains($query, 'alter table "__temp__students" rename to')
                : str_contains($query, 'alter table "students" drop column');
            if ($failOnce && $isAfterBackfill) {
                $failOnce = false;
                throw new RuntimeException('Synthetic late migration failure');
            }
        });

        expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'Synthetic late migration failure');
        expect(Schema::hasTable('guardian_student'))->toBeFalse();
        expect(Schema::hasColumn('students', 'guardian_user_id'))->toBeTrue();
        $this->assertDatabaseHas('students', ['id' => $studentId, 'guardian_user_id' => $guardian->id]);
        $this->assertDatabaseHas('student_parents', ['id' => $parentId, 'student_id' => $studentId]);
        $migration->up();
        $this->assertDatabaseHas('guardian_student', ['student_id' => $studentId, 'user_id' => $guardian->id]);
        $this->assertDatabaseHas('student_parents', ['id' => $parentId, 'student_id' => $studentId]);
    });
});

test('invalid legacy relationships block migration without changing the source', function (string $defect) {
    withGuardianMigrationDatabase(function ($migration) use ($defect): void {
        $school = School::factory()->create();
        $guardian = User::factory()->create(['school_id' => $school->id]);
        $studentId = insertLegacyGuardianStudent($school->id, $guardian->id);
        if ($defect === 'missing student school') {
            DB::table('students')->where('id', $studentId)->update(['school_id' => null]);
        } elseif ($defect === 'missing guardian school') {
            $guardian->update(['school_id' => null]);
        } elseif ($defect === 'different school') {
            $guardian->update(['school_id' => School::factory()->create()->id]);
        } else {
            $guardian->delete();
        }

        expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'reconciliation');
        expect(Schema::hasTable('guardian_student'))->toBeFalse();
        expect(Schema::hasColumn('students', 'guardian_user_id'))->toBeTrue();
        $this->assertDatabaseHas('students', ['id' => $studentId, 'guardian_user_id' => $guardian->id]);

        DB::table('students')->where('id', $studentId)->update(['school_id' => $school->id]);
        DB::table('users')->where('id', $guardian->id)->update(['school_id' => $school->id, 'deleted_at' => null]);
        $migration->up();
        $this->assertDatabaseHas('guardian_student', ['student_id' => $studentId, 'user_id' => $guardian->id]);
    });
})->with(['missing student school', 'missing guardian school', 'different school', 'deleted guardian']);

test('pivot enforces uniqueness and foreign keys', function (): void {
    withGuardianMigrationDatabase(function ($migration): void {
        $school = School::factory()->create();
        $guardian = User::factory()->create(['school_id' => $school->id]);
        $studentId = insertLegacyGuardianStudent($school->id, $guardian->id);
        $migration->up();
        $link = ['student_id' => $studentId, 'user_id' => $guardian->id, 'school_id' => $school->id];

        expect(fn () => DB::table('guardian_student')->insert($link))->toThrow(QueryException::class);
        expect(fn () => DB::table('guardian_student')->insert([
            'student_id' => (string) Str::uuid(), 'user_id' => $guardian->id, 'school_id' => $school->id,
        ]))->toThrow(QueryException::class);
        expect(DB::table('guardian_student')->count())->toBe(1);
    });
});

test('rollback preserves one guardian and refuses multiple guardians without modifying schema', function () {
    withGuardianMigrationDatabase(function ($migration): void {
        $school = School::factory()->create();
        $first = User::factory()->create(['school_id' => $school->id]);
        $second = User::factory()->create(['school_id' => $school->id]);
        $studentId = insertLegacyGuardianStudent($school->id, $first->id);
        $migration->up();
        DB::table('guardian_student')->insert(['student_id' => $studentId, 'user_id' => $second->id, 'school_id' => $school->id]);

        expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Multiple guardians');
        expect(Schema::hasTable('guardian_student'))->toBeTrue();
        expect(Schema::hasColumn('students', 'guardian_user_id'))->toBeFalse();
        expect(DB::table('guardian_student')->count())->toBe(2);

        DB::table('guardian_student')->where('user_id', $second->id)->delete();
        $migration->down();
        expect(Schema::hasTable('guardian_student'))->toBeFalse();
        $this->assertDatabaseHas('students', ['id' => $studentId, 'guardian_user_id' => $first->id]);
    });
});
