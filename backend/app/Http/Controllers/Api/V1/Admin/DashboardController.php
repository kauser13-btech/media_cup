<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\Reports\ReportService;
use App\Support\ApiResponse;
use App\Support\CurrentCompetition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    public function __invoke(Request $request, ReportService $reports): JsonResponse
    {
        $competition = CurrentCompetition::resolve($request);
        $canSeeActivity = $request->user()->hasPermission('votes.view');

        $data = Cache::remember("admin:dashboard:{$competition->id}", now()->addSeconds(15), fn () => [
            'kpis' => $reports->kpis($competition),
            'votes_by_date' => $reports->votesByDate($competition),
            'votes_by_hour' => $reports->votesByHour($competition),
            'votes_by_category' => $reports->votesByCategory($competition),
            'top_participants' => $reports->topParticipants($competition, 10),
            'recent_activity' => $reports->recentActivity($competition, 10),
        ]);

        if (! $canSeeActivity) {
            unset($data['recent_activity']);
        }
        $data['competition'] = ['id' => $competition->id, 'name' => $competition->name, 'slug' => $competition->slug];
        $data['generated_at'] = now()->toIso8601String();

        return ApiResponse::ok($data);
    }
}
