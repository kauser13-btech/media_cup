<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Leaderboard\LeaderboardService;
use App\Support\ApiResponse;
use App\Support\CurrentCompetition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeaderboardController extends Controller
{
    /** Admin view: always visible (even if the public leaderboard is hidden) and uncached. */
    public function show(Request $request, LeaderboardService $leaderboard): JsonResponse
    {
        $request->validate(['category' => ['nullable', 'string', 'max:100']]);

        return ApiResponse::ok($leaderboard->compute(CurrentCompetition::resolve($request), $request->input('category')));
    }

    /** POST /admin/leaderboard/recount — reconcile counters with the votes table */
    public function recount(Request $request, LeaderboardService $leaderboard, AuditLogger $audit): JsonResponse
    {
        $competition = CurrentCompetition::resolve($request);
        $fixed = $leaderboard->recount($competition);
        $audit->log('leaderboard.recounted', $competition, new: ['corrected_rows' => $fixed]);

        return ApiResponse::ok(['corrected_rows' => $fixed], $fixed ? "Recount complete: {$fixed} counters corrected." : 'Recount complete: all counters were accurate.');
    }

    /** POST /admin/leaderboard/snapshot — store current ranks for "rank change" */
    public function snapshot(Request $request, LeaderboardService $leaderboard, AuditLogger $audit): JsonResponse
    {
        $competition = CurrentCompetition::resolve($request);
        $count = $leaderboard->snapshotRanks($competition);
        $audit->log('leaderboard.snapshot', $competition, new: ['entries' => $count]);

        return ApiResponse::ok(['entries' => $count], 'Rank snapshot saved.');
    }
}
