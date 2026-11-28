<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CompetitionStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\PublicParticipantResource;
use App\Models\Competition;
use App\Models\CompetitionParticipant;
use App\Services\Leaderboard\LeaderboardService;
use App\Services\Settings\CompetitionSettings;
use App\Services\Voting\VotingEligibility;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ParticipantController extends Controller
{
    public function __construct(
        private readonly LeaderboardService $leaderboard,
        private readonly CompetitionSettings $settings,
        private readonly VotingEligibility $eligibility,
    ) {}

    /**
     * GET /competitions/{slug}/participants?search=&category=&sort=name|votes|order&featured=1&page=&per_page=
     */
    public function index(Request $request, Competition $competition): JsonResponse
    {
        abort_if($competition->status === CompetitionStatus::Draft, 404);
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:name,-name,votes,order'],
            'featured' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $showCounts = (bool) $this->settings->get($competition, 'show_vote_counts');
        $sort = $validated['sort'] ?? 'order';
        if ($sort === 'votes' && ! $showCounts) {
            $sort = 'order';
        }

        $query = CompetitionParticipant::query()
            ->select('competition_participants.*')
            ->join('participants', 'participants.id', '=', 'competition_participants.participant_id')
            ->join('participant_categories', 'participant_categories.id', '=', 'participants.category_id')
            ->where('competition_participants.competition_id', $competition->id)
            ->whereNull('participants.deleted_at')
            ->where('participants.is_active', true)
            ->when($validated['search'] ?? null, fn ($q, $s) => $q->where('participants.name', 'like', '%'.addcslashes($s, '%_\\').'%'))
            ->when($validated['category'] ?? null, fn ($q, $c) => $q->where('participant_categories.slug', $c))
            ->when($request->boolean('featured'), fn ($q) => $q->where('competition_participants.is_featured', true))
            ->with('participant.category');

        match ($sort) {
            'name' => $query->orderBy('participants.name'),
            '-name' => $query->orderByDesc('participants.name'),
            'votes' => $query->orderByDesc('competition_participants.vote_count')->orderBy('participants.name'),
            default => $query->orderBy('competition_participants.display_order')->orderBy('participants.name'),
        };

        $this->prepareResource($competition, $showCounts);
        // All teams are returned in one list unless the caller explicitly asks for pages.
        if (empty($validated['per_page'])) {
            $all = $query->get();

            return ApiResponse::ok(PublicParticipantResource::collection($all), meta: ['total' => $all->count(), 'leader_votes' => $this->leaderVotes($showCounts)]);
        }

        return ApiResponse::ok(PublicParticipantResource::collection($query->paginate($validated['per_page'])->withQueryString()), meta: ['leader_votes' => $this->leaderVotes($showCounts)]);
    }

    /** GET /participants/{slug}?competition=abg-media-cup */
    public function show(Request $request, string $slug): JsonResponse
    {
        $competition = $request->filled('competition')
            ? Competition::query()->where('slug', $request->string('competition'))->firstOrFail()
            : (Competition::default() ?? abort(404));

        $entry = CompetitionParticipant::query()
            ->where('competition_id', $competition->id)
            ->whereHas('participant', fn ($q) => $q->withoutTrashed()->where('slug', $slug)->where('is_active', true))
            ->with('participant.category')
            ->firstOrFail();

        $this->prepareResource($competition, (bool) $this->settings->get($competition, 'show_vote_counts'));
        $state = $this->eligibility->competitionState($competition);

        return ApiResponse::ok([
            'participant' => new PublicParticipantResource($entry),
            'competition' => ['slug' => $competition->slug, 'name' => $competition->name, 'voting' => $state],
            'total_participants' => count(PublicParticipantResource::$ranks),
        ]);
    }

    /** Votes of the overall leader, so clients can scale progress bars relative to first place. */
    private function leaderVotes(bool $showCounts): ?int
    {
        if (! $showCounts) {
            return null;
        }

        return (int) collect(PublicParticipantResource::$ranks)->max('votes');
    }

    private function prepareResource(Competition $competition, bool $showCounts): void
    {
        PublicParticipantResource::$ranks = $this->leaderboard->rankMap($competition);
        PublicParticipantResource::$showCounts = $showCounts;
        PublicParticipantResource::$competitionOpen = $this->eligibility->competitionState($competition)['is_open'];
    }
}
