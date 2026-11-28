<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CompetitionStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\CompetitionResource;
use App\Models\Competition;
use App\Models\ParticipantCategory;
use App\Services\Leaderboard\LeaderboardService;
use App\Services\Settings\CompetitionSettings;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class CompetitionController extends Controller
{
    public function index(): JsonResponse
    {
        $competitions = Competition::query()
            ->whereNotIn('status', [CompetitionStatus::Draft, CompetitionStatus::Archived])
            ->orderByDesc('is_default')->orderByDesc('starts_at')
            ->get();

        return ApiResponse::ok(CompetitionResource::collection($competitions));
    }

    public function show(Competition $competition, LeaderboardService $leaderboard, CompetitionSettings $settings): JsonResponse
    {
        abort_if($competition->status === CompetitionStatus::Draft, 404);

        $stats = $leaderboard->stats($competition);
        if (! $settings->get($competition, 'show_vote_counts')) {
            $stats['total_votes'] = null;
        }

        return ApiResponse::ok([
            'competition' => new CompetitionResource($competition),
            'stats' => $stats,
            'categories' => CategoryResource::collection(ParticipantCategory::query()->orderBy('display_order')->get()),
        ]);
    }
}
