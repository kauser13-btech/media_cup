<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\VoteStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\InvalidateVoteRequest;
use App\Http\Resources\VoteResource;
use App\Models\Vote;
use App\Services\Audit\AuditLogger;
use App\Services\Voting\VoteService;
use App\Support\ApiResponse;
use App\Support\CurrentCompetition;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class VoteController extends Controller
{
    /** GET /admin/votes?participant_id=&search=&voter=&status=&from=&to=&ip=&per_page= */
    public function index(Request $request): JsonResponse
    {
        $competition = CurrentCompetition::resolve($request);
        $v = $request->validate([
            'participant_id' => ['nullable', 'integer'],
            'participant' => ['nullable', 'string', 'max:100'],
            'voter' => ['nullable', 'string', 'max:100'],
            'voter_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(VoteStatus::values())],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'ip' => ['nullable', 'ip'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $tz = config('voting.display_timezone');
        $like = fn ($s) => '%'.addcslashes($s, '%_\\').'%';

        $q = Vote::query()->where('competition_id', $competition->id)
            ->with('participant:id,name,slug', 'voter:id,name,phone,email,phone_verified_at', 'invalidatedBy:id,name')
            ->when($v['participant_id'] ?? null, fn ($q, $p) => $q->where('participant_id', $p))
            ->when($v['participant'] ?? null, fn ($q, $s) => $q->whereHas('participant', fn ($w) => $w->withTrashed()->where('name', 'like', $like($s))))
            ->when($v['voter_id'] ?? null, fn ($q, $id) => $q->where('voter_id', $id))
            ->when($v['voter'] ?? null, function ($q, $s) use ($like) {
                $phone = PhoneNumber::normalize($s);
                $q->whereHas('voter', fn ($w) => $w->where('name', 'like', $like($s))
                    ->orWhere('email', 'like', $like($s))
                    ->orWhere('phone', 'like', $like($phone ?? (preg_replace('/\D/', '', $s) ?: $s))));
            })
            ->when($v['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($v['ip'] ?? null, fn ($q, $ip) => $q->where('ip_address', $ip))
            ->when($v['from'] ?? null, fn ($q, $f) => $q->where('voted_at', '>=', Carbon::parse($f, $tz)->startOfDay()->utc()))
            ->when($v['to'] ?? null, fn ($q, $t) => $q->where('voted_at', '<=', Carbon::parse($t, $tz)->endOfDay()->utc()))
            ->latest('voted_at')->latest('id');

        return ApiResponse::ok(VoteResource::collection($q->paginate($v['per_page'] ?? 25)->withQueryString()));
    }

    public function show(Vote $vote): JsonResponse
    {
        $vote->load('participant', 'voter', 'invalidatedBy', 'auditLogs.admin', 'competition:id,name,slug');

        return ApiResponse::ok(new VoteResource($vote));
    }

    /** PATCH /admin/votes/{id}/invalidate  { reason } */
    public function invalidate(InvalidateVoteRequest $request, Vote $vote, VoteService $votes, AuditLogger $audit): JsonResponse
    {
        $previous = $vote->status->value;
        $vote = $votes->invalidate($vote, $request->user(), $request->input('reason'), $request->ip());
        $audit->log('vote.invalidated', $vote, ['status' => $previous], ['status' => $vote->status->value, 'reason' => $request->input('reason')]);
        $vote->load('participant', 'voter', 'invalidatedBy', 'auditLogs.admin');

        return ApiResponse::ok(new VoteResource($vote), 'Vote invalidated.');
    }
}
