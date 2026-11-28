<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AdminAuditLog;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $v = $request->validate([
            'action' => ['nullable', 'string', 'max:100'],
            'admin_user_id' => ['nullable', 'integer'],
            'subject_type' => ['nullable', 'string', 'max:100'],
            'subject_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $tz = config('voting.display_timezone');

        $page = AdminAuditLog::query()->with('admin:id,name,email')
            ->when($v['action'] ?? null, fn ($q, $a) => $q->where('action', 'like', addcslashes($a, '%_\\').'%'))
            ->when($v['admin_user_id'] ?? null, fn ($q, $id) => $q->where('admin_user_id', $id))
            ->when($v['subject_type'] ?? null, fn ($q, $t) => $q->where('subject_type', $t))
            ->when($v['subject_id'] ?? null, fn ($q, $id) => $q->where('subject_id', $id))
            ->when($v['from'] ?? null, fn ($q, $f) => $q->where('created_at', '>=', Carbon::parse($f, $tz)->startOfDay()->utc()))
            ->when($v['to'] ?? null, fn ($q, $t) => $q->where('created_at', '<=', Carbon::parse($t, $tz)->endOfDay()->utc()))
            ->latest('id')->paginate($v['per_page'] ?? 50)->withQueryString();

        return ApiResponse::ok(AuditLogResource::collection($page));
    }
}
