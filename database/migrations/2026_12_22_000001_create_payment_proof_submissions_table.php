<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_proof_submissions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignUuid('bill_id')->constrained('bills')->restrictOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->date('payment_date');
            $table->string('proof_path')->unique();
            $table->string('proof_mime');
            $table->string('status')->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->foreignUuid('payment_id')->nullable()->unique()->constrained('student_payments')->restrictOnDelete();
            $table->timestamps();
            $table->index(['bill_id', 'submitted_by']);
            $table->index(['school_id', 'status', 'created_at']);
        });
        DB::statement("CREATE UNIQUE INDEX payment_proofs_one_pending_per_bill ON payment_proof_submissions (bill_id) WHERE status = 'pending'");
    }

    public function down(): void
    {
        if (DB::table('payment_proof_submissions')->exists()) {
            throw new RuntimeException('Do not roll back a table containing payment audit records.');
        }
        Schema::drop('payment_proof_submissions');
    }
};
