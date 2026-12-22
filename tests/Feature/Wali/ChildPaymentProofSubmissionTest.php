<?php

use App\Models\AcademicYear;
use App\Models\Bill;
use App\Models\FeeType;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentFeeAssignment;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    $this->school = School::factory()->create();
    $this->child = Student::factory()->create(['school_id' => $this->school->id]);
    $this->wali = User::factory()->create(['school_id' => $this->school->id]);
    $this->otherWali = User::factory()->create(['school_id' => $this->school->id]);
    foreach ([$this->wali, $this->otherWali] as $wali) {
        $wali->assignRole('wali_santri');
        $wali->guardianStudents()->attach($this->child->id, ['school_id' => $this->school->id]);
    }
    $fee = FeeType::factory()->forSchool($this->school)->create();
    $year = AcademicYear::factory()->create(['school_id' => $this->school->id]);
    $assignment = StudentFeeAssignment::factory()->forStudent($this->child)->forFeeType($fee)->forAcademicYear($year)->create();
    $this->bill = Bill::factory()->forAssignment($assignment)->create(['expected_amount' => 500000]);
    $this->childUrl = "/api/v1/wali/children/{$this->child->id}";
    $this->submitUrl = $this->childUrl."/bills/{$this->bill->id}/payment-proof-submissions";
    Storage::fake('local');
    Storage::fake('public');
});

function transferEvidence(array $overrides = []): array
{
    return array_replace([
        'amount' => 125000,
        'payment_date' => '2020-02-10',
        'proof' => UploadedFile::fake()->image('proof.png'),
    ], $overrides);
}

test('a partial transfer is pending and its file remains private to the submitting wali', function (): void {
    $submitted = $this->actingAs($this->wali)->post($this->submitUrl, transferEvidence(), ['Accept' => 'application/json']);
    $submitted->assertCreated()->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.amount', 125000)->assertJsonMissingPath('data.proof_path');
    $submissionId = $submitted->json('data.id');
    $list = $this->childUrl.'/payment-proof-submissions';
    $file = $list.'/'.$submissionId.'/proof';

    $this->getJson($list)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $submissionId)
        ->assertJsonPath('data.0.fee_label', $this->bill->assignment->feeType->label)
        ->assertJsonPath('data.0.billing_period_start', $this->bill->billing_period_start->toDateString());
    $this->get($file)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('Cache-Control', 'no-store, private');
    $this->getJson($this->childUrl.'/payments')->assertOk()->assertJsonCount(0, 'data');
    $this->assertDatabaseCount('cash_book_entries', 0);
    expect(Storage::disk('public')->allFiles())->toBe([]);

    $this->actingAs($this->otherWali)->getJson($this->childUrl.'/bills')->assertOk()
        ->assertJsonPath('data.0.has_pending_submission', true)->assertJsonPath('data.0.remaining_amount', 500000);
    $this->getJson($list)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson($file)->assertNotFound();
    $this->post($this->submitUrl, transferEvidence(), ['Accept' => 'application/json'])->assertConflict();
    expect(Storage::disk('local')->allFiles())->toHaveCount(1);

    $this->wali->guardianStudents()->detach($this->child->id);
    $this->actingAs($this->wali)->getJson($file)->assertNotFound();
    $this->getJson($list)->assertNotFound();
});

test('only eligible bills and valid evidence are accepted', function (): void {
    $text = UploadedFile::fake()->createWithContent('text.txt', 'This is not an image');
    $this->post($this->submitUrl, transferEvidence(), ['Accept' => 'application/json'])->assertUnauthorized();
    $this->actingAs($this->wali)->post($this->submitUrl, transferEvidence([
        'amount' => 0,
        'payment_date' => now()->addWeek()->toDateString(),
        'proof' => new UploadedFile($text->getPathname(), 'proof.png', 'image/png', test: true),
    ]), ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors(['amount', 'payment_date', 'proof']);
    $this->post($this->submitUrl, transferEvidence(['amount' => 500001]), ['Accept' => 'application/json'])->assertConflict();
    $this->bill->update(['status' => Bill::STATUS_WAIVED]);
    $this->post($this->submitUrl, transferEvidence(), ['Accept' => 'application/json'])->assertConflict();
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

test('a failed write does not create a submission or reserve any balance', function (bool $throws): void {
    $disk = Mockery::mock(FilesystemAdapter::class);
    $write = $disk->shouldReceive('putFileAs')->once();
    $throws ? $write->andThrow(new RuntimeException('Synthetic storage failure')) : $write->andReturn(false);
    $disk->shouldReceive('delete')->once()->andReturn(true);
    Storage::set('local', $disk);

    $this->actingAs($this->wali)->post($this->submitUrl, transferEvidence(), ['Accept' => 'application/json'])->assertServerError();
    $this->getJson($this->childUrl.'/payment-proof-submissions')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson($this->childUrl.'/bills')->assertOk()
        ->assertJsonPath('data.0.has_pending_submission', false)->assertJsonPath('data.0.remaining_amount', 500000);
    $this->getJson($this->childUrl.'/payments')->assertOk()->assertJsonCount(0, 'data');
    $this->assertDatabaseCount('cash_book_entries', 0);
})->with([false, true]);

test('an out-of-scope bill is not found even when the payload is invalid', function (): void {
    $otherChild = Student::factory()->create(['school_id' => $this->school->id]);
    $assignment = StudentFeeAssignment::findOrFail($this->bill->student_fee_assignment_id);
    $wrongChild = Bill::factory()->forAssignment($assignment)->create(['student_id' => $otherChild->id, 'billing_period_start' => '2020-01-01']);
    $wrongSchool = Bill::factory()->forAssignment($assignment)->create(['school_id' => School::factory()->create()->id, 'billing_period_start' => '2020-02-01']);

    $this->actingAs($this->wali);
    foreach ([$wrongChild, $wrongSchool] as $bill) {
        $url = $this->childUrl."/bills/{$bill->id}/payment-proof-submissions";
        $this->postJson($url, [])->assertNotFound();
        $this->post($url, transferEvidence(), ['Accept' => 'application/json'])->assertNotFound();
    }
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

test('only the owner learns that a proof file is missing; deleting its bill is still blocked', function (): void {
    $list = $this->childUrl.'/payment-proof-submissions';
    $id = $this->actingAs($this->wali)->post($this->submitUrl, transferEvidence(), ['Accept' => 'application/json'])->assertCreated()->json('data.id');
    Storage::disk('local')->delete(Storage::disk('local')->allFiles());
    $file = $list.'/'.$id.'/proof';
    $this->getJson($file)->assertGone();
    $this->getJson($list)->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($this->otherWali)->getJson($file)->assertNotFound();

    $admin = User::factory()->create(['school_id' => $this->school->id]);
    $admin->assignRole('super_admin');
    $assignment = StudentFeeAssignment::findOrFail($this->bill->student_fee_assignment_id);
    $otherBill = Bill::factory()->forAssignment($assignment)->create(['billing_period_start' => '2020-01-01']);
    $this->actingAs($admin)->deleteJson('/api/v1/bills/'.$this->bill->id)->assertConflict();
    $this->deleteJson('/api/v1/bills/'.$otherBill->id)->assertOk();
    $this->assertSoftDeleted($otherBill);
});
