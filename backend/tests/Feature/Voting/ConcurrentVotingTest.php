<?php

namespace Tests\Feature\Voting;

use App\Models\CompetitionParticipant;
use App\Models\Vote;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Real concurrency: several OS processes submit votes for the SAME phone number at the
 * same instant, each with its own valid, verified vote token. Exactly one may succeed.
 *
 * Uses DatabaseTruncation (committed data) instead of RefreshDatabase (transaction),
 * because the child processes must see the seeded rows.
 */
class ConcurrentVotingTest extends TestCase
{
    use DatabaseTruncation;

    private const PROCESSES = 6;

    protected function tearDown(): void
    {
        // Leave the database empty for the transactional tests that follow.
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    public function test_simultaneous_submissions_for_one_phone_record_exactly_one_vote(): void
    {
        config(['voting.rate_limits.otp_per_phone_per_hour' => 100]);
        $tokens = [];
        foreach (['ntv', 'btv', 'rtv', 'samakal', 'jugantor', 'dhaka-post'] as $slug) {
            $tokens[] = $this->verifiedToken($slug);
            $this->travel(61)->seconds();   // OTP resend cooldown for the same phone
        }
        $this->travelBack();

        $results = $this->runConcurrently(array_map(fn ($t) => [$t], $tokens));

        $succeeded = array_filter($results, fn ($r) => $r['ok'] ?? false);
        $this->assertCount(1, $succeeded, 'Exactly one concurrent submission may succeed: '.json_encode($results));
        foreach (array_filter($results, fn ($r) => ! ($r['ok'] ?? false)) as $r) {
            $this->assertSame('already_voted', $r['code'], json_encode($r));
        }
        $this->assertSame(1, Vote::query()->count());
        $this->assertSame(1, (int) CompetitionParticipant::query()->sum('vote_count'));
    }

    public function test_simultaneous_replays_of_one_token_record_exactly_one_vote(): void
    {
        $token = $this->verifiedToken('ntv');
        $results = $this->runConcurrently(array_fill(0, self::PROCESSES, [$token]));

        $voteIds = array_unique(array_filter(array_map(fn ($r) => $r['vote_id'] ?? null, $results)));
        $this->assertCount(1, $voteIds, json_encode($results));
        $this->assertSame(1, Vote::query()->count());
        $this->assertSame(1, (int) CompetitionParticipant::query()->sum('vote_count'));
    }

    /** @param array<int, array<int, string>> $argSets */
    private function runConcurrently(array $argSets): array
    {
        Cache::flush();
        $script = base_path('tests/Support/concurrent_vote.php');
        $startAt = sprintf('%.6F', microtime(true) + 1.5);
        $env = array_merge(getenv(), $_ENV, ['APP_ENV' => 'testing', 'DB_DATABASE' => config('database.connections.mysql.database'), 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync']);
        $env = array_filter($env, 'is_scalar');

        $procs = [];
        foreach ($argSets as $i => $args) {
            $cmd = array_merge([PHP_BINARY, $script, $args[0], $startAt], array_slice($args, 1));
            $procs[$i] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $procs[$i] = [$procs[$i], $pipes];
        }

        $results = [];
        foreach ($procs as $i => [$proc, $pipes]) {
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            proc_close($proc);
            $results[$i] = json_decode($out, true) ?? ['ok' => false, 'code' => 'no_output', 'stderr' => substr($err.$out, 0, 500)];
        }

        return $results;
    }
}
