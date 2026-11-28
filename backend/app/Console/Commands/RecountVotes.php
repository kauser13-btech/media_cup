<?php

namespace App\Console\Commands;

use App\Models\Competition;
use App\Services\Leaderboard\LeaderboardService;
use Illuminate\Console\Command;

class RecountVotes extends Command
{
    protected $signature = 'votes:recount {--competition= : Competition slug (default: all)}';

    protected $description = 'Reconcile denormalised vote counters with the votes table (valid votes only)';

    public function handle(LeaderboardService $leaderboard): int
    {
        $query = Competition::query()->when($this->option('competition'), fn ($q, $s) => $q->where('slug', $s));
        foreach ($query->get() as $competition) {
            $fixed = $leaderboard->recount($competition);
            $fixed ? $this->warn("{$competition->slug}: corrected {$fixed} counters") : $this->info("{$competition->slug}: counters accurate");
        }

        return self::SUCCESS;
    }
}
