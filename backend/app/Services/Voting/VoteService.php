<?php

namespace App\Services\Voting;

use App\Enums\VoteMode;
use App\Enums\VoteStatus;
use App\Exceptions\VotingException;
use App\Models\AdminUser;
use App\Models\BlockedPhoneNumber;
use App\Models\Competition;
use App\Models\CompetitionParticipant;
use App\Models\Vote;
use App\Models\VoteAuditLog;
use App\Models\Voter;
use App\Models\VoteVerification;
use App\Services\Leaderboard\LeaderboardService;
use App\Services\Security\SecurityMonitor;
use App\Services\Settings\CompetitionSettings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Steps 4–6: record a verified vote exactly once and update derived statistics.
 *
 * Correctness guarantees:
 *  - The vote row, the vote counter and the token consumption are committed in ONE transaction.
 *  - The voter row is locked (SELECT … FOR UPDATE) so concurrent submissions for the same
 *    phone are serialised.
 *  - The unique index votes_unique_voter_scope is the final guard against duplicates.
 *  - Caches are invalidated only after the transaction commits.
 */
class VoteService
{
    public function __construct(
        private readonly CompetitionSettings $settings,
        private readonly VotingEligibility $eligibility,
        private readonly LeaderboardService $leaderboard,
        private readonly SecurityMonitor $monitor,
    ) {}

