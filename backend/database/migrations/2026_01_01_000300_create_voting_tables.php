<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Voters, OTP verifications, votes, SMS logs and phone blocklist.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voters', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20)->unique();          // E.164, e.g. +8801712345678 (primary identity)
            $table->string('name');
            $table->string('email')->nullable()->index();
            $table->timestamp('phone_verified_at')->nullable();
            $table->string('registration_ip', 45)->nullable();
            $table->timestamps();
            $table->index('created_at');
        });

        Schema::create('vote_verifications', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('competition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 20)->index();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('otp_hash')->nullable();                  // hashed OTP, never plaintext
            $table->timestamp('otp_expires_at')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('send_count')->default(0);
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('vote_token_hash', 64)->nullable()->unique();  // sha256 of the one-time vote token
            $table->timestamp('vote_token_expires_at')->nullable();
            $table->timestamp('consumed_at')->nullable();           // token used for a vote
            $table->string('ip_address', 45)->nullable()->index();
            $table->string('user_agent', 500)->nullable();
            $table->timestamps();
            $table->index(['phone', 'created_at']);
        });

        Schema::create('votes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('competition_id')->constrained()->restrictOnDelete();
            $table->foreignId('participant_id')->constrained()->restrictOnDelete();
            $table->foreignId('voter_id')->constrained()->restrictOnDelete();
            $table->foreignId('verification_id')->nullable()->constrained('vote_verifications')->nullOnDelete();
            /*
             * scope_key enforces the voting rule at the database level:
             *  - "one vote per phone per competition"  -> scope_key = 0
             *  - "one vote per phone per participant"  -> scope_key = participant_id
             * The unique index (competition_id, voter_id, scope_key) makes it impossible
             * for concurrent requests to record a duplicate vote.
             */
            $table->unsignedBigInteger('scope_key')->default(0);
            $table->string('status', 20)->default('valid')->index();   // valid | invalidated
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->string('ip_address', 45)->nullable()->index();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('voted_at')->index();
            $table->timestamp('invalidated_at')->nullable();
            $table->foreignId('invalidated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('invalidation_reason', 1000)->nullable();
            $table->timestamps();

            $table->unique(['competition_id', 'voter_id', 'scope_key'], 'votes_unique_voter_scope');
            $table->index(['competition_id', 'participant_id', 'status']);
            $table->index(['competition_id', 'voted_at']);
        });

        Schema::create('sms_delivery_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('verification_id')->nullable()->constrained('vote_verifications')->nullOnDelete();
            $table->string('phone', 20)->index();
            $table->string('provider', 50);
            $table->string('purpose', 50)->default('otp');
            $table->string('status', 20)->default('queued')->index();   // queued | sent | failed
            $table->string('provider_message_id')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('blocked_phone_numbers', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20)->unique();
            $table->string('reason', 500)->nullable();
            $table->foreignId('blocked_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_phone_numbers');
        Schema::dropIfExists('sms_delivery_logs');
        Schema::dropIfExists('votes');
        Schema::dropIfExists('vote_verifications');
        Schema::dropIfExists('voters');
    }
};
