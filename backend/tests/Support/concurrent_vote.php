<?php

use App\Exceptions\VotingException;
use App\Services\Voting\VoteService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

/**
 * Helper process for ConcurrentVotingTest. Boots the application in the testing
 * environment and submits one vote token at a given start time, so that several
 * OS processes hit the database simultaneously.
 *
 * Usage: php concurrent_vote.php <vote_token> <start_at_unix_float> [idempotency_key]
 */
[$script, $token, $startAt] = $argv + [null, null, null];
$idempotencyKey = $argv[3] ?? null;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Open the DB connection before the barrier so all processes start together.
DB::connection()->getPdo();
while (microtime(true) < (float) $startAt) {
    usleep(500);
}

try {
    $vote = $app->make(VoteService::class)->submit($token, $idempotencyKey ?: null, '127.0.0.1', 'concurrency-test');
    echo json_encode(['ok' => true, 'vote_id' => $vote->id]);
} catch (VotingException $e) {
    echo json_encode(['ok' => false, 'code' => $e->errorCode]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'code' => 'exception', 'message' => $e->getMessage()]);
}