    public function submit(string $voteToken, ?string $idempotencyKey, ?string $ip, ?string $userAgent): Vote
    {
        // Idempotent replay: the same Idempotency-Key returns the originally recorded vote.
        if ($idempotencyKey && ($existing = Vote::query()->where('idempotency_key', $idempotencyKey)->first())) {
            $this->assertReplayMatches($existing, $voteToken);

            return $existing;
        }

        $verification = VoteVerification::query()->where('vote_token_hash', hash('sha256', $voteToken))->first();
        if (! $verification) {
            throw new VotingException('Your verification session is invalid. Please verify your mobile number again.', 'invalid_vote_token', 401);
        }
        if ($verification->consumed_at) {
            $vote = Vote::query()->where('verification_id', $verification->id)->first();
            if ($vote) {
                return $vote;   // network retry of an already successful submission
            }
            throw new VotingException('This verification has already been used.', 'vote_token_used', 409);
        }
        if ($verification->vote_token_expires_at?->isPast()) {
            throw new VotingException('Your verification has expired. Please verify your mobile number again.', 'vote_token_expired', 401);
        }

        $competition = Competition::query()->findOrFail($verification->competition_id);
        $entry = CompetitionParticipant::query()
            ->where('competition_id', $competition->id)
            ->where('participant_id', $verification->participant_id)
            ->with('participant')
            ->firstOrFail();

        // Re-check every rule at submission time — settings may have changed since the OTP was sent.
        $this->eligibility->assertCanVote($competition, $entry);
        if (BlockedPhoneNumber::isBlocked($verification->phone)) {
            $this->monitor->record(SecurityMonitor::BLOCKED_PHONE, 'high', $verification->phone, $ip, $competition->id);
            throw new VotingException('This mobile number is not allowed to vote.', 'phone_blocked', 403);
        }

        $mode = $this->settings->voteMode($competition);
        $otpVerified = $verification->verified_at !== null;

        try {
            $vote = DB::transaction(function () use ($verification, $competition, $entry, $mode, $otpVerified, $idempotencyKey, $ip, $userAgent) {
                // 1. Lock and re-check the verification (single use).
                $locked = VoteVerification::query()->whereKey($verification->id)->lockForUpdate()->first();
                if ($locked->consumed_at) {
                    throw new VotingException('This verification has already been used.', 'vote_token_used', 409);
                }

                // 2. Upsert the voter atomically, then lock the row to serialise concurrent votes.
                $now = now();
                Voter::query()->upsert([[
                    'phone' => $locked->phone,
                    'name' => $locked->name,
                    'email' => $locked->email,
                    'registration_ip' => $ip,
                    'phone_verified_at' => $otpVerified ? $now : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]], ['phone'], $otpVerified ? ['name', 'email', 'phone_verified_at', 'updated_at'] : ['name', 'email', 'updated_at']);
                $voter = Voter::query()->where('phone', $locked->phone)->lockForUpdate()->firstOrFail();

                // 3. Rule check under lock (also covers votes recorded under a previous vote mode).
                $already = Vote::query()
                    ->where('competition_id', $competition->id)
                    ->where('voter_id', $voter->id)
                    ->when($mode === VoteMode::PerParticipant, fn ($q) => $q->where('participant_id', $entry->participant_id))
                    ->exists();
                if ($already) {
                    throw VotingException::duplicate();
                }

                // 4. Insert — the unique index is the last line of defence.
                $vote = Vote::query()->create([
                    'uuid' => (string) Str::uuid(),
                    'competition_id' => $competition->id,
                    'participant_id' => $entry->participant_id,
                    'voter_id' => $voter->id,
                    'verification_id' => $locked->id,
                    'scope_key' => $mode->scopeKey($entry->participant_id),
                    'status' => VoteStatus::Valid,
                    'idempotency_key' => $idempotencyKey,
                    'ip_address' => $ip,
                    'user_agent' => $userAgent ? substr($userAgent, 0, 500) : null,
                    'voted_at' => $now,
                ]);

                // 5. Derived counter, inside the same transaction.
                CompetitionParticipant::query()->whereKey($entry->id)->increment('vote_count');

                $locked->forceFill(['consumed_at' => $now])->save();

                VoteAuditLog::query()->create([
                    'vote_id' => $vote->id,
                    'action' => 'created',
                    'previous_status' => null,
                    'new_status' => VoteStatus::Valid->value,
                    'ip_address' => $ip,
                ]);

                return $vote;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            if ($idempotencyKey && ($existing = Vote::query()->where('idempotency_key', $idempotencyKey)->first())) {
                return $existing;
            }
            $this->monitor->record(SecurityMonitor::DUPLICATE_VOTE, 'medium', $verification->phone, $ip, $competition->id);
            throw VotingException::duplicate();
        } catch (VotingException $e) {
            if ($e->errorCode === 'already_voted') {
                $this->monitor->record(SecurityMonitor::DUPLICATE_VOTE, 'medium', $verification->phone, $ip, $competition->id);
            }
            throw $e;
        }

        // Post-commit work: derived caches and monitoring.
        $this->leaderboard->invalidate($competition);
        $this->flagHighVolumeIp($competition, $ip);

        return $vote;
    }

    /**
     * Marks a vote as invalid. The vote row is preserved; only its status changes.
     */
    public function invalidate(Vote $vote, AdminUser $admin, string $reason, ?string $ip): Vote
    {
        $vote = DB::transaction(function () use ($vote, $admin, $reason, $ip) {
            $locked = Vote::query()->whereKey($vote->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === VoteStatus::Invalidated) {
                throw new VotingException('This vote has already been invalidated.', 'already_invalidated', 409);
            }

            $previous = $locked->status->value;
            $locked->forceFill([
                'status' => VoteStatus::Invalidated,
                'invalidated_at' => now(),
                'invalidated_by' => $admin->id,
                'invalidation_reason' => $reason,
            ])->save();

            CompetitionParticipant::query()
                ->where('competition_id', $locked->competition_id)
                ->where('participant_id', $locked->participant_id)
                ->where('vote_count', '>', 0)
                ->decrement('vote_count');

            VoteAuditLog::query()->create([
                'vote_id' => $locked->id,
                'admin_user_id' => $admin->id,
                'action' => 'invalidated',
                'previous_status' => $previous,
                'new_status' => VoteStatus::Invalidated->value,
                'reason' => $reason,
                'ip_address' => $ip,
            ]);

            return $locked;
        });

        $this->leaderboard->invalidate($vote->competition);

        return $vote;
    }

    private function assertReplayMatches(Vote $existing, string $voteToken): void
    {
        $verificationId = VoteVerification::query()->where('vote_token_hash', hash('sha256', $voteToken))->value('id');
        if ($verificationId !== $existing->verification_id) {
            throw new VotingException('Idempotency key has already been used for a different request.', 'idempotency_conflict', 422);
        }
    }

    private function flagHighVolumeIp(Competition $competition, ?string $ip): void
    {
        if (! $ip) {
            return;
        }
        $threshold = (int) config('voting.suspicious.votes_per_ip_per_hour');
        $count = Vote::query()
            ->where('competition_id', $competition->id)
            ->where('ip_address', $ip)
            ->where('voted_at', '>=', now()->subHour())
            ->count();
        if ($count === $threshold + 1 || ($count > $threshold && $count % $threshold === 0)) {
            $this->monitor->record(SecurityMonitor::HIGH_IP_VOLUME, 'high', null, $ip, $competition->id, ['votes_last_hour' => $count]);
        }
    }
}
