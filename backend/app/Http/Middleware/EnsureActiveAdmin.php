<?php

namespace App\Http\Middleware;

use App\Models\AdminUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Rejects tokens of deactivated admins and tokens that are only valid for the 2FA challenge. */
class EnsureActiveAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof AdminUser || ! $user->is_active) {
            $user?->currentAccessToken()?->delete();

            return response()->json(['success' => false, 'message' => 'Your account is inactive.', 'code' => 'account_inactive'], 401);
        }
        if (! $user->tokenCan('admin:full')) {
            return response()->json(['success' => false, 'message' => 'Two-factor verification required.', 'code' => 'two_factor_required'], 401);
        }

        return $next($request);
    }
}
