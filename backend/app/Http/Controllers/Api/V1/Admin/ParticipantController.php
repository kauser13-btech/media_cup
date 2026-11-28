<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\VoteStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ParticipantRequest;
use App\Http\Resources\AdminParticipantResource;
use App\Models\Competition;
use App\Models\CompetitionParticipant;
use App\Models\Participant;
use App\Models\Vote;
use App\Services\Audit\AuditLogger;
use App\Services\Leaderboard\LeaderboardService;
use App\Services\Reports\ReportService;
use App\Support\ApiResponse;
use App\Support\CurrentCompetition;
use App\Support\MediaStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ParticipantController extends Controller
{
    private const ENTRY_FIELDS = ['voting_enabled', 'is_featured'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LeaderboardService $leaderboard,
    ) {}

    /** GET /admin/participants?search=&category_id=&status=active|inactive|archived|all&voting=enabled|disabled&sort=&per_page= */
    public function index(Request $request): JsonResponse
    {
        $competition = CurrentCompetition::resolve($request);
        $v = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:active,inactive,archived,all'],
            'voting' => ['nullable', 'in:enabled,disabled'],
            'sort' => ['nullable', 'in:order,name,-name,votes,-votes,created'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $q = Participant::query()
            ->select('participants.*')
            ->leftJoin('competition_participants as cp', fn ($j) => $j->on('cp.participant_id', '=', 'participants.id')->where('cp.competition_id', $competition->id))
            ->with('category');

        match ($v['status'] ?? 'all') {
            'active' => $q->where('participants.is_active', true),
            'inactive' => $q->where('participants.is_active', false),
            'archived' => $q->onlyTrashed(),
            default => $q->withTrashed(),
        };

        $q->when($v['search'] ?? null, fn ($q, $s) => $q->where('participants.name', 'like', '%'.addcslashes($s, '%_\\').'%'))
            ->when($v['category_id'] ?? null, fn ($q, $c) => $q->where('participants.category_id', $c))
            ->when(($v['voting'] ?? null) === 'enabled', fn ($q) => $q->where('cp.voting_enabled', true))
            ->when(($v['voting'] ?? null) === 'disabled', fn ($q) => $q->where('cp.voting_enabled', false));

        match ($v['sort'] ?? 'order') {
            'name' => $q->orderBy('participants.name'),
            '-name' => $q->orderByDesc('participants.name'),
            'votes' => $q->orderBy('cp.vote_count'),
            '-votes' => $q->orderByDesc('cp.vote_count'),
            'created' => $q->orderByDesc('participants.created_at'),
            default => $q->orderBy('participants.display_order')->orderBy('participants.name'),
        };

        // All teams in one list unless pages are explicitly requested.
        if (empty($v['per_page'])) {
            $all = $q->get();
            $this->attachEntries($all, $competition);

            return ApiResponse::ok(AdminParticipantResource::collection($all), meta: ['total' => $all->count()]);
        }

        $page = $q->paginate($v['per_page'])->withQueryString();
        $this->attachEntries($page->getCollection(), $competition);

        return ApiResponse::ok(AdminParticipantResource::collection($page));
    }

    public function store(ParticipantRequest $request): JsonResponse
    {
        $competition = CurrentCompetition::resolve($request);
        $data = $request->validated();

        $participant = DB::transaction(function () use ($data, $request, $competition) {
            $participant = Participant::query()->create([
                'category_id' => $data['category_id'],
                'name' => $data['name'],
                'slug' => $this->uniqueSlug($data['slug'] ?? $data['name']),
                'description' => $data['description'] ?? null,
                'website_url' => $data['website_url'] ?? null,
                'is_active' => $data['is_active'] ?? true,
                'display_order' => $data['display_order'] ?? ((int) Participant::withTrashed()->max('display_order') + 1),
                'logo_path' => $request->hasFile('logo') ? MediaStorage::store($request->file('logo'), 'participants') : null,
            ]);
            CompetitionParticipant::query()->create([
                'competition_id' => $competition->id,
                'participant_id' => $participant->id,
                'voting_enabled' => $data['voting_enabled'] ?? true,
                'is_featured' => $data['is_featured'] ?? false,
                'display_order' => $participant->display_order,
            ]);

            return $participant;
        });

        $this->audit->log('participant.created', $participant, new: $participant->only(['name', 'slug', 'category_id', 'is_active']));
        $this->leaderboard->invalidate($competition);

        return ApiResponse::created($this->present($participant, $competition), 'Participant created.');
    }

    public function show(Request $request, int $participant, ReportService $reports): JsonResponse
    {
        $competition = CurrentCompetition::resolve($request);
        $model = Participant::withTrashed()->with('category')->findOrFail($participant);

        $votes = Vote::query()->where('competition_id', $competition->id)->where('participant_id', $model->id);
        $stats = [
            'valid_votes' => (clone $votes)->where('status', VoteStatus::Valid)->count(),
            'invalidated_votes' => (clone $votes)->where('status', VoteStatus::Invalidated)->count(),
            'votes_today' => (clone $votes)->where('status', VoteStatus::Valid)->where('voted_at', '>=', now(config('voting.display_timezone'))->startOfDay()->utc())->count(),
            'last_vote_at' => (clone $votes)->max('voted_at'),
            'daily' => (clone $votes)->where('status', VoteStatus::Valid)->where('voted_at', '>=', now()->subDays(13)->startOfDay())
                ->selectRaw("DATE(CONVERT_TZ(voted_at, '+00:00', ?)) AS d, COUNT(*) AS c", [config('voting.reporting_tz_offset')])
                ->groupBy('d')->orderBy('d')->get()->map(fn ($r) => ['date' => (string) $r->d, 'votes' => (int) $r->c]),
        ];

        return ApiResponse::ok(['participant' => $this->present($model, $competition), 'stats' => $stats]);
    }

    public function update(ParticipantRequest $request, int $participant): JsonResponse
    {
        $competition = CurrentCompetition::resolve($request);
        $model = Participant::withTrashed()->findOrFail($participant);
        $data = $request->validated();
        $original = $model->getAttributes();

        DB::transaction(function () use ($model, $data, $request, $competition) {
            $fields = array_intersect_key($data, array_flip(['name', 'category_id', 'description', 'website_url', 'is_active', 'display_order']));
            if (array_key_exists('slug', $data) && $data['slug'] && $data['slug'] !== $model->slug) {
                $fields['slug'] = $this->uniqueSlug($data['slug'], $model->id);
            }
            if ($request->hasFile('logo')) {
                MediaStorage::delete($model->logo_path);
                $fields['logo_path'] = MediaStorage::store($request->file('logo'), 'participants');
            } elseif (! empty($data['remove_logo'])) {
                MediaStorage::delete($model->logo_path);
                $fields['logo_path'] = null;
            }
            $model->fill($fields)->save();

            $entryFields = array_intersect_key($data, array_flip(self::ENTRY_FIELDS));
            if (isset($fields['display_order'])) {
                $entryFields['display_order'] = $fields['display_order'];
            }
            $entry = CompetitionParticipant::query()->firstOrCreate(
                ['competition_id' => $competition->id, 'participant_id' => $model->id],
                ['display_order' => $model->display_order]
            );
            $entryOriginal = $entry->getAttributes();
            $entry->fill($entryFields)->save();
            $this->audit->logChanges('participant.competition_entry_updated', $entry, $entryOriginal);
        });

        $this->audit->logChanges('participant.updated', $model, $original);
        $this->leaderboard->invalidate($competition);

        return ApiResponse::ok($this->present($model->refresh(), $competition), 'Participant updated.');
    }

    /** Archives (soft-deletes) — votes and history are always preserved. */
    public function destroy(Request $request, int $participant): JsonResponse
    {
        $competition = CurrentCompetition::resolve($request);
        $model = Participant::query()->findOrFail($participant);
        $model->delete();
        $this->audit->log('participant.archived', $model, ['deleted_at' => null], ['deleted_at' => $model->deleted_at?->toIso8601String()]);
        $this->leaderboard->invalidate($competition);

        return ApiResponse::ok(null, 'Participant archived. Existing votes are preserved.');
    }

    public function restore(Request $request, int $participant): JsonResponse
    {
        $competition = CurrentCompetition::resolve($request);
        $model = Participant::onlyTrashed()->findOrFail($participant);
        $model->restore();
        $this->audit->log('participant.restored', $model);
        $this->leaderboard->invalidate($competition);

        return ApiResponse::ok($this->present($model, $competition), 'Participant restored.');
    }

    /** PATCH /admin/participants/{id}/voting-status  { voting_enabled: bool } */
    public function votingStatus(Request $request, int $participant): JsonResponse
    {
        $data = $request->validate(['voting_enabled' => ['required', 'boolean']]);
        $competition = CurrentCompetition::resolve($request);
        $model = Participant::withTrashed()->findOrFail($participant);

        $entry = CompetitionParticipant::query()
            ->where('competition_id', $competition->id)->where('participant_id', $model->id)->firstOrFail();
        $original = $entry->getAttributes();
        $entry->forceFill(['voting_enabled' => $data['voting_enabled']])->save();
        $this->audit->logChanges($data['voting_enabled'] ? 'participant.voting_enabled' : 'participant.voting_disabled', $entry, $original);
        $this->leaderboard->invalidate($competition);

        return ApiResponse::ok($this->present($model, $competition), $data['voting_enabled'] ? 'Voting enabled for participant.' : 'Voting disabled for participant.');
    }

    /** PATCH /admin/participants/reorder  { order: [participant_id, ...] } */
    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate(['order' => ['required', 'array', 'max:1000'], 'order.*' => ['integer']]);
        $competition = CurrentCompetition::resolve($request);
        DB::transaction(function () use ($data, $competition) {
            foreach (array_values($data['order']) as $i => $id) {
                Participant::withTrashed()->whereKey($id)->update(['display_order' => $i + 1]);
                CompetitionParticipant::query()->where('competition_id', $competition->id)->where('participant_id', $id)->update(['display_order' => $i + 1]);
            }
        });
        $this->audit->log('participant.reordered', null, new: ['order' => $data['order']]);
        $this->leaderboard->invalidate($competition);

        return ApiResponse::ok(null, 'Display order updated.');
    }

    private function present(Participant $participant, Competition $competition): AdminParticipantResource
    {
        $participant->loadMissing('category');
        $this->attachEntries(collect([$participant]), $competition);

        return new AdminParticipantResource($participant);
    }

    private function attachEntries($participants, Competition $competition): void
    {
        $entries = CompetitionParticipant::query()->where('competition_id', $competition->id)
            ->whereIn('participant_id', $participants->pluck('id'))->get()->keyBy('participant_id');
        foreach ($participants as $p) {
            $p->setRelation('currentEntry', $entries[$p->id] ?? null);
        }
        AdminParticipantResource::$ranks = $this->leaderboard->rankMap($competition);
    }

    private function uniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug(str_replace('.', ' ', $source)) ?: 'participant';
        $slug = $base;
        $i = 2;
        while (Participant::withTrashed()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
