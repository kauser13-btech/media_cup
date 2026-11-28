<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Competitions, categories, participants and the competition <-> participant pivot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competitions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('tagline')->nullable();
            $table->text('description')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('banner_path')->nullable();
            // draft | active | paused | ended | archived
            $table->string('status', 20)->default('draft')->index();
            $table->boolean('voting_enabled')->default(false);   // global voting switch
            $table->boolean('is_default')->default(false)->index();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('competition_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->constrained()->cascadeOnDelete();
            $table->string('key', 100);
            $table->json('value')->nullable();
            $table->timestamps();
            $table->unique(['competition_id', 'key']);
        });

        Schema::create('participant_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100)->unique();
            $table->string('description')->nullable();
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
        });

        Schema::create('participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('participant_categories')->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('website_url')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
            $table->softDeletes();          // archive; never hard-delete participants with votes
            $table->index(['category_id', 'display_order']);
        });

        Schema::create('competition_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->constrained()->restrictOnDelete();
            $table->foreignId('participant_id')->constrained()->restrictOnDelete();
            $table->boolean('voting_enabled')->default(true);   // participant-specific switch
            $table->boolean('is_featured')->default(false);
            $table->unsignedInteger('display_order')->default(0);
            // Denormalised count of VALID votes. Updated inside the vote transaction
            // and reconcilable at any time from the votes table (votes:recount).
            $table->unsignedBigInteger('vote_count')->default(0);
            $table->unsignedInteger('previous_rank')->nullable();   // rank snapshot for "rank change"
            $table->timestamp('rank_snapshot_at')->nullable();
            $table->timestamps();
            $table->unique(['competition_id', 'participant_id']);
            $table->index(['competition_id', 'vote_count']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competition_participants');
        Schema::dropIfExists('participants');
        Schema::dropIfExists('participant_categories');
        Schema::dropIfExists('competition_settings');
        Schema::dropIfExists('competitions');
    }
};
