<?php

namespace App\Services\Keuangan;

use App\Models\Bill;
use App\Models\PaymentProofSubmission;
use App\Models\School;
use App\Models\StudentPayment;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class WaliFinanceService
{
    public function bills(User $wali, string $studentId, int $perPage): LengthAwarePaginator
    {
        $schoolId = $this->authorizeChild($wali, $studentId);

        return Bill::query()->where('student_id', $studentId)->where('school_id', $schoolId)
            ->withExists(['proofSubmissions as has_pending_submission' => fn ($query) => $query
                ->where('school_id', $schoolId)->where('status', PaymentProofSubmission::STATUS_PENDING)])
            ->with([
                'assignment' => fn ($query) => $query->where('school_id', $schoolId)->where('student_id', $studentId),
                'assignment.feeType' => fn ($query) => $query->where('school_id', $schoolId),
            ])->orderByDesc('billing_period_start')->orderByDesc('id')
            ->paginate($perPage)->through(fn (Bill $bill) => [
                'id' => $bill->id,
                'fee_label' => $bill->assignment?->feeType?->label,
                'billing_period_start' => $bill->billing_period_start?->toDateString(),
                'billing_period_end' => $bill->billing_period_end?->toDateString(),
                'due_date' => $bill->due_date?->toDateString(),
                'expected_amount' => $bill->expected_amount,
                'paid_amount' => $bill->paid_amount,
                'remaining_amount' => max(0, $bill->expected_amount - $bill->paid_amount),
                'status' => $bill->status,
                'has_pending_submission' => $bill->has_pending_submission,
            ]);
    }

    public function payments(User $wali, string $studentId, int $perPage): LengthAwarePaginator
    {
        $schoolId = $this->authorizeChild($wali, $studentId);

        return StudentPayment::query()->where('student_id', $studentId)->where('school_id', $schoolId)
            ->withWhereHas('bill', fn ($query) => $query->where('student_id', $studentId)->where('school_id', $schoolId))
            ->with([
                'bill.assignment' => fn ($query) => $query->where('school_id', $schoolId)->where('student_id', $studentId),
                'bill.assignment.feeType' => fn ($query) => $query->where('school_id', $schoolId),
            ])->orderByDesc('payment_date')->orderByDesc('id')
            ->paginate($perPage)->through(fn (StudentPayment $payment) => [
                'id' => $payment->id,
                'bill_id' => $payment->bill_id,
                'fee_label' => $payment->bill?->assignment?->feeType?->label,
                'amount' => $payment->amount,
                'payment_date' => $payment->payment_date->toDateString(),
                'payment_method' => $payment->payment_method,
            ]);
    }

    public function authorizeChild(User $wali, string $studentId): string
    {
        abort_unless(Str::isUuid($studentId), 404);
        $schoolId = School::activeOrFail()->id;
        $hasLinkedChild = $wali->school_id === $schoolId && $wali->guardianStudents()
            ->whereKey($studentId)->where('students.school_id', $schoolId)->wherePivot('school_id', $schoolId)->exists();

        abort_unless($hasLinkedChild, 404);

        return $schoolId;
    }
}
