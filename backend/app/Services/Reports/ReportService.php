<?php

namespace App\Services\Reports;

use App\Enums\VoteStatus;
use App\Models\Competition;
use App\Models\CompetitionParticipant;
use App\Models\SecurityEvent;
use App\Models\Vote;
use App\Services\Voting\VotingEligibility;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Aggregated analytics. All timestamps are stored in UTC and grouped by the
 * configured local offset (default Asia/Dhaka, +06:00).
 */
class ReportService
{
    public function __construct(private readonly VotingEligibility $eligibility) {}

    private function offset(): string
    {
        $o = (string) config('voting.reporting_tz_offset', '+00:00');

        return preg_match('/^[+-]\d{2}:\d{2}$/', $o) ? $o : '+00:00';
    }

    private function localExpr(string $column = 'votes.voted_at'): string
    {
        return "CONVERT_TZ({$column}, '+00:00', '{$this->offset()}')";
    }

    private function localNow(): CarbonImmutable
    {
        return CarbonImmutable::now(config('voting.display_timezone'));
    }

    private function validVotes(Competition $c)
    {
        return Vote::query()->where('votes.competition_id', $c->id)->where('votes.status', VoteStatus::Valid);
    }

    public function kpis(Competition $c): array
    {
        $todayStart = $this->localNow()->startOfDay()->utc();
        $weekStart = $this->localNow()->startOfWeek()->utc();
        $totals = Vote::query()->where('competition_id', $c->id)
            ->selectRaw('SUM(status = ?) AS valid_votes, SUM(status = ?) AS invalid_votes', [VoteStatus::Valid->value, VoteStatus::Invalidated->value])
            ->first();

        return [
            'total_votes' => (int) $totals->valid_votes,
            'invalidated_votes' => (int) $totals->invalid_votes,
            'total_verified_voters' => (int) $this->validVotes($c)
                ->join('voters', 'voters.id', '=', 'votes.voter_id')
                ->whereNotNull('voters.phone_verified_at')
                ->distinct()->count('votes.voter_id'),
            'total_participants' => CompetitionParticipant::query()->where('competition_id', $c->id)
                ->whereHas('participant', fn ($q) => $q->where('is_active', true))->count(),
            'votes_today' => $this->validVotes($c)->where('voted_at', '>=', $todayStart)->count(),
            'votes_this_week' => $this->validVotes($c)->where('voted_at', '>=', $weekStart)->count(),
            'voting' => $this->eligibility->competitionState($c),
            'competition_status' => $c->status->value,
        ];
    }

    /** @return array<int, array{date: string, votes: int, invalidated: int}> */
    public function votesByDate(Competition $c, ?string $from = null, ?string $to = null): array
    {
        $tz = config('voting.display_timezone');
        $toDate = $to ? CarbonImmutable::parse($to, $tz)->endOfDay() : $this->localNow()->endOfDay();
        $fromDate = $from ? CarbonImmutable::parse($from, $tz)->startOfDay() : $toDate->subDays(13)->startOfDay();

        $rows = Vote::query()->where('competition_id', $c->id)
            ->whereBetween('voted_at', [$fromDate->utc(), $toDate->utc()])
            ->selectRaw("DATE({$this->localExpr()}) AS d, SUM(status = ?) AS valid_votes, SUM(status = ?) AS invalid_votes", [VoteStatus::Valid->value, VoteStatus::Invalidated->value])
            ->groupBy('d')->get()->keyBy(fn ($r) => (string) $r->d);

        $out = [];
        for ($d = $fromDate; $d->lte($toDate); $d = $d->addDay()) {
            $key = $d->toDateString();
            $out[] = ['date' => $key, 'votes' => (int) ($rows[$key]->valid_votes ?? 0), 'invalidated' => (int) ($rows[$key]->invalid_votes ?? 0)];
        }

        return $out;
    }

    /** Votes per hour for a local date (default: today), 24 buckets. */
    public function votesByHour(Competition $c, ?string $date = null): array
    {
        $day = $date ? CarbonImmutable::parse($date, config('voting.display_timezone')) : $this->localNow();
        $rows = $this->validVotes($c)
            ->whereBetween('voted_at', [$day->startOfDay()->utc(), $day->endOfDay()->utc()])
            ->selectRaw("HOUR({$this->localExpr()}) AS h, COUNT(*) AS c")
            ->groupBy('h')->pluck('c', 'h');

        return collect(range(0, 23))->map(fn ($h) => ['hour' => sprintf('%02d:00', $h), 'votes' => (int) ($rows[$h] ?? 0)])->all();
    }

    public function votesByCategory(Competition $c): array
    {
        return CompetitionParticipant::query()
            ->join('participants', 'participants.id', '=', 'competition_participants.participant_id')
            ->join('participant_categories', 'participant_categories.id', '=', 'participants.category_id')
            ->where('competition_participants.competition_id', $c->id)
            ->groupBy('participant_categories.id', 'participant_categories.name', 'participant_categories.slug')
            ->orderBy('participant_categories.id')
            ->selectRaw('participant_categories.name AS category, participant_categories.slug AS slug, SUM(competition_participants.vote_count) AS votes, COUNT(*) AS participants')
            ->get()
            ->map(fn ($r) => ['category' => $r->category, 'slug' => $r->slug, 'votes' => (int) $r->votes, 'participants' => (int) $r->participants])
            ->all();
    }

