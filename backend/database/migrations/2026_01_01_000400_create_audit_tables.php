<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only audit and security event logs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('action', 100)->index();          // e.g. participant.updated
            $table->string('subject_type', 100)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('vote_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vote_id')->constrained()->restrictOnDelete();
            $table->foreignId('admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('action', 50);                    // created | invalidated | restored
            $table->string('previous_status', 20)->nullable();
            $table->string('new_status', 20);
            $table->string('reason', 1000)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        // Suspicious activity monitoring (failed OTPs, rate-limit hits, blocked numbers, duplicates ...)
        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 60)->index();
            $table->string('severity', 10)->default('low');   // low | medium | high
            $table->string('phone', 20)->nullable()->index();
            $table->string('ip_address', 45)->nullable()->index();
            $table->json('context')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_events');
        Schema::dropIfExists('vote_audit_logs');
        Schema::dropIfExists('admin_audit_logs');
    }
};
