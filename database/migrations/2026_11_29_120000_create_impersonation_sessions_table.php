<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Jejak penyamaran.
 *
 * Selama menyamar, perubahan data tercatat atas nama user yang disamar. Tabel
 * ini satu-satunya tempat yang menyimpan siapa manusia di baliknya — tanpa ini,
 * tindakan selama penyamaran tidak bisa dipertanggungjawabkan kepada siapa pun.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('impersonation_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('impersonator_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('impersonated_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            // Dibaca saat berhenti: sesi aktif milik user yang sedang disamar.
            $table->index(['impersonated_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('impersonation_sessions');
    }
};
