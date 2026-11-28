<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Reports\ExportService;
use App\Services\Reports\ReportService;
use App\Support\ApiResponse;
use App\Support\CurrentCompetition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function overview(Request $request): JsonResponse
    {
        $c = CurrentCompetition::resolve($request);

        return ApiResponse::ok([
            'kpis' => $this->reports->kpis($c),
            'votes_by_category' => $this->reports->votesByCategory($c),
            'verified_voters_by_date' => $this->reports->verifiedVotersByDate($c),
        ]);
    }

    public function votes(Request $request): JsonResponse
    {
        $v = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'], 'date' => ['nullable', 'date']]);
        $c = CurrentCompetition::resolve($request);

        return ApiResponse::ok([
            'daily' => $this->reports->votesByDate($c, $v['from'] ?? null, $v['to'] ?? null),
            'hourly' => $this->reports->votesByHour($c, $v['date'] ?? null),
        ]);
    }

    public function participants(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->reports->participantsReport(CurrentCompetition::resolve($request)));
    }

    public function suspicious(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->reports->suspicious(CurrentCompetition::resolve($request)));
    }

    /** GET /admin/reports/export?type=participants|daily|votes|voters|categories&format=csv|xlsx */
    public function export(Request $request, ExportService $exports, AuditLogger $audit)
    {
        $v = $request->validate([
            'type' => ['required', Rule::in(ExportService::TYPES)],
            'format' => ['nullable', 'in:csv,xlsx'],
            'status' => ['nullable', 'in:valid,invalidated'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        $user = $request->user();
        $needs = match ($v['type']) {
            'voters' => 'voters.export',
            'votes' => 'votes.view',
            default => null,
        };
        if ($needs && ! $user->hasPermission($needs)) {
            return response()->json(['success' => false, 'message' => 'You do not have permission to export this data.', 'code' => 'forbidden'], 403);
        }

        $c = CurrentCompetition::resolve($request);
        $audit->log('report.exported', $c, new: ['type' => $v['type'], 'format' => $v['format'] ?? 'csv']);

        return $exports->export($c, $v['type'], $v['format'] ?? 'csv', $user, $v);
    }
}
