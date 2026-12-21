<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentProofSubmission extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'pending';

    protected $fillable = ['school_id', 'bill_id', 'submitted_by', 'amount', 'payment_date', 'proof_path', 'proof_mime', 'status', 'reviewed_by', 'reviewed_at', 'rejection_reason', 'payment_id'];

    protected $hidden = ['proof_path', 'proof_mime'];

    protected $casts = ['amount' => 'integer', 'payment_date' => 'date', 'reviewed_at' => 'datetime'];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }
}
