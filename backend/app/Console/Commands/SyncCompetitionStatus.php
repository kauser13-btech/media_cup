<?php

namespace App\Console\Commands;

use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Services\Audit\AuditLogger;
use App\Services\Leaderboard\LeaderboardService;
use Illuminate\Console\Command;

/**
 * Scheduled voting operations: marks competitions as ended once their end date passes.
 * (Start dates are enforced live by VotingEligibility, so no action is needed at start time.)
 */
class SyncCompetitionStatus extends Command
{
    protected $signature = 'competitions:sync-status';

    protected $description = 'Close competitions whose voting end date has passed';

    public function handle(AuditLogger $audit, LeaderboardService $leaderboard): int
    {
        $ended = Competition::query()
            ->whereIn('status', [CompetitionStatus::Active, CompetitionStatus::Paused])
            ->whereNotNull('ends_at')->where('ends_at', '<=', now())
            ->get();

        foreach ($ended as $competition) {
            $original = $competition->getAttributes();
            $competition->forceFill(['status' => CompetitionStatus::Ended])->save();
            $audit->logChanges('competition.auto_ended', $competition, $original);
            $leaderboard->snapshotRanks($competition);
            $this->info("Ended: {$competition->name}");
        }

        return self::SUCCESS;
    }
}
