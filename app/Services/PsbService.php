<?php

namespace App\Services;

use App\Events\RegistrationCreated;
use App\Models\ClassLevel;
use App\Models\Registration;
use App\Models\RegistrationPeriod;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Services\Keuangan\StudentFeeAssignmentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class PsbService
{
    public function __construct(
        private RegistrationNumberGenerator $registrationNumberGenerator,
        private StudentFeeAssignmentService $feeAssignmentService,
    ) {}

    public function register(array $validatedData): Registration
    {
        $activePeriod = RegistrationPeriod::where('is_active', true)
            ->where('registration_open', '<=', now())
            ->where('registration_close', '>=', now())
            ->first();

        $status = Registration::STATUS_NEW;

        if ($activePeriod && $activePeriod->student_quota !== null && $activePeriod->enrolled_count >= $activePeriod->student_quota) {
            $status = Registration::STATUS_WAITLIST;
        }

        $school = School::activeOrFail();

        $registration = Registration::create([
            ...$validatedData,
            'registration_period_id' => $activePeriod?->id,
            'registration_number' => $this->registrationNumberGenerator->generate(),
            'status' => $status,
            'school_id' => $school->id,
        ]);

        RegistrationCreated::dispatch($registration);

        return $registration;
    }

    public function acceptRegistration(Registration $registration, User $adminUser, string $classLevelSlug): array
    {
        return DB::transaction(function () use ($registration, $adminUser, $classLevelSlug) {
            $guardianUser = null;
            $temporaryPassword = null;

            if ($registration->guardian_name !== null) {
                $temporaryPassword = Str::random(10);
                $guardianEmail = $registration->guardian_email ?? $registration->guardian_phone.'@wali.ribath.local';

                $guardianUser = User::create([
                    'name' => $registration->guardian_name,
                    'email' => $guardianEmail,
                    'password' => Hash::make($temporaryPassword),
                    'school_id' => $registration->school_id,
                ]);

                $guardianRole = Role::firstOrCreate(
                    ['name' => 'wali_santri', 'guard_name' => 'web']
                );
                $guardianUser->assignRole($guardianRole);
            }

            $entryDate = $registration->period?->entry_date ?? now()->toDateString();

            $student = Student::create([
                'school_id' => $registration->school_id,
                'registration_id' => $registration->id,
                'full_name' => $registration->full_name,
                'birth_place' => $registration->birth_place,
                'birth_date' => $registration->birth_date,
                'gender' => $registration->gender,
                'program' => $registration->preferred_program,
                'class_level' => $classLevelSlug,
                'class_level_id' => ClassLevel::idForSchoolSlug($registration->school_id, $classLevelSlug),
                'status' => 'active',
                'entry_date' => $entryDate,
            ]);

            if ($guardianUser !== null) {
                $student->guardians()->attach($guardianUser->id, ['school_id' => $registration->school_id]);
            }

            // Snapshot tarif locked per FR-009. Hard-fails (DomainException → 422)
            // jika AY aktif ≠ 1 — admin wajib fix AY config dulu sebelum approve.
            $this->feeAssignmentService->snapshotForStudent($student);

            $registration->update([
                'status' => Registration::STATUS_ACCEPTED,
                'reviewed_at' => now(),
                'reviewed_by' => $adminUser->id,
            ]);

            if ($registration->period) {
                $registration->period->increment('enrolled_count');
            }

            // Compatibility projection for the PSB acceptance response only.
            $student->setAttribute('guardian_user_id', $guardianUser?->id);
            $result = [
                'student' => $student,
                'registration' => $registration->fresh(),
            ];

            if ($guardianUser) {
                $result['guardian_user'] = [
                    'id' => $guardianUser->id,
                    'name' => $guardianUser->name,
                    'email' => $guardianUser->email,
                    'temporary_password' => $temporaryPassword,
                ];

                if ($registration->guardian_phone) {
                    $result['guardian_whatsapp_link'] = $this->generateGuardianWhatsAppLink(
                        $registration->guardian_phone,
                        $registration->guardian_name,
                        $registration->full_name,
                        $guardianUser->email,
                        $temporaryPassword
                    );
                }
            }

            return $result;
        });
    }

    public function rejectRegistration(Registration $registration, User $adminUser, string $rejectionReason): Registration
    {
        $registration->update([
            'status' => Registration::STATUS_REJECTED,
            'reviewed_at' => now(),
            'reviewed_by' => $adminUser->id,
            'rejection_reason' => $rejectionReason,
        ]);

        return $registration->fresh();
    }

    public function archiveRegistration(Registration $registration): Registration
    {
        $registration->update(['is_archived' => true]);

        return $registration->fresh();
    }

    public function unarchiveRegistration(Registration $registration): Registration
    {
        $registration->update(['is_archived' => false]);

        return $registration->fresh();
    }

    public function getRegistrationStats(?string $registrationPeriodId = null): array
    {
        $query = Registration::query()->where('is_archived', false);

        if ($registrationPeriodId) {
            $query->where('registration_period_id', $registrationPeriodId);
        }

        $stats = $query->selectRaw("
            COUNT(*) as total,
            COUNT(*) FILTER (WHERE status = 'new') as new,
            COUNT(*) FILTER (WHERE status = 'contacted') as contacted,
            COUNT(*) FILTER (WHERE status = 'interview') as interview,
            COUNT(*) FILTER (WHERE status = 'visited') as visited,
            COUNT(*) FILTER (WHERE status = 'accepted') as accepted,
            COUNT(*) FILTER (WHERE status = 'rejected') as rejected,
            COUNT(*) FILTER (WHERE status = 'waitlist') as waitlist,
            COUNT(*) FILTER (WHERE status = 'cancelled') as cancelled
        ")->first();

        return $stats->toArray();
    }

    private function formatPhoneNumberForWhatsApp(string $phone): string
    {
        $digitsOnly = preg_replace('/\D/', '', $phone);

        if (str_starts_with($digitsOnly, '0')) {
            $digitsOnly = '62'.substr($digitsOnly, 1);
        }

        return $digitsOnly;
    }

    private function generateGuardianWhatsAppLink(
        string $phone,
        string $guardianName,
        string $studentName,
        string $email,
        string $temporaryPassword
    ): string {
        $formattedPhone = $this->formatPhoneNumberForWhatsApp($phone);

        $appUrl = config('app.url');

        $message = "Assalamu'alaikum {$guardianName},\n\n"
            ."Anak Anda {$studentName} telah diterima di Ribath Masjid Riyadh Solo.\n\n"
            ."Berikut akun Wali Santri Anda:\n"
            ."Email: {$email}\n"
            ."Password: {$temporaryPassword}\n\n"
            ."Silakan login di {$appUrl} untuk memantau perkembangan anak Anda.\n\n"
            .'Jazakumullahu khairan.';

        return 'https://wa.me/'.$formattedPhone.'?text='.urlencode($message);
    }
}