    public function participantsReport(Competition $c): array
    {
        $invalid = Vote::query()->where('competition_id', $c->id)->where('status', VoteStatus::Invalidated)
            ->groupBy('participant_id')->pluck(DB::raw('COUNT(*)'), 'participant_id');
        $today = $this->validVotes($c)->where('voted_at', '>=', $this->localNow()->startOfDay()->utc())
            ->groupBy('participant_id')->pluck(DB::raw('COUNT(*)'), 'participant_id');

        $entries = CompetitionParticipant::query()->where('competition_id', $c->id)
            ->with('participant.category')->orderByDesc('vote_count')->orderBy('display_order')->get();
        $total = max(1, (int) $entries->sum('vote_count'));

        $rank = 0;
        $prev = null;

        return $entries->values()->map(function ($e, $i) use ($invalid, $today, $total, &$rank, &$prev) {
            if ($prev !== $e->vote_count) {
                $rank = $i + 1;
                $prev = $e->vote_count;
            }

            return [
                'rank' => $rank,
                'participant_id' => $e->participant_id,
                'name' => $e->participant->name,
                'category' => $e->participant->category->name,
                'valid_votes' => (int) $e->vote_count,
                'invalidated_votes' => (int) ($invalid[$e->participant_id] ?? 0),
                'votes_today' => (int) ($today[$e->participant_id] ?? 0),
                'percentage' => round($e->vote_count / $total * 100, 2),
                'voting_enabled' => $e->voting_enabled,
                'is_active' => $e->participant->is_active && ! $e->participant->trashed(),
            ];
        })->all();
    }

    public function topParticipants(Competition $c, int $limit = 10): array
    {
        return array_slice($this->participantsReport($c), 0, $limit);
    }

    public function recentActivity(Competition $c, int $limit = 10): array
    {
        return Vote::query()->where('competition_id', $c->id)
            ->with('participant:id,name,slug', 'voter:id,name,phone')
            ->latest('voted_at')->limit($limit)->get()
            ->map(fn (Vote $v) => [
                'id' => $v->id,
                'participant' => $v->participant?->name,
                'voter' => $v->voter?->name,
                'phone' => PhoneNumber::mask($v->voter?->phone),
                'status' => $v->status->value,
                'voted_at' => $v->voted_at?->toIso8601String(),
            ])->all();
    }

    public function verifiedVotersByDate(Competition $c, int $days = 14): array
    {
        $from = $this->localNow()->subDays($days - 1)->startOfDay();
        $rows = DB::table('voters')
            ->whereNotNull('phone_verified_at')
            ->where('phone_verified_at', '>=', $from->utc())
            ->whereExists(fn ($q) => $q->from('votes')->whereColumn('votes.voter_id', 'voters.id')->where('votes.competition_id', $c->id))
            ->selectRaw("DATE({$this->localExpr('voters.phone_verified_at')}) AS d, COUNT(*) AS c")
            ->groupBy('d')->pluck('c', 'd');

        $out = [];
        for ($d = $from; $d->lte($this->localNow()); $d = $d->addDay()) {
            $out[] = ['date' => $d->toDateString(), 'verified_voters' => (int) ($rows[$d->toDateString()] ?? 0)];
        }

        return $out;
    }

    public function suspicious(Competition $c): array
    {
        $since = now()->subDays(7);

        return [
            'events_by_type' => SecurityEvent::query()
                ->where(fn ($q) => $q->where('competition_id', $c->id)->orWhereNull('competition_id'))
                ->where('created_at', '>=', $since)
                ->groupBy('type')->selectRaw('type, COUNT(*) AS c')->orderByDesc('c')
                ->get()->map(fn ($r) => ['type' => $r->type, 'count' => (int) $r->c])->all(),
            'top_vote_ips' => Vote::query()->where('competition_id', $c->id)->whereNotNull('ip_address')
                ->where('voted_at', '>=', $since)
                ->groupBy('ip_address')->havingRaw('COUNT(*) > 1')
                ->selectRaw('ip_address, COUNT(*) AS votes, COUNT(DISTINCT participant_id) AS participants, MAX(voted_at) AS last_vote_at')
                ->orderByDesc('votes')->limit(20)->get()
                ->map(fn ($r) => ['ip_address' => $r->ip_address, 'votes' => (int) $r->votes, 'participants' => (int) $r->participants, 'last_vote_at' => $r->last_vote_at])->all(),
            'recent_events' => SecurityEvent::query()
                ->where(fn ($q) => $q->where('competition_id', $c->id)->orWhereNull('competition_id'))
                ->latest('id')->limit(50)->get()
                ->map(fn ($e) => [
                    'id' => $e->id, 'type' => $e->type, 'severity' => $e->severity,
                    'phone' => PhoneNumber::mask($e->phone), 'ip_address' => $e->ip_address,
                    'context' => $e->context, 'created_at' => $e->created_at?->toIso8601String(),
                ])->all(),
        ];
    }
}
