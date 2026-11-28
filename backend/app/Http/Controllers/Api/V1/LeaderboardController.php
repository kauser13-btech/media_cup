<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CompetitionStatus;
use App\Http\Controllers\Controller;
use App\Models\Competition;
use App\Services\Leaderboard\LeaderboardService;
use App\Services\Settings\CompetitionSettings;
use App\Services\Voting\VotingEligibility;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeaderboardController extends Controller
{
    /** GET /competitions/{slug}/leaderboard?category=&search=&page=&per_page=&limit= */
    public function show(Request $request, Competition $competition, LeaderboardService $leaderboard, CompetitionSettings $settings, VotingEligibility $eligibility): JsonResponse
    {
        abort_if($competition->status === CompetitionStatus::Draft, 404);
        if (! $settings->get($competition, 'leaderboard_public')) {
            return response()->json([
                'success' => false,
                'message' => 'The leaderboard is currently hidden by the organisers.',
                'code' => 'leaderboard_hidden',
            ], 403);
        }

        $validated = $request->validate([
            'category' => ['nullable', 'string', 'max:100'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $board = $leaderboard->get($competition, $validated['category'] ?? null);
        $entries = collect($board['entries']);
        $showCounts = (bool) $settings->get($competition, 'show_vote_counts');

        $podium = $entries->take(3)->values();
        if (! empty($validated['search'])) {
            $needle = mb_strtolower($validated['search']);
            $entries = $entries->filter(fn ($e) => str_contains(mb_strtolower($e['participant']['name']), $needle))->values();
        }

        // Complete ranking by default; pagination only when per_page is given.
        $total = $entries->count();
        $perPage = (int) ($validated['per_page'] ?? max(1, $total));
        $page = (int) ($validated['page'] ?? 1);
        $slice = $entries->slice(($page - 1) * $perPage, $perPage)->values();

        $strip = fn ($e) => $showCounts ? $e : array_merge($e, ['votes' => null, 'percentage' => null]);

        return ApiResponse::ok([
            'entries' => $slice->map($strip),
            'podium' => $podium->map($strip),
            'total_votes' => $showCounts ? $board['total_votes'] : null,
            'generated_at' => $board['generated_at'],
            'refresh_seconds' => max(5, (int) $settings->get($competition, 'leaderboard_refresh_seconds')),
            'voting' => $eligibility->competitionState($competition),
        ], meta: [
            'current_page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => max(1, (int) ceil($total / $perPage)),
        ]);
    }
}
