<?php

namespace App\Services\Keuangan;

use App\Models\Bill;
use App\Models\PaymentProofSubmission;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PaymentProofSubmissionService
{
    public const PROOF_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public function __construct(private readonly WaliFinanceService $finance) {}

    public function authorizeSubmission(User $wali, string $studentId, string $billId): void
    {
        $schoolId = $this->finance->authorizeChild($wali, $studentId);
        abort_unless($this->scopedBill($schoolId, $studentId, $billId)->exists(), 404);
    }

    public function submit(User $wali, string $studentId, string $billId, array $data, UploadedFile $proof): array
    {
        $schoolId = $this->finance->authorizeChild($wali, $studentId);
        $bills = $this->scopedBill($schoolId, $studentId, $billId);
        abort_unless((clone $bills)->exists(), 404);

        $disk = Storage::disk('local');
        $id = Str::uuid()->toString();
        $directory = 'payment_proof_submissions/'.$schoolId;
        $path = $directory.'/'.$id;
        $mime = $proof->getMimeType();
        $readyToCommit = false;

        try {
            if ($disk->putFileAs($directory, $proof, $id) !== $path) {
                throw new RuntimeException('Payment proof write failed.');
            }
            $submission = DB::transaction(function () use ($wali, $studentId, $bills, $schoolId, $data, $id, $path, $mime, &$readyToCommit): PaymentProofSubmission {
                $bill = $bills->lockForUpdate()->firstOrFail();
                abort_unless($this->finance->authorizeChild($wali, $studentId) === $schoolId, 404);
                abort_unless(
                    in_array($bill->status, [Bill::STATUS_PENDING, Bill::STATUS_PARTIAL], true) && $data['amount'] <= $bill->expected_amount - $bill->paid_amount,
                    409,
                    'Nominal transfer melebihi sisa tagihan atau tagihan tidak dapat dibayar.'
                );
                abort_if(PaymentProofSubmission::query()->where('bill_id', $bill->id)->where('status', PaymentProofSubmission::STATUS_PENDING)->exists(), 409, 'Tagihan ini sudah memiliki bukti yang menunggu verifikasi.');

                $submission = new PaymentProofSubmission([
                    'school_id' => $schoolId,
                    'bill_id' => $bill->id,
                    'submitted_by' => $wali->id,
                    'amount' => $data['amount'],
                    'payment_date' => $data['payment_date'],
                    'proof_path' => $path,
                    'proof_mime' => $mime,
                    'status' => PaymentProofSubmission::STATUS_PENDING,
                ]);
                $submission->id = $id;
                $submission->saveOrFail();
                $readyToCommit = true;

                return $submission;
            });
        } catch (Throwable $error) {
            // A lost commit acknowledgement does not prove the row was rolled back.
            if (! $readyToCommit) {
                try {
                    if (! $disk->delete($path)) {
                        report(new RuntimeException('Payment proof cleanup failed.'));
                    }
                } catch (Throwable) {
                    report(new RuntimeException('Payment proof cleanup failed.'));
                }
            }
            throw $error;
        }

        return $this->summary($submission->load('bill.assignment.feeType'));
    }

    public function listings(User $wali, string $studentId, int $perPage): LengthAwarePaginator
    {
        return $this->ownSubmissions($wali, $studentId)->with(['bill.assignment.feeType'])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($perPage)->through($this->summary(...));
    }

    public function proof(User $wali, string $studentId, string $submissionId): StreamedResponse
    {
        abort_unless(Str::isUuid($submissionId), 404);
        $submission = $this->ownSubmissions($wali, $studentId)->findOrFail($submissionId);
        $disk = Storage::disk('local');
        $extension = self::PROOF_EXTENSIONS[$submission->proof_mime] ?? null;
        abort_unless($extension && $disk->exists($submission->proof_path), 410, 'File bukti transfer tidak tersedia.', ['Cache-Control' => 'private, no-store']);

        return $disk->download($submission->proof_path, 'bukti-transfer.'.$extension, [
            'Content-Type' => $submission->proof_mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function scopedBill(string $schoolId, string $studentId, string $billId): Builder
    {
        abort_unless(Str::isUuid($billId), 404);

        return Bill::query()->where('school_id', $schoolId)->where('student_id', $studentId)->whereKey($billId);
    }

    private function ownSubmissions(User $wali, string $studentId): Builder
    {
        $schoolId = $this->finance->authorizeChild($wali, $studentId);

        return PaymentProofSubmission::query()->where('school_id', $schoolId)->where('submitted_by', $wali->id)
            ->whereHas('bill', fn ($bill) => $bill->where('school_id', $schoolId)->where('student_id', $studentId));
    }

    private function summary(PaymentProofSubmission $submission): array
    {
        return [
            'id' => $submission->id,
            'bill_id' => $submission->bill_id,
            'fee_label' => $submission->bill?->assignment?->feeType?->label,
            'billing_period_start' => $submission->bill?->billing_period_start?->toDateString(),
            'billing_period_end' => $submission->bill?->billing_period_end?->toDateString(),
            'amount' => $submission->amount,
            'payment_date' => $submission->payment_date->toDateString(),
            'status' => $submission->status,
            'created_at' => $submission->created_at->toISOString(),
            'reviewed_at' => $submission->reviewed_at?->toISOString(),
            'rejection_reason' => $submission->rejection_reason,
            'payment_id' => $submission->payment_id,
            'payment_reversed' => false,
        ];
    }
}
