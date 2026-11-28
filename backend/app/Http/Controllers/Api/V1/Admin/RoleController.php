<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Audit\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class RoleController extends Controller
{
    public function index(): JsonResponse
    {
        $roles = Role::query()->with('permissions:id,name')->withCount('adminUsers')->orderBy('id')->get()
            ->map(fn (Role $r) => [
                'id' => $r->id, 'name' => $r->name, 'display_name' => $r->display_name, 'description' => $r->description,
                'is_system' => $r->is_system, 'admin_users_count' => $r->admin_users_count,
                'permissions' => $r->permissions->pluck('name'),
            ]);

        return ApiResponse::ok([
            'roles' => $roles,
            'permissions' => Permission::query()->orderBy('group')->orderBy('name')->get(['id', 'name', 'group', 'description']),
        ]);
    }

    /** PUT /admin/roles/{role}  { permissions: [names] } — Super Admin role is immutable. */
    public function update(Request $request, Role $role, AuditLogger $audit): JsonResponse
    {
        abort_if($role->name === Role::SUPER_ADMIN, 422, 'The Super Admin role always has every permission.');
        $data = $request->validate(['permissions' => ['present', 'array'], 'permissions.*' => ['string', 'exists:permissions,name']]);

        $old = $role->permissions()->pluck('name')->sort()->values()->all();
        $role->permissions()->sync(Permission::query()->whereIn('name', $data['permissions'])->pluck('id'));
        Cache::forget("rbac:role:{$role->id}:permissions");
        $audit->log('role.permissions_updated', $role, ['permissions' => $old], ['permissions' => collect($data['permissions'])->sort()->values()->all()]);

        return ApiResponse::ok(null, 'Role permissions updated.');
    }
}
