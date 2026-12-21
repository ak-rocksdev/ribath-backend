<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        $this->atomically(function (): void {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('LOCK TABLE students, users IN ACCESS EXCLUSIVE MODE');
            }

            $invalid = DB::table('students')
                ->leftJoin('users', 'users.id', '=', 'students.guardian_user_id')
                ->whereNotNull('students.guardian_user_id')
                ->where(function ($query): void {
                    $query->whereNull('students.school_id')
                        ->orWhereNull('users.id')
                        ->orWhereNull('users.school_id')
                        ->orWhereNotNull('users.deleted_at')
                        ->orWhereColumn('students.school_id', '!=', 'users.school_id');
                })->exists();

            if ($invalid) {
                throw new RuntimeException('Guardian relationships require reconciliation before migration.');
            }

            Schema::create('guardian_student', function (Blueprint $table): void {
                $table->foreignUuid('student_id')->constrained('students')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignUuid('school_id')->constrained('schools')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['student_id', 'user_id']);
                $table->index(['user_id', 'student_id']);
            });

            DB::table('guardian_student')->insertUsing(
                ['student_id', 'user_id', 'school_id', 'created_at', 'updated_at'],
                DB::table('students')->whereNotNull('guardian_user_id')->select(
                    'id', 'guardian_user_id', 'school_id', DB::raw('CURRENT_TIMESTAMP'), DB::raw('CURRENT_TIMESTAMP')
                )
            );

            Schema::table('students', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('guardian_user_id');
            });
        });
    }

    public function down(): void
    {
        $this->atomically(function (): void {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('LOCK TABLE students, guardian_student IN ACCESS EXCLUSIVE MODE');
            }

            if (DB::table('guardian_student')->select('student_id')->groupBy('student_id')->havingRaw('COUNT(*) > 1')->exists()) {
                throw new RuntimeException('Multiple guardians require reconciliation before rollback.');
            }

            Schema::table('students', function (Blueprint $table): void {
                $table->foreignId('guardian_user_id')->nullable()->constrained('users')->nullOnDelete();
            });

            DB::table('guardian_student')->orderBy('student_id')->each(function ($link): void {
                DB::table('students')->where('id', $link->student_id)->update(['guardian_user_id' => $link->user_id]);
            });
            Schema::drop('guardian_student');
        });
    }

    private function atomically(Closure $operation): void
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException('Guardian migration requires PostgreSQL or SQLite.');
        }

        $restoreForeignKeys = false;
        if ($driver === 'sqlite') {
            if ($connection->transactionLevel() !== 0) {
                throw new RuntimeException('SQLite guardian migration cannot run inside an existing transaction.');
            }
            $restoreForeignKeys = (bool) $connection->scalar('PRAGMA foreign_keys');
            if ($restoreForeignKeys) {
                $connection->statement('PRAGMA foreign_keys = OFF');
            }
        }

        try {
            $connection->transaction(function () use ($connection, $driver, $operation): void {
                $operation();
                if ($driver === 'sqlite' && $connection->select('PRAGMA foreign_key_check') !== []) {
                    throw new RuntimeException('Guardian migration failed foreign key verification.');
                }
            });
        } finally {
            if ($restoreForeignKeys) {
                $connection->statement('PRAGMA foreign_keys = ON');
            }
        }
    }
};
