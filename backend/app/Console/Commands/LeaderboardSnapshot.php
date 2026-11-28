<?php

namespace App\Console\Commands;

use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Services\Leaderboard\LeaderboardService;
use Illuminate\Console\Command;

class LeaderboardSnapshot extends Command
{
    protected $signature = 'leaderboard:snapshot {--competition= : Competition slug (default: all active)}';

    protected $description = 'Store current ranks so the leaderboard can show rank movement';

    public function handle(LeaderboardService $leaderboard): int
    {
        $query = Competition::query();
        $this->option('competition')
            ? $query->where('slug', $this->option('competition'))
            : $query->whereIn('status', [CompetitionStatus::Active, CompetitionStatus::Paused]);

        foreach ($query->get() as $competition) {
            $this->info("{$competition->slug}: ".$leaderboard->snapshotRanks($competition).' entries');
        }

        return self::SUCCESS;
    }
}
