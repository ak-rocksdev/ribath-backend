<?php

use App\Http\Controllers\Api\Admin\AcademicYearController;
use App\Http\Controllers\Api\Admin\ClassLevelController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\NotificationController;
use App\Http\Controllers\Api\Admin\RoleController;
use App\Http\Controllers\Api\Admin\SchoolController;
use App\Http\Controllers\Api\Admin\StudentController;
use App\Http\Controllers\Api\Admin\StudentGuardianController;
use App\Http\Controllers\Api\Admin\SubjectBookController;
use App\Http\Controllers\Api\Admin\SubjectCategoryController;
use App\Http\Controllers\Api\Admin\TeacherController;
use App\Http\Controllers\Api\Admin\TeachingScheduleController;
use App\Http\Controllers\Api\Admin\TeachingScheduleExportController;
use App\Http\Controllers\Api\Admin\TimeSlotController;
use App\Http\Controllers\Api\Admin\UserController;
use App\Http\Controllers\Api\Akademik\AcademicSemesterController;
use App\Http\Controllers\Api\Akademik\AttendanceAlertController;
use App\Http\Controllers\Api\Akademik\AttendanceRecapController;
use App\Http\Controllers\Api\Akademik\AttendanceScheduleController;
use App\Http\Controllers\Api\Akademik\ClassSessionController;
use App\Http\Controllers\Api\Akademik\ClassTaskController;
use App\Http\Controllers\Api\Akademik\GradableSubjectController;
use App\Http\Controllers\Api\Akademik\GradeRecapController;
use App\Http\Controllers\Api\Akademik\GradingFactorController;
use App\Http\Controllers\Api\Akademik\GradingTemplateController;
use App\Http\Controllers\Api\Akademik\GradingTemplateFactorController;
use App\Http\Controllers\Api\Akademik\MyTeachingScheduleController;
use App\Http\Controllers\Api\Akademik\ReportCardController;
use App\Http\Controllers\Api\Akademik\ReportCardPdfController;
use App\Http\Controllers\Api\Akademik\StudentGradeController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Auth\ImpersonationController;
use App\Http\Controllers\Api\Keuangan\BillController;
use App\Http\Controllers\Api\Keuangan\CashBookActivityLogController;
use App\Http\Controllers\Api\Keuangan\CashBookCategoryController;
use App\Http\Controllers\Api\Keuangan\CashBookEntryController;
use App\Http\Controllers\Api\Keuangan\FeeActivityLogController;
use App\Http\Controllers\Api\Keuangan\FeeScheduleController;
use App\Http\Controllers\Api\Keuangan\FeeTypeController;
use App\Http\Controllers\Api\Keuangan\FeeUnassignedStudentsController;
use App\Http\Controllers\Api\Keuangan\StudentFeeAssignmentController;
use App\Http\Controllers\Api\Keuangan\StudentFeeExceptionController;
use App\Http\Controllers\Api\Keuangan\StudentPaymentController;
use App\Http\Controllers\Api\PSB\RegistrationController;
use App\Http\Controllers\Api\PSB\RegistrationPeriodController;
use App\Http\Controllers\Api\Public\PublicPsbController;
use App\Http\Controllers\Api\Public\StudentCompletionController;
use App\Http\Controllers\Api\Tahfidz\MemorizationLogController;
use App\Http\Controllers\Api\Tahfidz\MemorizationTargetController;
use App\Http\Controllers\Api\Tahfidz\MentoredStudentController;
use App\Http\Controllers\Api\Wali\ChildFinanceController;
use App\Http\Controllers\Api\Wali\ChildPaymentProofSubmissionController;
use App\Http\Controllers\Api\Wali\ChildScheduleController;
use App\Http\Middleware\EnsureRequiredPasswordChangeIsCompleted;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    // Auth routes
    Route::prefix('auth')->group(function () {
        Route::post('login', [AuthController::class, 'login']);

        // Open while a password change is required (wajib ganti password): the
        // client reads the requirement from the profile, then changes the
        // password or logs out.
        Route::middleware('auth:sanctum')
            ->withoutMiddleware(EnsureRequiredPasswordChangeIsCompleted::class)
            ->group(function () {
                Route::post('logout', [AuthController::class, 'logout']);
                Route::get('me', [AuthController::class, 'me']);
                Route::put('change-password', [AuthController::class, 'changePassword']);
            });

        // Penyamaran pengguna. Hanya akun super_admin yang emailnya ada di
        // IMPERSONATION_ALLOWED_EMAILS; aturannya ditegakkan di
        // ImpersonationService, bukan di sini, agar satu tempat saja.
        Route::middleware('auth:sanctum')->group(function () {
            Route::post('impersonate/stop', [ImpersonationController::class, 'stop']);
            Route::post('impersonate/{user}', [ImpersonationController::class, 'start']);
        });
    });

    // PSB Registration Management routes
    Route::prefix('psb/registrations')->middleware('auth:sanctum')->group(function () {
        Route::get('/', [RegistrationController::class, 'index'])->middleware('permission:view-registrations');
        Route::get('/stats', [RegistrationController::class, 'stats'])->middleware('permission:view-registrations');
        Route::get('/{registration}', [RegistrationController::class, 'show'])->middleware('permission:view-registrations');
        Route::patch('/{registration}/status', [RegistrationController::class, 'updateStatus'])->middleware('permission:manage-registrations');
        Route::post('/{registration}/accept', [RegistrationController::class, 'accept'])->middleware('permission:manage-registrations');
        Route::post('/{registration}/reject', [RegistrationController::class, 'reject'])->middleware('permission:manage-registrations');
        Route::patch('/{registration}/archive', [RegistrationController::class, 'archive'])->middleware('permission:manage-registrations');
        Route::patch('/{registration}/unarchive', [RegistrationController::class, 'unarchive'])->middleware('permission:manage-registrations');
        Route::delete('/{registration}', [RegistrationController::class, 'destroy'])->middleware('permission:manage-registrations');
    });

    // User Management routes
    Route::prefix('users')->middleware('auth:sanctum')->group(function () {
        Route::get('/', [UserController::class, 'index'])->middleware('permission:view-users');
        Route::post('/', [UserController::class, 'store'])->middleware('permission:create-users');
        Route::post('/check-email', [UserController::class, 'checkEmail'])->middleware('permission:view-users');
        Route::get('/summary', [UserController::class, 'summary'])->middleware('permission:view-users');
        Route::get('/{user}', [UserController::class, 'show'])->middleware('permission:view-users');
        Route::get('/{user}/relationships', [UserController::class, 'relationships'])->middleware('permission:view-users');
        Route::put('/{user}', [UserController::class, 'update'])->middleware('permission:edit-users');
        Route::delete('/{user}', [UserController::class, 'destroy'])->middleware('permission:delete-users');
        Route::patch('/{user}/toggle-status', [UserController::class, 'toggleStatus'])->middleware('permission:edit-users');
        Route::patch('/{user}/reset-password', [UserController::class, 'resetPassword'])->middleware('permission:edit-users');
        Route::post('/{user}/roles', [RoleController::class, 'assignRoles'])->middleware('permission:manage-roles');
        Route::delete('/{user}/roles/{role}', [RoleController::class, 'removeRole'])->middleware('permission:manage-roles');
    });

    // Role & Permission Management routes
    Route::prefix('roles')->middleware('auth:sanctum')->group(function () {
        Route::get('/', [RoleController::class, 'index'])->middleware('permission:manage-roles');
        Route::put('/{role}/permissions', [RoleController::class, 'syncPermissions'])->middleware('permission:manage-roles');
    });

    Route::get('/permissions', [RoleController::class, 'permissions'])->middleware(['auth:sanctum', 'permission:manage-roles']);

    // Student Management routes
    Route::prefix('students')->middleware('auth:sanctum')->group(function () {
        Route::get('/', [StudentController::class, 'index'])->middleware('permission:view-students');
        Route::post('/', [StudentController::class, 'store'])->middleware('permission:create-students');
        Route::get('/{student}/guardians', [StudentGuardianController::class, 'index'])->middleware(['permission:view-students', 'permission:view-users']);
        Route::put('/{student}/guardians/{user}', [StudentGuardianController::class, 'store'])->middleware(['permission:edit-students', 'permission:view-users']);
        Route::delete('/{student}/guardians/{user}', [StudentGuardianController::class, 'destroy'])->middleware(['permission:edit-students', 'permission:view-users']);
        Route::get('/{student}', [StudentController::class, 'show'])->middleware('permission:view-students');
        Route::put('/{student}', [StudentController::class, 'update'])->middleware('permission:edit-students');
        Route::delete('/{student}', [StudentController::class, 'destroy'])->middleware('permission:delete-students');
        Route::patch('/{student}/status', [StudentController::class, 'updateStatus'])->middleware('permission:edit-students');
        Route::get('/{student}/class-change-impact', [StudentController::class, 'classChangeImpact'])->middleware('permission:edit-students');
        Route::post('/{student}/documents', [StudentController::class, 'uploadDocument'])->middleware('permission:edit-students');
        Route::delete('/{student}/documents/{documentType}', [StudentController::class, 'deleteDocument'])->middleware('permission:edit-students');
        // Progres hafalan; a "milik sendiri" user sees his santri bimbingan only (ADR 0004)
        Route::get('/{student}/memorization-progress', [MemorizationLogController::class, 'progress'])
            ->middleware('permission:view-memorization|view-own-memorization');
    });

    // Schools routes
    Route::prefix('schools')->middleware(['auth:sanctum'])->group(function () {
        Route::get('/', [SchoolController::class, 'index']);
        Route::get('/{school}', [SchoolController::class, 'show'])
            ->middleware('permission:manage-school-profile');
        Route::put('/{school}', [SchoolController::class, 'update'])
            ->middleware('permission:manage-school-profile');
        Route::post('/{school}/logo', [SchoolController::class, 'uploadLogo'])
            ->middleware('permission:manage-school-profile');
        Route::delete('/{school}/logo', [SchoolController::class, 'deleteLogo'])
            ->middleware('permission:manage-school-profile');
    });

    // Class Levels routes
    Route::get('/class-levels', [ClassLevelController::class, 'index'])->middleware('auth:sanctum');
    Route::prefix('class-levels')->middleware(['auth:sanctum', 'permission:manage-class-levels'])->group(function () {
        Route::get('/admin', [ClassLevelController::class, 'adminIndex']);
        Route::post('/', [ClassLevelController::class, 'store']);
        Route::put('/{classLevel}', [ClassLevelController::class, 'update']);
        Route::delete('/{classLevel}', [ClassLevelController::class, 'destroy']);
        Route::patch('/{classLevel}/status', [ClassLevelController::class, 'updateStatus']);
        Route::patch('/reorder', [ClassLevelController::class, 'reorder']);
    });

    // Academic Years routes
    Route::prefix('academic-years')->middleware(['auth:sanctum'])->group(function () {
        Route::get('/active', [AcademicYearController::class, 'active'])
            ->middleware('permission:view-academic-years');
        Route::get('/', [AcademicYearController::class, 'index'])
            ->middleware('permission:view-academic-years');
        Route::post('/', [AcademicYearController::class, 'store'])
            ->middleware('permission:manage-academic-years');
        Route::get('/{academicYear}', [AcademicYearController::class, 'show'])
            ->middleware('permission:view-academic-years');
        Route::put('/{academicYear}', [AcademicYearController::class, 'update'])
            ->middleware('permission:manage-academic-years');
        Route::delete('/{academicYear}', [AcademicYearController::class, 'destroy'])
            ->middleware('permission:manage-academic-years');
        Route::patch('/{academicYear}/activate', [AcademicYearController::class, 'activate'])
            ->middleware('permission:manage-academic-years');
        Route::patch('/{academicYear}/semester', [AcademicYearController::class, 'switchSemester'])
            ->middleware('permission:manage-academic-years');
        Route::get('/{academicYear}/semesters', [AcademicSemesterController::class, 'index'])
            ->middleware('permission:view-academic-years');
        Route::put('/{academicYear}/semesters/{semester}', [AcademicSemesterController::class, 'update'])
            ->middleware('permission:manage-academic-years')
            ->whereIn('semester', ['1', '2']);
    });

    // Grading Settings routes (Penilaian: template, faktor, bobot per semester)
    Route::prefix('grading-templates')->middleware(['auth:sanctum'])->group(function () {
        Route::get('/', [GradingTemplateController::class, 'index'])
            ->middleware('permission:view-grades');
    });

    Route::prefix('grading-factors')->middleware(['auth:sanctum'])->group(function () {
        Route::get('/', [GradingFactorController::class, 'index'])
            ->middleware('permission:view-grades');
        Route::put('/{gradingFactor}', [GradingFactorController::class, 'update'])
            ->middleware('permission:manage-grading-settings');
    });

    Route::prefix('grading-template-factors')->middleware(['auth:sanctum'])->group(function () {
        Route::get('/', [GradingTemplateFactorController::class, 'index'])
            ->middleware('permission:view-grades');
        Route::put('/', [GradingTemplateFactorController::class, 'update'])
            ->middleware('permission:manage-grading-settings');
    });

    // Grade grid routes (Penilaian: Input Nilai, Adab & Keaktifan per Kelas × Kitab).
    // "semua" or "milik sendiri" permission (ADR 0004); the services narrow the
    // latter to the user's Cakupan Mengajar (TeachingScopeResolver).
    Route::get('/gradable-subjects', [GradableSubjectController::class, 'index'])
        ->middleware(['auth:sanctum', 'permission:view-grades|view-own-grades']);

    Route::prefix('student-grades')->middleware(['auth:sanctum'])->group(function () {
        Route::get('/', [StudentGradeController::class, 'index'])
            ->middleware('permission:view-grades|view-own-grades');
        Route::put('/bulk', [StudentGradeController::class, 'bulkUpsert'])
            ->middleware('permission:manage-grades|manage-own-grades');
    });

    // Grade recap routes (Penilaian: Rekap Nilai, computed live). The Rekap
    // Kelas × Kitab takes "semua" or "milik sendiri" (ADR 0004) and
    // GradeRecapService narrows the latter to the Cakupan Mengajar; the
    // per-santri recap, which spans every kitab, stays "semua" only.
    Route::prefix('grade-recaps')->middleware(['auth:sanctum'])->group(function () {
        Route::get('/class', [GradeRecapController::class, 'classSubject'])
            ->middleware('permission:view-grades|view-own-grades');
        Route::get('/student/{student}', [GradeRecapController::class, 'student'])
            ->middleware('permission:view-grades');
    });

    // Rapor routes (Penilaian: finalization snapshot and its cancellation — ADR 0001)
    Route::prefix('report-cards')->middleware(['auth:sanctum'])->group(function () {
        Route::get('/', [ReportCardController::class, 'index'])
            ->middleware('permission:view-grades');
        Route::post('/finalize', [ReportCardController::class, 'finalize'])
            ->middleware('permission:manage-grades');
        Route::get('/{reportCard}', [ReportCardController::class, 'show'])
            ->middleware('permission:view-grades');
        Route::get('/{reportCard}/pdf', [ReportCardPdfController::class, 'show'])
            ->middleware('permission:view-grades');
        Route::post('/{reportCard}/unfinalize', [ReportCardController::class, 'unfinalize'])
            ->middleware('permission:manage-grades');
    });

    // Class task routes (Penilaian: Tugas per Kelas × Kitab). "semua" or
    // "milik sendiri" permission (ADR 0004); ClassTaskService narrows the
    // latter to the Cakupan Mengajar (a Tugas outside it is not found).
    Route::prefix('class-tasks')->middleware(['auth:sanctum'])->group(function () {
        Route::get('/', [ClassTaskController::class, 'index'])
            ->middleware('permission:view-grades|view-own-grades');
        Route::post('/', [ClassTaskController::class, 'store'])
            ->middleware('permission:manage-grades|manage-own-grades');
        Route::get('/{classTask}', [ClassTaskController::class, 'show'])
            ->middleware('permission:view-grades|view-own-grades');
        Route::put('/{classTask}', [ClassTaskController::class, 'update'])
            ->middleware('permission:manage-grades|manage-own-grades');
        Route::delete('/{classTask}', [ClassTaskController::class, 'destroy'])
            ->middleware('permission:manage-grades|manage-own-grades');
        Route::get('/{classTask}/scores', [ClassTaskController::class, 'scores'])
            ->middleware('permission:view-grades|view-own-grades');
        Route::put('/{classTask}/scores/bulk', [ClassTaskController::class, 'bulkUpsertScores'])
            ->middleware('permission:manage-grades|manage-own-grades');
    });

    // Class session routes (Absensi: Pertemuan & Absensi per jadwal mengajar).
    // "semua" or "milik sendiri" permission (ADR 0004); ClassSessionService
    // narrows the latter to the Cakupan Mengajar. Libur massal (cancel-range)
    // stays "semua" only.
    Route::prefix('class-sessions')->middleware(['auth:sanctum'])->group(function () {
        Route::get('/', [ClassSessionController::class, 'index'])
            ->middleware('permission:view-attendance|view-own-attendance');
        Route::post('/', [ClassSessionController::class, 'store'])
            ->middleware('permission:manage-attendance|manage-own-attendance');
        Route::post('/cancel', [ClassSessionController::class, 'cancel'])
            ->middleware('permission:manage-attendance|manage-own-attendance');
        Route::get('/{classSession}', [ClassSessionController::class, 'show'])
            ->middleware('permission:view-attendance|view-own-attendance');
        Route::put('/{classSession}/attendances', [ClassSessionController::class, 'updateAttendances'])
            ->middleware('permission:manage-attendance|manage-own-attendance');
        Route::post('/cancel-range', [ClassSessionController::class, 'cancelRange'])
            ->middleware('permission:manage-attendance');
    });

    // Jadwal Mengajar of the Absensi Pertemuan page (within the Cakupan Mengajar)
    Route::prefix('attendance-schedules')->middleware(['auth:sanctum'])->group(function () {
        Route::get('/', [AttendanceScheduleController::class, 'index'])
            ->middleware('permission:view-attendance|view-own-attendance');
        Route::get('/{teachingSchedule}', [AttendanceScheduleController::class, 'show'])
            ->middleware('permission:view-attendance|view-own-attendance');
    });

    // Jadwal Anak: the active semester's weekly schedule of one child linked
    // to the requesting wali; ownership re-checked on every request
    // (WaliScheduleService)
    Route::get('/wali/children/{student}/schedule', [ChildScheduleController::class, 'show'])
        ->middleware(['auth:sanctum', 'permission:view-own-child-schedules']);

    Route::middleware(['auth:sanctum', 'role:wali_santri', 'permission:access-own-child-finance'])->prefix('wali/children/{student}')->group(function () {
        Route::get('/bills', [ChildFinanceController::class, 'bills']);
        Route::get('/payments', [ChildFinanceController::class, 'payments']);
        Route::get('/payment-proof-submissions', [ChildPaymentProofSubmissionController::class, 'index']);
        Route::post('/bills/{bill}/payment-proof-submissions', [ChildPaymentProofSubmissionController::class, 'store'])
            ->middleware('throttle:10,1');
        Route::get('/payment-proof-submissions/{submission}/proof', [ChildPaymentProofSubmissionController::class, 'proof']);
    });

    // Jadwal Saya: the Jadwal Mengajar the user's own Ustadz holds now
    // (MyTeachingScheduleService), never the school's whole schedule
    Route::get('/my-teaching-schedules', [MyTeachingScheduleController::class, 'index'])
        ->middleware(['auth:sanctum', 'permission:view-own-grades|view-own-attendance|view-own-memorization|view-schedules']);

    // Attendance alerts (Pertemuan Bolong); a "milik sendiri" user sees the
    // schedules his Ustadz holds now (MissingSessionFinder)
    Route::prefix('attendance-alerts')->middleware(['auth:sanctum'])->group(function () {
        Route::get('/', [AttendanceAlertController::class, 'index'])
            ->middleware('permission:view-attendance|view-own-attendance');
    });

    // Attendance recap (Absensi: Rekap Kehadiran per Kelas × Kitab)
    Route::prefix('attendance-recaps')->middleware(['auth:sanctum'])->group(function () {
        Route::get('/', [AttendanceRecapController::class, 'index'])
            ->middleware('permission:view-attendance|view-own-attendance');
    });

    // Target Hafalan routes (Tahfidz: siapa yang ikut penilaian Tahfizh semester ini — ADR 0003).
    // A "milik sendiri" user reads the targets of his santri bimbingan; writes stay with pengurus.
    Route::prefix('memorization-targets')->middleware(['auth:sanctum'])->group(function () {
        Route::get('/', [MemorizationTargetController::class, 'index'])
            ->middleware('permission:view-memorization|view-own-memorization');
        Route::post('/', [MemorizationTargetController::class, 'store'])
            ->middleware('permission:manage-memorization');
        Route::put('/{memorizationTarget}', [MemorizationTargetController::class, 'update'])
            ->middleware('permission:manage-memorization');
        Route::delete('/{memorizationTarget}', [MemorizationTargetController::class, 'destroy'])
            ->middleware('permission:manage-memorization');
    });

    // Santri bimbingan (Tahfidz: the santri picker of Log Setoran)
    Route::get('/mentored-students', [MentoredStudentController::class, 'index'])
        ->middleware(['auth:sanctum', 'permission:view-memorization|view-own-memorization']);

    // Log Setoran dan Murajaah routes (Tahfidz: dated Halaman entries + Progres);
    // a "milik sendiri" user works on the logs of his santri bimbingan (ADR 0004)
    Route::prefix('memorization-logs')->middleware(['auth:sanctum'])->group(function () {
        Route::get('/', [MemorizationLogController::class, 'index'])
            ->middleware('permission:view-memorization|view-own-memorization');
        Route::post('/', [MemorizationLogController::class, 'store'])
            ->middleware('permission:manage-memorization|manage-own-memorization');
        Route::put('/{memorizationLog}', [MemorizationLogController::class, 'update'])
            ->middleware('permission:manage-memorization|manage-own-memorization');
        Route::delete('/{memorizationLog}', [MemorizationLogController::class, 'destroy'])
            ->middleware('permission:manage-memorization|manage-own-memorization');
    });

    // Time Slots routes
    Route::prefix('time-slots')->middleware(['auth:sanctum'])->group(function () {
        Route::get('/', [TimeSlotController::class, 'index'])
            ->middleware('permission:view-time-slots');
        Route::post('/', [TimeSlotController::class, 'store'])
            ->middleware('permission:manage-time-slots');
        Route::patch('/reorder', [TimeSlotController::class, 'reorder'])
            ->middleware('permission:manage-time-slots');
        Route::get('/{timeSlot}', [TimeSlotController::class, 'show'])
            ->middleware('permission:view-time-slots');
        Route::put('/{timeSlot}', [TimeSlotController::class, 'update'])
            ->middleware('permission:manage-time-slots');
        Route::delete('/{timeSlot}', [TimeSlotController::class, 'destroy'])
            ->middleware('permission:manage-time-slots');
    });

    // Subject Categories routes
    Route::prefix('subject-categories')->middleware(['auth:sanctum'])->group(function () {
        Route::get('/', [SubjectCategoryController::class, 'index'])
            ->middleware('permission:view-subject-categories');
        Route::post('/', [SubjectCategoryController::class, 'store'])
            ->middleware('permission:manage-subject-categories');
        Route::get('/{subjectCategory}', [SubjectCategoryController::class, 'show'])
            ->middleware('permission:view-subject-categories');
        Route::put('/{subjectCategory}', [SubjectCategoryController::class, 'update'])
            ->middleware('permission:manage-subject-categories');
        Route::delete('/{subjectCategory}', [SubjectCategoryController::class, 'destroy'])
            ->middleware('permission:manage-subject-categories');
    });

    // Subject Books routes
    Route::prefix('subject-books')->middleware(['auth:sanctum'])->group(function () {
        Route::get('/active', [SubjectBookController::class, 'activeList'])
            ->middleware('permission:view-subject-books');
        Route::get('/', [SubjectBookController::class, 'index'])
            ->middleware('permission:view-subject-books');
        Route::post('/', [SubjectBookController::class, 'store'])
            ->middleware('permission:manage-subject-books');
        Route::get('/{subjectBook}', [SubjectBookController::class, 'show'])
            ->middleware('permission:view-subject-books');
        Route::put('/{subjectBook}', [SubjectBookController::class, 'update'])
            ->middleware('permission:manage-subject-books');
        Route::delete('/{subjectBook}', [SubjectBookController::class, 'destroy'])
            ->middleware('permission:manage-subject-books');
    });

    // Teaching Schedules routes
    Route::prefix('teaching-schedules')->middleware(['auth:sanctum'])->group(function () {
        Route::get('/export/teacher/{teacher}', [TeachingScheduleExportController::class, 'teacher'])
            ->middleware('permission:view-schedules');
        Route::get('/', [TeachingScheduleController::class, 'index'])
            ->middleware('permission:view-schedules');
        Route::post('/', [TeachingScheduleController::class, 'store'])
            ->middleware('permission:manage-schedules');
        Route::get('/{teachingSchedule}/expected-students', [ClassSessionController::class, 'expectedStudents'])
            ->middleware('permission:view-attendance|view-own-attendance');
        Route::get('/{teachingSchedule}', [TeachingScheduleController::class, 'show'])
            ->middleware('permission:view-schedules');
        Route::put('/{teachingSchedule}', [TeachingScheduleController::class, 'update'])
            ->middleware('permission:manage-schedules');
        Route::delete('/{teachingSchedule}', [TeachingScheduleController::class, 'destroy'])
            ->middleware('permission:manage-schedules');
        Route::post('/clone-semester', [TeachingScheduleController::class, 'cloneSemester'])
            ->middleware('permission:manage-schedules');
        Route::post('/replace-teacher', [TeachingScheduleController::class, 'replaceTeacher'])
            ->middleware('permission:manage-schedules');
    });

    // Dashboard routes
    Route::get('/dashboard/stats', [DashboardController::class, 'stats'])->middleware('auth:sanctum');

    // Teacher Management routes
    Route::prefix('teachers')->middleware('auth:sanctum')->group(function () {
        Route::get('/', [TeacherController::class, 'index'])->middleware('permission:view-teachers');
        Route::post('/', [TeacherController::class, 'store'])->middleware('permission:create-teachers');
        Route::get('/{teacher}', [TeacherController::class, 'show'])->middleware('permission:view-teachers');
        Route::get('/{teacher}/relationships', [TeacherController::class, 'relationships'])->middleware('permission:view-teachers');
        Route::put('/{teacher}', [TeacherController::class, 'update'])->middleware('permission:edit-teachers');
        Route::delete('/{teacher}', [TeacherController::class, 'destroy'])->middleware('permission:delete-teachers');
        Route::patch('/{teacher}/status', [TeacherController::class, 'updateStatus'])->middleware('permission:edit-teachers');
        Route::post('/{teacher}/grant-access', [TeacherController::class, 'grantAccess'])->middleware('permission:edit-teachers');
    });

    // Notification routes
    Route::prefix('notifications')->middleware('auth:sanctum')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::get('/unread-count', [NotificationController::class, 'unreadCount']);
        Route::patch('/mark-all-read', [NotificationController::class, 'markAllAsRead']);
        Route::patch('/{notification}/read', [NotificationController::class, 'markAsRead']);
        Route::delete('/{notification}', [NotificationController::class, 'destroy']);
        Route::post('/bulk-delete', [NotificationController::class, 'bulkDelete']);
    });

    // Cash Book (Buku Kas) routes
    Route::prefix('cash-book-entries')->middleware('auth:sanctum')->group(function () {
        // Specific routes BEFORE {entry} binding
        Route::get('/summary', [CashBookEntryController::class, 'summary'])->middleware('permission:view-cashbook');
        Route::get('/', [CashBookEntryController::class, 'index'])->middleware('permission:view-cashbook');
        Route::post('/', [CashBookEntryController::class, 'store'])->middleware('permission:manage-cashbook');

        Route::get('/{entry}', [CashBookEntryController::class, 'show'])->middleware('permission:view-cashbook');
        Route::get('/{entry}/proof', [CashBookEntryController::class, 'streamProof'])->middleware('permission:view-cashbook');
        // POST is supported with _method=PATCH so multipart uploads work from browsers.
        Route::match(['patch', 'post'], '/{entry}', [CashBookEntryController::class, 'update'])->middleware('permission:manage-cashbook');
        Route::delete('/{entry}', [CashBookEntryController::class, 'destroy'])->middleware('permission:manage-cashbook');
    });

    Route::prefix('cash-book-categories')->middleware('auth:sanctum')->group(function () {
        Route::get('/', [CashBookCategoryController::class, 'index'])->middleware('permission:view-cashbook');
        Route::post('/', [CashBookCategoryController::class, 'store'])->middleware('permission:manage-cashbook');
        Route::patch('/{category}', [CashBookCategoryController::class, 'update'])->middleware('permission:manage-cashbook');
        Route::delete('/{category}', [CashBookCategoryController::class, 'destroy'])->middleware('permission:manage-cashbook');
    });

    Route::prefix('cash-book-activity-logs')->middleware(['auth:sanctum', 'permission:view-cashbook'])->group(function () {
        Route::get('/', [CashBookActivityLogController::class, 'index']);
    });

    // Fee Management — US1 Master Data (fee_types + fee_schedules)
    Route::prefix('fee-types')->middleware(['auth:sanctum', 'permission:manage-fee-types'])->group(function () {
        Route::get('/', [FeeTypeController::class, 'index']);
        Route::post('/', [FeeTypeController::class, 'store']);
        Route::patch('/{feeType}', [FeeTypeController::class, 'update']);
        Route::delete('/{feeType}', [FeeTypeController::class, 'destroy']);
    });

    Route::prefix('fee-schedules')->middleware(['auth:sanctum', 'permission:manage-fee-schedules'])->group(function () {
        Route::get('/', [FeeScheduleController::class, 'index']);
        Route::post('/', [FeeScheduleController::class, 'store']);
        Route::patch('/{feeSchedule}', [FeeScheduleController::class, 'update']);
        Route::delete('/{feeSchedule}', [FeeScheduleController::class, 'destroy']);
    });

    // Fee Management — US2 Student Fee Assignments
    Route::prefix('students/{student}/fee-assignments')->middleware('auth:sanctum')->group(function () {
        Route::get('/', [StudentFeeAssignmentController::class, 'index'])
            ->middleware('permission:view-student-fees');
        Route::post('/snapshot', [StudentFeeAssignmentController::class, 'snapshot'])
            ->middleware('permission:manage-student-fees');
        Route::post('/manual', [StudentFeeAssignmentController::class, 'manual'])
            ->middleware('permission:manage-student-fees');

        // US4 — Pengecualian (beasiswa / potongan) nested under an assignment
        Route::post('/{assignment}/exceptions', [StudentFeeExceptionController::class, 'store'])
            ->middleware('permission:manage-student-fees');
        Route::patch('/{assignment}/exceptions/{exception}', [StudentFeeExceptionController::class, 'update'])
            ->middleware('permission:manage-student-fees');
        Route::delete('/{assignment}/exceptions/{exception}', [StudentFeeExceptionController::class, 'destroy'])
            ->middleware('permission:manage-student-fees');
    });

    Route::prefix('fees/unassigned-students')->middleware(['auth:sanctum', 'permission:view-student-fees'])->group(function () {
        Route::get('/count', [FeeUnassignedStudentsController::class, 'count']);
        Route::get('/', [FeeUnassignedStudentsController::class, 'index']);
    });

    Route::get('fee-activity-logs', [FeeActivityLogController::class, 'index'])
        ->middleware(['auth:sanctum', 'permission:view-student-fees']);

    // Fee Management — US3 Bills + Payments + Cash Book auto-link
    Route::prefix('bills')->middleware('auth:sanctum')->group(function () {
        Route::get('/arrears-summary', [BillController::class, 'arrearsSummary'])
            ->middleware('permission:view-student-fees');
        Route::get('/arrears-students', [BillController::class, 'arrearsStudents'])
            ->middleware('permission:view-student-fees');
        Route::post('/generate', [BillController::class, 'generate'])
            ->middleware('permission:manage-student-fees');
        Route::get('/', [BillController::class, 'index'])
            ->middleware('permission:view-student-fees');
        Route::get('/{bill}', [BillController::class, 'show'])
            ->middleware('permission:view-student-fees');
        Route::delete('/{bill}', [BillController::class, 'destroy'])
            ->middleware('permission:manage-student-fees');
    });

    Route::prefix('student-payments')->middleware('auth:sanctum')->group(function () {
        Route::post('/bulk', [StudentPaymentController::class, 'bulkStore'])
            ->middleware('permission:record-payments');
        Route::get('/', [StudentPaymentController::class, 'index'])
            ->middleware('permission:view-student-fees');
        Route::post('/', [StudentPaymentController::class, 'store'])
            ->middleware('permission:record-payments');
        Route::get('/{studentPayment}/proof', [StudentPaymentController::class, 'streamProof'])
            ->middleware('permission:view-student-fees');
        Route::delete('/{studentPayment}', [StudentPaymentController::class, 'destroy'])
            ->middleware('permission:record-payments');
    });

    // PSB Period Management routes
    Route::prefix('psb/periods')->middleware('auth:sanctum')->group(function () {
        Route::get('/', [RegistrationPeriodController::class, 'index'])
            ->middleware('permission:view-registration-periods');
        Route::post('/', [RegistrationPeriodController::class, 'store'])
            ->middleware('permission:manage-registration-periods');
        Route::get('/{registrationPeriod}', [RegistrationPeriodController::class, 'show'])
            ->middleware('permission:view-registration-periods');
        Route::put('/{registrationPeriod}', [RegistrationPeriodController::class, 'update'])
            ->middleware('permission:manage-registration-periods');
        Route::delete('/{registrationPeriod}', [RegistrationPeriodController::class, 'destroy'])
            ->middleware('permission:manage-registration-periods');
    });

});

// PSB Public routes (no auth required)
Route::prefix('v1/public/psb')->group(function () {
    Route::get('/active-period', [PublicPsbController::class, 'activePeriod']);
    Route::get('/active-periods', [PublicPsbController::class, 'activePeriods']);
    Route::get('/periods/{registrationPeriod}/biaya', [PublicPsbController::class, 'periodBiaya']);
    Route::post('/register', [PublicPsbController::class, 'register']);
});

// Student Completion (public, token-based, rate-limited)
Route::prefix('v1/public/student-completion/{registrationId}')->group(function () {
    Route::get('/', [StudentCompletionController::class, 'show'])
        ->middleware('throttle:30,1');
    Route::put('/', [StudentCompletionController::class, 'update'])
        ->middleware('throttle:10,1');
    Route::post('/documents', [StudentCompletionController::class, 'uploadDocument'])
        ->middleware('throttle:10,1');
    Route::delete('/documents/{documentType}', [StudentCompletionController::class, 'deleteDocument'])
        ->middleware('throttle:10,1');
});
