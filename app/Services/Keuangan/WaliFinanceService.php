<?php

namespace App\Services\Keuangan;

use App\Models\Bill;
use App\Models\PaymentProofSubmission;
use App\Models\School;
use App\Models\StudentPayment;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WaliFinanceService
{
    public const BILL_STATE_OPEN = 'open';

    public const BILL_STATE_SETTLED = 'settled';

    private const OPEN_STATUSES = [Bill::STATUS_PENDING, Bill::STATUS_PARTIAL];

    /**
     * Bills of a linked child. `open` lists bills still accepting payment, oldest due first;
     * `settled` lists paid/waived bills, newest period first; null lists everything.
     */
    public function bills(User $wali, string $studentId, int $perPage, ?string $state = null): LengthAwarePaginator
    {
        $schoolId = $this->authorizeChild($wali, $studentId);

        $query = Bill::query()->where('student_id', $studentId)->where('school_id', $schoolId)
            ->withExists(['proofSubmissions as has_pending_submission' => fn ($query) => $query
                ->where('school_id', $schoolId)->where('status', PaymentProofSubmission::STATUS_PENDING)])
            ->with([
                'assignment' => fn ($query) => $query->where('school_id', $schoolId)->where('student_id', $studentId),
                'assignment.feeType' => fn ($query) => $query->where('school_id', $schoolId),
                // Only the requesting wali's own submissions; another wali's proof stays private.
                'proofSubmissions' => fn ($query) => $query->where('school_id', $schoolId)
                    ->where('submitted_by', $wali->id)->orderByDesc('created_at')->orderByDesc('id'),
            ]);

        if ($state === self::BILL_STATE_OPEN) {
            $query->whereIn('status', self::OPEN_STATUSES)
                ->orderByRaw('due_date IS NULL')->orderBy('due_date')->orderBy('billing_period_start')->orderBy('id');
        } else {
            if ($state === self::BILL_STATE_SETTLED) {
                $query->whereNotIn('status', self::OPEN_STATUSES);
            }
            $query->orderByDesc('billing_period_start')->orderByDesc('id');
        }

        return $query->paginate($perPage)->through(function (Bill $bill) {
            $latest = $bill->proofSubmissions->first();

            return [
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
                'own_latest_submission' => $latest ? [
                    'status' => $latest->status,
                    'amount' => $latest->amount,
                    'payment_date' => $latest->payment_date->toDateString(),
                    'rejection_reason' => $latest->rejection_reason,
                ] : null,
            ];
        });
    }

    /**
     * Totals over every open bill of the child, independent of the page being shown.
     *
     * @return array{open_count: int, total_remaining: int, overdue_count: int}
     */
    public function billSummary(User $wali, string $studentId): array
    {
        $schoolId = $this->authorizeChild($wali, $studentId);
        $today = now('Asia/Jakarta')->toDateString();
        $open = Bill::query()->where('student_id', $studentId)->where('school_id', $schoolId)
            ->whereIn('status', self::OPEN_STATUSES);

        return [
            'open_count' => (clone $open)->count(),
            'total_remaining' => (int) (clone $open)->sum(DB::raw('CASE WHEN expected_amount > paid_amount THEN expected_amount - paid_amount ELSE 0 END')),
            'overdue_count' => (clone $open)->whereNotNull('due_date')->whereDate('due_date', '<', $today)->count(),
        ];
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
                'billing_period_start' => $payment->bill?->billing_period_start?->toDateString(),
                'billing_period_end' => $payment->bill?->billing_period_end?->toDateString(),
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
