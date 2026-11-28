<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlockedPhoneNumber;
use App\Models\Voter;
use App\Services\Audit\AuditLogger;
use App\Support\ApiResponse;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BlockedPhoneController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $sensitive = $request->user()->hasPermission('voters.view_sensitive');
        $page = BlockedPhoneNumber::query()->with('blocker:id,name')
            ->when($request->input('search'), fn ($q, $s) => $q->where('phone', 'like', '%'.preg_replace('/\D/', '', $s).'%'))
            ->latest('id')->paginate(min(100, $request->integer('per_page', 25)));

        $page->getCollection()->transform(fn ($b) => [
            'id' => $b->id,
            'phone' => $sensitive ? $b->phone : PhoneNumber::mask($b->phone),
            'reason' => $b->reason,
            'expires_at' => $b->expires_at?->toIso8601String(),
            'is_active' => $b->expires_at === null || $b->expires_at->isFuture(),
            'blocked_by' => $b->blocker?->name,
            'created_at' => $b->created_at?->toIso8601String(),
        ]);

        return ApiResponse::ok($page->items(), meta: ApiResponse::paginationMeta($page));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required_without:voter_id', 'nullable', 'string', 'max:20'],
            'voter_id' => ['nullable', 'integer', 'exists:voters,id'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);
        $phone = ! empty($data['voter_id'])
            ? Voter::query()->whereKey($data['voter_id'])->value('phone')
            : PhoneNumber::normalize($data['phone']);
        if (! $phone) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid mobile number.']);
        }

        $block = BlockedPhoneNumber::query()->updateOrCreate(['phone' => $phone], [
            'reason' => $data['reason'],
            'expires_at' => $data['expires_at'] ?? null,
            'blocked_by' => $request->user()->id,
        ]);
        $this->audit->log('phone.blocked', $block, new: ['phone' => PhoneNumber::mask($phone), 'reason' => $data['reason'], 'expires_at' => $data['expires_at'] ?? null]);

        return ApiResponse::created(['id' => $block->id], 'Phone number blocked. Existing votes are unchanged; invalidate them separately if required.');
    }

    public function destroy(BlockedPhoneNumber $blockedPhone): JsonResponse
    {
        $this->audit->log('phone.unblocked', $blockedPhone, ['phone' => PhoneNumber::mask($blockedPhone->phone), 'reason' => $blockedPhone->reason]);
        $blockedPhone->delete();

        return ApiResponse::ok(null, 'Phone number unblocked.');
    }
}
