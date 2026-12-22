<?php

use App\Models\AcademicYear;
use App\Models\Bill;
use App\Models\CashBookCategory;
use App\Models\FeeType;
use App\Models\PaymentProofSubmission;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentFeeAssignment;
use App\Models\StudentPayment;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    $this->school = School::factory()->create();
    $this->wali = User::factory()->create(['school_id' => $this->school->id]);
    $this->wali->assignRole('wali_santri');
    $this->child = Student::factory()->create(['school_id' => $this->school->id]);
    $this->wali->guardianStudents()->attach($this->child->id, ['school_id' => $this->school->id]);
    $this->url = "/api/v1/wali/children/{$this->child->id}";
});

test('linked wali reads paginated bills and only active payment summaries', function (): void {
    $category = CashBookCategory::factory()->for($this->school)->create();
    $fee = FeeType::factory()->forSchool($this->school)->create(['label' => 'SPP', 'cash_book_category_id' => $category->id]);
    $year = AcademicYear::factory()->create(['school_id' => $this->school->id]);
    $assignment = fn (Student $student) => StudentFeeAssignment::factory()->forStudent($student)
        ->forFeeType($fee)->forAcademicYear($year)->create(['locked_amount' => 500000]);
    $childAssignment = $assignment($this->child);
    $bill = Bill::factory()->forAssignment($childAssignment)->partial(125000)->create(['billing_period_start' => '2020-02-01']);
    Bill::factory()->forAssignment($childAssignment)->waived()->create(['billing_period_start' => '2020-01-01']);
    Bill::factory()->forAssignment($childAssignment)->paid()->create(['billing_period_start' => '2019-12-01']);
    Bill::factory()->forAssignment($childAssignment)->pending()->create(['billing_period_start' => '2019-11-01']);
    $payment = StudentPayment::factory()->forBill($bill)->withProof()->create(['amount' => 125000, 'notes' => 'internal', 'payment_date' => '2020-02-10']);
    $olderPayment = StudentPayment::factory()->forBill($bill)->create(['amount' => 25000, 'payment_date' => '2020-01-10']);
    StudentPayment::factory()->forBill($bill)->create()->delete();
    $otherChild = Student::factory()->create(['school_id' => $this->school->id]);
    $otherBill = Bill::factory()->forAssignment($assignment($otherChild))->create();
    StudentPayment::factory()->forBill($otherBill)->create();

    $this->actingAs($this->wali)->getJson($this->url.'/bills?per_page=1')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 4)
        ->assertJsonPath('data.0.id', $bill->id)->assertJsonPath('data.0.status', 'partial')
        ->assertJsonPath('data.0.remaining_amount', 375000)->assertJsonPath('data.0.billing_period_start', '2020-02-01')
        ->assertJsonPath('data.0.has_pending_submission', false)->assertJsonPath('data.0.fee_label', 'SPP');

    $statuses = $this->getJson($this->url.'/bills')->assertOk()->json('data.*.status');
    expect($statuses)->toBe(['partial', 'waived', 'paid', 'pending']);

    $this->getJson($this->url.'/payments?per_page=1')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.id', $payment->id)->assertJsonPath('data.0.amount', 125000)
        ->assertJsonMissingPath('data.0.proof_file_path')->assertJsonMissingPath('data.0.confirmed_by')
        ->assertJsonMissingPath('data.0.notes');
    $this->getJson($this->url.'/payments?per_page=1&page=2')->assertOk()
        ->assertJsonPath('data.0.id', $olderPayment->id);

    $this->wali->guardianStudents()->attach($otherChild->id, ['school_id' => $this->school->id]);
    $this->getJson("/api/v1/wali/children/{$otherChild->id}/bills")->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $otherBill->id);
    $secondWali = User::factory()->create(['school_id' => $this->school->id]);
    $secondWali->assignRole('wali_santri');
    $secondWali->guardianStudents()->attach($this->child->id, ['school_id' => $this->school->id]);
    $this->actingAs($secondWali)->getJson($this->url.'/bills')->assertOk()
        ->assertJsonCount(4, 'data')->assertJsonPath('data.0.id', $bill->id);
});

test('foreign fee labels are not projected from inconsistent relations', function (): void {
    $foreignSchool = School::factory()->create(['is_active' => false]);
    $foreignFee = FeeType::factory()->forSchool($foreignSchool)->create(['label' => 'Foreign fee label']);
    $year = AcademicYear::factory()->create(['school_id' => $this->school->id]);
    $assignment = StudentFeeAssignment::factory()->forStudent($this->child)
        ->forFeeType($foreignFee)->forAcademicYear($year)->create();
    $bill = Bill::factory()->forAssignment($assignment)->create();
    $payment = StudentPayment::factory()->forBill($bill)->create();

    $this->actingAs($this->wali)->getJson($this->url.'/bills')->assertOk()
        ->assertJsonPath('data.0.id', $bill->id)->assertJsonPath('data.0.fee_label', null);
    $this->getJson($this->url.'/payments')->assertOk()
        ->assertJsonPath('data.0.id', $payment->id)->assertJsonPath('data.0.fee_label', null);
});

