<?php

namespace App\Http\Requests\Keuangan;

use App\Services\Keuangan\PaymentProofSubmissionService;
use Illuminate\Foundation\Http\FormRequest;

class StorePaymentProofSubmissionRequest extends FormRequest
{
    public function authorize(PaymentProofSubmissionService $submissions): bool
    {
        $submissions->authorizeSubmission($this->user(), $this->route('student'), $this->route('bill'));

        return true;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1'],
            'payment_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Jakarta')->toDateString()],
            'proof' => ['required', 'file', 'mimetypes:'.implode(',', array_keys(PaymentProofSubmissionService::PROOF_EXTENSIONS)), 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.*' => 'Masukkan nominal transfer dalam rupiah bulat, minimal Rp1.',
            'payment_date.*' => 'Masukkan tanggal transfer yang tidak melewati hari ini.',
            'proof.*' => 'Pilih satu file JPG, PNG, WebP, atau PDF berukuran maksimal 5 MB.',
        ];
    }
}
