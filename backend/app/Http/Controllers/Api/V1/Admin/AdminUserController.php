<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminUserRequest;
use App\Http\Resources\AdminUserResource;
use App\Models\AdminUser;
use App\Models\Role;
use App\Services\Audit\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminUserController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $page = AdminUser::query()->with('role')
            ->when($request->input('search'), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")))
            ->when($request->input('role_id'), fn ($q, $r) => $q->where('role_id', $r))
            ->orderBy('name')->paginate(min(100, $request->integer('per_page', 25)));

        return ApiResponse::ok(AdminUserResource::collection($page));
    }

    public function store(AdminUserRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->guardSuperAdminRole($request, $data['role_id']);
        $admin = AdminUser::query()->create($data + ['is_active' => true]);
        $this->audit->log('admin_user.created', $admin, new: $admin->only(['name', 'email', 'role_id', 'is_active']));

        return ApiResponse::created(new AdminUserResource($admin->load('role')), 'Admin user created.');
    }

    public function update(AdminUserRequest $request, AdminUser $adminUser): JsonResponse
    {
        $data = $request->validated();
        if (isset($data['role_id'])) {
            $this->guardSuperAdminRole($request, $data['role_id']);
        }
        if ($request->user()->is($adminUser) && (isset($data['role_id']) || (array_key_exists('is_active', $data) && ! $data['is_active']))) {
            return response()->json(['success' => false, 'message' => 'You cannot change your own role or deactivate yourself.', 'code' => 'self_modification'], 422);
        }
        $this->guardLastSuperAdmin($adminUser, $data);

        $original = $adminUser->getAttributes();
        $adminUser->fill($data)->save();
        if (isset($data['password']) || (array_key_exists('is_active', $data) && ! $data['is_active'])) {
            $adminUser->tokens()->delete();
        }
        $this->audit->logChanges('admin_user.updated', $adminUser, $original);

        return ApiResponse::ok(new AdminUserResource($adminUser->load('role')), 'Admin user updated.');
    }

    public function destroy(Request $request, AdminUser $adminUser): JsonResponse
    {
        if ($request->user()->is($adminUser)) {
            return response()->json(['success' => false, 'message' => 'You cannot delete your own account.', 'code' => 'self_modification'], 422);
        }
        $this->guardLastSuperAdmin($adminUser, ['is_active' => false]);
        $adminUser->tokens()->delete();
        $adminUser->delete();
        $this->audit->log('admin_user.deleted', $adminUser, $adminUser->only(['name', 'email', 'role_id']));

        return ApiResponse::ok(null, 'Admin user removed.');
    }

    /** Only a Super Admin may grant the Super Admin role. */
    private function guardSuperAdminRole(Request $request, int $roleId): void
    {
        $isSuperRole = Role::query()->whereKey($roleId)->value('name') === Role::SUPER_ADMIN;
        abort_if($isSuperRole && $request->user()->role?->name !== Role::SUPER_ADMIN, 403, 'Only a Super Admin can assign the Super Admin role.');
    }

    private function guardLastSuperAdmin(AdminUser $admin, array $data): void
    {
        $superRoleId = Role::query()->where('name', Role::SUPER_ADMIN)->value('id');
        if ($admin->role_id !== $superRoleId) {
            return;
        }
        $demoting = (isset($data['role_id']) && (int) $data['role_id'] !== $superRoleId) || (array_key_exists('is_active', $data) && ! $data['is_active']);
        $others = AdminUser::query()->where('role_id', $superRoleId)->where('is_active', true)->whereKeyNot($admin->id)->count();
        abort_if($demoting && $others === 0, 422, 'At least one active Super Admin must remain.');
    }
}