test('each finance endpoint rechecks role, active school and guardian link', function (string $resource): void {
    $url = $this->url.'/'.$resource;
    $this->getJson($url)->assertUnauthorized();
    $other = User::factory()->create(['school_id' => $this->school->id]);
    $this->actingAs($other)->getJson($url)->assertForbidden();
    $this->getJson('/api/v1/wali/children/'.Str::uuid().'/'.$resource)->assertForbidden();
    $other->assignRole('wali_santri');
    $this->getJson($url)->assertNotFound();
    $otherSchool = School::factory()->create(['is_active' => false]);
    $foreignChild = Student::factory()->create(['school_id' => $otherSchool->id]);
    $this->wali->guardianStudents()->attach($foreignChild->id, ['school_id' => $otherSchool->id]);
    $this->actingAs($this->wali)->getJson("/api/v1/wali/children/{$foreignChild->id}/{$resource}")->assertNotFound();
    $this->child->update(['status' => Student::STATUS_GRADUATED]);
    $this->getJson($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->wali->guardianStudents()->detach($this->child->id);
    $this->getJson($url)->assertNotFound();
    $this->wali->guardianStudents()->attach($this->child->id, ['school_id' => $this->school->id]);
    $this->child->delete();
    $this->getJson($url)->assertNotFound();
})->with(['bills', 'payments']);

test('open and settled views split bills, summary covers every open bill, own submission stays private', function (): void {
    $this->travelTo(now('Asia/Jakarta')->setDate(2026, 3, 15));
    $category = CashBookCategory::factory()->for($this->school)->create();
    $fee = FeeType::factory()->forSchool($this->school)->create(['label' => 'SPP', 'cash_book_category_id' => $category->id]);
    $year = AcademicYear::factory()->create(['school_id' => $this->school->id]);
    $assignment = StudentFeeAssignment::factory()->forStudent($this->child)->forFeeType($fee)->forAcademicYear($year)->create(['locked_amount' => 300000]);
    $overdue = Bill::factory()->forAssignment($assignment)->partial(100000)->create(['billing_period_start' => '2026-01-01', 'billing_period_end' => '2026-01-31', 'due_date' => '2026-01-10']);
    $current = Bill::factory()->forAssignment($assignment)->pending()->create(['billing_period_start' => '2026-03-01', 'due_date' => '2026-03-20']);
    $paid = Bill::factory()->forAssignment($assignment)->paid()->create(['billing_period_start' => '2026-02-01']);
    Bill::factory()->forAssignment($assignment)->waived()->create(['billing_period_start' => '2025-12-01']);
    StudentPayment::factory()->forBill($paid)->create(['payment_date' => '2026-02-05']);
    $otherWali = User::factory()->create(['school_id' => $this->school->id]);
    $proof = fn (Bill $bill, User $by, string $status, ?string $reason = null) => PaymentProofSubmission::create([
        'school_id' => $this->school->id, 'bill_id' => $bill->id, 'submitted_by' => $by->id, 'amount' => 50000,
        'payment_date' => '2026-03-01', 'proof_path' => 'payment_proof_submissions/'.Str::uuid(), 'proof_mime' => 'image/png',
        'status' => $status, 'rejection_reason' => $reason,
    ]);
    $proof($overdue, $this->wali, 'rejected', 'Nominal tidak sesuai');
    $proof($current, $otherWali, 'pending');

    $open = $this->actingAs($this->wali)->getJson($this->url.'/bills?state=open')->assertOk()
        ->assertJsonPath('meta.summary', ['open_count' => 2, 'total_remaining' => 500000, 'overdue_count' => 1]);
    expect($open->json('data.*.id'))->toBe([$overdue->id, $current->id]);
    $open->assertJsonPath('data.0.own_latest_submission.status', 'rejected')
        ->assertJsonPath('data.0.own_latest_submission.rejection_reason', 'Nominal tidak sesuai')
        ->assertJsonPath('data.0.billing_period_end', '2026-01-31')
        // Another wali's pending proof shows only as the shared indicator.
        ->assertJsonPath('data.1.has_pending_submission', true)->assertJsonPath('data.1.own_latest_submission', null);

    $settled = $this->getJson($this->url.'/bills?state=settled&per_page=1')->assertOk()
        ->assertJsonPath('meta.total', 2)->assertJsonPath('meta.summary.open_count', 2);
    expect($settled->json('data.0.id'))->toBe($paid->id);
    $this->getJson($this->url.'/bills?state=anything')->assertUnprocessable();
    $this->getJson($this->url.'/payments')->assertOk()->assertJsonPath('data.0.billing_period_start', '2026-02-01');
});
