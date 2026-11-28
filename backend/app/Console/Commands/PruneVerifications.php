<?php

namespace App\Console\Commands;

use App\Models\VoteVerification;
use Illuminate\Console\Command;

/** Removes stale, never-used OTP verification requests (kept 30 days for investigations). */
class PruneVerifications extends Command
{
    protected $signature = 'verifications:prune {--days=30}';

    protected $description = 'Delete unused vote verification requests older than N days';

    public function handle(): int
    {
        $count = VoteVerification::query()
            ->whereNull('consumed_at')
            ->where('created_at', '<', now()->subDays((int) $this->option('days')))
            ->whereDoesntHave('smsLogs', fn ($q) => $q->where('status', 'queued'))
            ->delete();
        $this->info("Pruned {$count} verification requests.");

        return self::SUCCESS;
    }
}
