<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\VoterResource;
use App\Models\BlockedPhoneNumber;
use App\Models\Voter;
use App\Services\Audit\AuditLogger;
use App\Services\Reports\ExportService;
use App\Support\ApiResponse;
use App\Support\CurrentCompetition;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class VoterController extends Controller
{
    /** GET /admin/voters?search=&name=&phone=&email=&verified=&blocked=&participant_id=&from=&to=&per_page= */
    public function index(Request $request): JsonResponse
    {
        $competition = CurrentCompetition::resolve($request);
        $v = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'name' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'string', 'max:190'],
            'verified' => ['nullable', 'boolean'],
            'blocked' => ['nullable', 'boolean'],
            'participant_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $tz = config('voting.display_timezone');
        $like = fn ($s) => '%'.addcslashes($s, '%_\\').'%';

        $q = Voter::query()
            ->select('voters.*')
            ->selectRaw('EXISTS(SELECT 1 FROM blocked_phone_numbers b WHERE b.phone = voters.phone AND (b.expires_at IS NULL OR b.expires_at > ?)) AS is_blocked', [now()])
            ->whereHas('votes', fn ($q) => $q->where('competition_id', $competition->id)
                ->when($v['participant_id'] ?? null, fn ($q, $p) => $q->where('participant_id', $p)))
            ->withCount(['votes' => fn ($q) => $q->where('competition_id', $competition->id)])
            ->with(['latestVote' => fn ($q) => $q->where('competition_id', $competition->id)->with('participant:id,name')])
            ->when($v['search'] ?? null, function ($q, $s) use ($like) {
                $phone = PhoneNumber::normalize($s);
                $q->where(fn ($w) => $w->where('voters.name', 'like', $like($s))
                    ->orWhere('voters.email', 'like', $like($s))
                    ->orWhere('voters.phone', 'like', $like($phone ?? preg_replace('/\D/', '', $s) ?: $s)));
            })
            ->when($v['name'] ?? null, fn ($q, $s) => $q->where('voters.name', 'like', $like($s)))
            ->when($v['email'] ?? null, fn ($q, $s) => $q->where('voters.email', 'like', $like($s)))
            ->when($v['phone'] ?? null, fn ($q, $s) => $q->where('voters.phone', 'like', $like(PhoneNumber::normalize($s) ?? preg_replace('/\D/', '', $s))))
            ->when(array_key_exists('verified', $v) && $v['verified'] !== null, fn ($q) => $request->boolean('verified') ? $q->whereNotNull('phone_verified_at') : $q->whereNull('phone_verified_at'))
            ->when(array_key_exists('blocked', $v) && $v['blocked'] !== null, fn ($q) => $q->having('is_blocked', $request->boolean('blocked') ? 1 : 0))
            ->when($v['from'] ?? null, fn ($q, $f) => $q->where('voters.created_at', '>=', Carbon::parse($f, $tz)->startOfDay()->utc()))
            ->when($v['to'] ?? null, fn ($q, $t) => $q->where('voters.created_at', '<=', Carbon::parse($t, $tz)->endOfDay()->utc()))
            ->latest('voters.id');

        return ApiResponse::ok(VoterResource::collection($q->paginate($v['per_page'] ?? 25)->withQueryString()));
    }

    public function show(Request $request, Voter $voter, AuditLogger $audit): JsonResponse
    {
        $voter->load(['votes' => fn ($q) => $q->with('participant', 'competition:id,name')->latest('voted_at')])->loadCount('votes');
        $voter->setAttribute('is_blocked', BlockedPhoneNumber::isBlocked($voter->phone));

        if ($request->user()->hasPermission('voters.view_sensitive')) {
            $audit->log('voter.viewed', $voter);   // access to personal data is audited
        }

        $verifications = DB::table('vote_verifications')->where('phone', $voter->phone)
            ->selectRaw('COUNT(*) AS total, SUM(verified_at IS NOT NULL) AS verified, SUM(attempts) AS attempts')->first();

        return ApiResponse::ok([
            'voter' => new VoterResource($voter),
            'verification_summary' => [
                'requests' => (int) $verifications->total,
                'verified' => (int) $verifications->verified,
                'otp_attempts' => (int) $verifications->attempts,
            ],
        ]);
    }

    public function export(Request $request, ExportService $exports, AuditLogger $audit)
    {
        $format = $request->validate(['format' => ['nullable', 'in:csv,xlsx']])['format'] ?? 'csv';
        $competition = CurrentCompetition::resolve($request);
        $audit->log('voters.exported', $competition, new: ['format' => $format]);

        return $exports->export($competition, 'voters', $format, $request->user());
    }
}
