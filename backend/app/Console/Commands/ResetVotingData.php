<?php

namespace App\Console\Commands;

use App\Models\AdminAuditLog;
use App\Models\Competition;
use App\Models\CompetitionParticipant;
use App\Models\SecurityEvent;
use App\Models\SmsDeliveryLog;
use App\Models\Vote;
use App\Models\VoteAuditLog;
use App\Models\Voter;
use App\Models\VoteVerification;
use App\Services\Leaderboard\LeaderboardService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Removes voting data (dummy/demo or test votes) so a competition can start clean.
 *
 * Deletes: votes, vote audit logs, OTP verifications, SMS delivery logs, voters,
 * security events. Resets participant vote counters and rank snapshots.
 * Keeps:   participants, logos, categories, competitions, settings, admin users,
 *          admin audit logs and the blocked-number list.
 *
 *   php artisan votes:reset                       # all competitions, asks for confirmation
 *   php artisan votes:reset --competition=abg-media-cup
 *   php artisan votes:reset --dry-run             # only show what would be deleted
 *   php artisan votes:reset --force               # no prompt (scripts)
 */
class ResetVotingData extends Command
{
    protected $signature = 'votes:reset
        {--competition= : Only reset this competition (slug). Default: all competitions}
        {--keep-security-events : Do not delete suspicious-activity records}
        {--dry-run : Show what would be deleted without deleting anything}
        {--force : Skip the confirmation prompt}
        {--allow-production : Required in addition to --force when APP_ENV=production}';

    protected $description = 'Delete all votes, voters and related OTP/SMS/audit records, and reset vote counters';

    public function handle(LeaderboardService $leaderboard): int
    {
        if (app()->isProduction() && ! $this->option('allow-production')) {
            $this->error('Refusing to delete voting data in production. Re-run with --allow-production (and --force) if this is really intended.');

            return self::FAILURE;
        }

        $competitions = Competition::withTrashed()
            ->when($this->option('competition'), fn ($q, $slug) => $q->where('slug', $slug))
            ->get();
        if ($competitions->isEmpty()) {
            $this->error('No matching competition found.');

            return self::FAILURE;
        }
        $ids = $competitions->pluck('id');
        $scoped = (bool) $this->option('competition');

        $voteIds = Vote::query()->whereIn('competition_id', $ids)->pluck('id');
        $verificationIds = VoteVerification::query()->whereIn('competition_id', $ids)->pluck('id');
        $voterIds = Vote::query()->whereIn('competition_id', $ids)->distinct()->pluck('voter_id');

        $counts = [
            'Votes' => $voteIds->count(),
            'Vote audit logs' => VoteAuditLog::query()->whereIn('vote_id', $voteIds)->count(),
            'OTP / verification records' => $verificationIds->count(),
            'SMS delivery logs' => SmsDeliveryLog::query()->whereIn('verification_id', $verificationIds)->count(),
            // Voters are shared across competitions: only those with no votes elsewhere are removed.
            'Voters' => $scoped
                ? Voter::query()->whereIn('id', $voterIds)->whereDoesntHave('votes', fn ($q) => $q->whereNotIn('competition_id', $ids))->count()
                : Voter::query()->count(),
            'Security events' => $this->option('keep-security-events') ? 0
                : SecurityEvent::query()->when($scoped, fn ($q) => $q->whereIn('competition_id', $ids))->count(),
        ];

        $this->info('Competition(s): '.$competitions->pluck('name')->implode(', '));
        $this->table(['Data', 'Rows to delete'], collect($counts)->map(fn ($n, $k) => [$k, $n])->values()->all());
        $this->line('Participant vote counters and rank snapshots will be reset to zero. Participants, settings and admin users are kept.');

        if ($this->option('dry-run')) {
            $this->comment('Dry run: nothing was deleted.');

            return self::SUCCESS;
        }
        if (array_sum($counts) === 0 && ! CompetitionParticipant::query()->whereIn('competition_id', $ids)->where('vote_count', '>', 0)->exists()) {
            $this->info('Nothing to delete — voting data is already empty.');

            return self::SUCCESS;
        }
        if (! $this->option('force') && ! $this->confirm('Permanently delete this voting data? This cannot be undone.', false)) {
            $this->comment('Cancelled.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($ids, $voteIds, $verificationIds, $voterIds, $scoped) {
            // Children first (foreign keys restrict deletes on votes / voters).
            foreach ($voteIds->chunk(1000) as $chunk) {
                VoteAuditLog::query()->whereIn('vote_id', $chunk)->delete();
            }
            Vote::query()->whereIn('competition_id', $ids)->delete();
            foreach ($verificationIds->chunk(1000) as $chunk) {
                SmsDeliveryLog::query()->whereIn('verification_id', $chunk)->delete();
            }
            VoteVerification::query()->whereIn('competition_id', $ids)->delete();

            if ($scoped) {
                Voter::query()->whereIn('id', $voterIds)->whereDoesntHave('votes')->delete();
            } else {
                SmsDeliveryLog::query()->delete();      // any orphaned logs
                Voter::query()->delete();
            }

            if (! $this->option('keep-security-events')) {
                SecurityEvent::query()->when($scoped, fn ($q) => $q->whereIn('competition_id', $ids))->delete();
            }

            CompetitionParticipant::query()->whereIn('competition_id', $ids)
                ->update(['vote_count' => 0, 'previous_rank' => null, 'rank_snapshot_at' => null]);

            AdminAuditLog::query()->create([
                'action' => 'voting_data.reset',
                'subject_type' => 'Competition',
                'new_values' => ['competition_ids' => $ids->all(), 'source' => 'artisan votes:reset'],
            ]);
        });

        foreach ($competitions as $competition) {
            $leaderboard->invalidate($competition);
            Cache::forget("admin:dashboard:{$competition->id}");
        }

        $this->info('Voting data deleted. Leaderboards now start from zero.');

        return self::SUCCESS;
    }
}
