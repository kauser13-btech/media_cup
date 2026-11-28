<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

class RolesAndPermissionsSeeder extends Seeder
{
    /** name => [group, description] */
    public const PERMISSIONS = [
        'dashboard.view' => ['dashboard', 'View the admin dashboard'],
        'leaderboard.view' => ['leaderboard', 'View the admin leaderboard'],
        'participants.view' => ['participants', 'View participants'],
        'participants.manage' => ['participants', 'Create and edit participants, upload logos'],
        'participants.delete' => ['participants', 'Archive participants'],
        'voting.control' => ['voting', 'Control global and participant voting switches and schedule'],
        'voters.view' => ['voters', 'View voters (masked contact details)'],
        'voters.view_sensitive' => ['voters', 'View full voter phone numbers and email addresses'],
        'voters.block' => ['voters', 'Block and unblock phone numbers'],
        'voters.export' => ['voters', 'Export voter records'],
        'votes.view' => ['votes', 'View votes and vote audit history'],
        'votes.invalidate' => ['votes', 'Invalidate fraudulent votes'],
        'security.view' => ['security', 'View suspicious activity'],
        'reports.view' => ['reports', 'View analytics and reports'],
        'reports.export' => ['reports', 'Export reports (CSV / Excel)'],
        'settings.view' => ['settings', 'View competition settings'],
        'settings.manage' => ['settings', 'Change competition settings'],
        'admins.manage' => ['admins', 'Manage admin users and roles'],
        'audit.view' => ['audit', 'View admin audit logs'],
    ];

    public const ROLES = [
        Role::SUPER_ADMIN => ['Super Admin', 'Full access to every feature.', ['*']],
        Role::ADMIN => ['Admin', 'Manages participants, voters, votes, settings and reports.', [
            'dashboard.view', 'leaderboard.view', 'participants.view', 'participants.manage', 'participants.delete',
            'voting.control', 'voters.view', 'voters.view_sensitive', 'voters.block', 'voters.export',
            'votes.view', 'votes.invalidate', 'security.view', 'reports.view', 'reports.export',
            'settings.view', 'settings.manage', 'audit.view',
        ]],
        Role::MODERATOR => ['Moderator', 'Investigates voters, votes and suspicious activity; may invalidate votes.', [
            'dashboard.view', 'leaderboard.view', 'participants.view', 'voters.view', 'voters.view_sensitive',
            'voters.block', 'votes.view', 'votes.invalidate', 'security.view',
        ]],
        Role::ANALYST => ['Analyst', 'Read-only access to dashboard, leaderboard and reports.', [
            'dashboard.view', 'leaderboard.view', 'participants.view', 'reports.view', 'reports.export',
        ]],
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $name => [$group, $description]) {
            Permission::query()->updateOrCreate(['name' => $name], ['group' => $group, 'description' => $description]);
        }
        $all = Permission::query()->pluck('id', 'name');

        foreach (self::ROLES as $name => [$display, $description, $perms]) {
            $role = Role::query()->updateOrCreate(
                ['name' => $name],
                ['display_name' => $display, 'description' => $description, 'is_system' => true]
            );
            // Only set defaults on first seed so admin customisations survive re-seeding.
            if ($role->wasRecentlyCreated || $name === Role::SUPER_ADMIN) {
                $ids = $perms === ['*'] ? $all->values() : $all->only($perms)->values();
                $role->permissions()->sync($ids);
            }
            Cache::forget("rbac:role:{$role->id}:permissions");
        }
    }
}
