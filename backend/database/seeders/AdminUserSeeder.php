<?php

namespace Database\Seeders;

use App\Models\AdminUser;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Creates the initial Super Admin from ADMIN_EMAIL / ADMIN_PASSWORD.
 * If no password is configured a random one is generated and printed once.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_EMAIL', 'superadmin@abgmediacup.local');
        if (AdminUser::withTrashed()->where('email', $email)->exists()) {
            return;
        }

        $password = env('ADMIN_PASSWORD') ?: Str::password(16);
        AdminUser::query()->create([
            'role_id' => Role::query()->where('name', Role::SUPER_ADMIN)->value('id'),
            'name' => env('ADMIN_NAME', 'Super Admin'),
            'email' => $email,
            'password' => $password,
            'is_active' => true,
        ]);

        if (! env('ADMIN_PASSWORD')) {
            $this->command?->warn("Super Admin created: {$email} / {$password}  (change this password after first login)");
        } else {
            $this->command?->info("Super Admin created: {$email}");
        }
    }
}
