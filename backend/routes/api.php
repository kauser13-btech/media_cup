<?php

use App\Http\Controllers\Api\V1;
use App\Http\Controllers\Api\V1\Admin;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| ABG MEDIA CUP — REST API v1      (all routes prefixed with /api/v1)
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {

    // ---------------- Public ----------------
    Route::middleware('throttle:public-api')->group(function () {
        Route::get('competitions', [V1\CompetitionController::class, 'index']);
        Route::get('competitions/{competition:slug}', [V1\CompetitionController::class, 'show']);
        Route::get('competitions/{competition:slug}/participants', [V1\ParticipantController::class, 'index']);
        Route::get('competitions/{competition:slug}/leaderboard', [V1\LeaderboardController::class, 'show']);
        Route::get('participants/{slug}', [V1\ParticipantController::class, 'show']);
        Route::get('votes/status', [V1\VoteController::class, 'status']);
    });

    // ---------------- Voting ----------------
    Route::prefix('votes')->group(function () {
        Route::get('captcha', [V1\VoteController::class, 'captcha'])->middleware('throttle:captcha');
        Route::post('request-otp', [V1\VoteController::class, 'requestOtp'])->middleware('throttle:otp-request');
        Route::post('resend-otp', [V1\VoteController::class, 'resendOtp'])->middleware('throttle:otp-request');
        Route::post('verify-otp', [V1\VoteController::class, 'verifyOtp'])->middleware('throttle:otp-verify');
        Route::post('submit', [V1\VoteController::class, 'submit'])->middleware('throttle:vote-submit');
    });

    // ---------------- Admin ----------------
    Route::prefix('admin')->group(function () {
        Route::middleware('throttle:admin-login')->group(function () {
            Route::post('login', [Admin\AuthController::class, 'login']);
            Route::post('forgot-password', [Admin\AuthController::class, 'forgotPassword']);
            Route::post('reset-password', [Admin\AuthController::class, 'resetPassword']);
            Route::post('two-factor-challenge', [Admin\AuthController::class, 'twoFactorChallenge'])->middleware('auth:admin');
        });

        Route::middleware(['auth:admin', 'admin.active', 'throttle:admin-api'])->group(function () {
            Route::post('logout', [Admin\AuthController::class, 'logout']);
            Route::get('me', [Admin\AuthController::class, 'me']);
            Route::put('profile/password', [Admin\AuthController::class, 'changePassword']);
            Route::post('profile/two-factor', [Admin\AuthController::class, 'enableTwoFactor']);
            Route::post('profile/two-factor/confirm', [Admin\AuthController::class, 'confirmTwoFactor']);
            Route::delete('profile/two-factor', [Admin\AuthController::class, 'disableTwoFactor']);

            Route::get('dashboard', Admin\DashboardController::class)->middleware('permission:dashboard.view');

            // Participants
            Route::get('categories', [Admin\CategoryController::class, 'index'])->middleware('permission:participants.view');
            Route::post('categories', [Admin\CategoryController::class, 'store'])->middleware('permission:participants.manage');
            Route::put('categories/{category}', [Admin\CategoryController::class, 'update'])->middleware('permission:participants.manage');

            Route::get('participants', [Admin\ParticipantController::class, 'index'])->middleware('permission:participants.view');
            Route::post('participants', [Admin\ParticipantController::class, 'store'])->middleware('permission:participants.manage');
            Route::patch('participants/reorder', [Admin\ParticipantController::class, 'reorder'])->middleware('permission:participants.manage');
            Route::get('participants/{participant}', [Admin\ParticipantController::class, 'show'])->whereNumber('participant')->middleware('permission:participants.view');
            Route::put('participants/{participant}', [Admin\ParticipantController::class, 'update'])->whereNumber('participant')->middleware('permission:participants.manage');
            Route::delete('participants/{participant}', [Admin\ParticipantController::class, 'destroy'])->whereNumber('participant')->middleware('permission:participants.delete');
            Route::post('participants/{participant}/restore', [Admin\ParticipantController::class, 'restore'])->whereNumber('participant')->middleware('permission:participants.delete');
            Route::patch('participants/{participant}/voting-status', [Admin\ParticipantController::class, 'votingStatus'])->whereNumber('participant')->middleware('permission:voting.control');

            // Voters & blocklist
            Route::get('voters', [Admin\VoterController::class, 'index'])->middleware('permission:voters.view');
            Route::get('voters/export', [Admin\VoterController::class, 'export'])->middleware('permission:voters.export');
            Route::get('voters/{voter}', [Admin\VoterController::class, 'show'])->middleware('permission:voters.view');
            Route::get('blocked-phones', [Admin\BlockedPhoneController::class, 'index'])->middleware('permission:voters.view');
            Route::post('blocked-phones', [Admin\BlockedPhoneController::class, 'store'])->middleware('permission:voters.block');
            Route::delete('blocked-phones/{blockedPhone}', [Admin\BlockedPhoneController::class, 'destroy'])->middleware('permission:voters.block');

            // Votes
            Route::get('votes', [Admin\VoteController::class, 'index'])->middleware('permission:votes.view');
            Route::get('votes/{vote}', [Admin\VoteController::class, 'show'])->middleware('permission:votes.view');
            Route::patch('votes/{vote}/invalidate', [Admin\VoteController::class, 'invalidate'])->middleware('permission:votes.invalidate');

            // Leaderboard
            Route::get('leaderboard', [Admin\LeaderboardController::class, 'show'])->middleware('permission:leaderboard.view');
            Route::post('leaderboard/recount', [Admin\LeaderboardController::class, 'recount'])->middleware('permission:voting.control');
            Route::post('leaderboard/snapshot', [Admin\LeaderboardController::class, 'snapshot'])->middleware('permission:voting.control');

            // Settings & voting controls (fine-grained checks inside the controller)
            Route::get('settings', [Admin\SettingsController::class, 'show'])->middleware('permission:settings.view');
            Route::put('settings', [Admin\SettingsController::class, 'update'])->middleware('permission:settings.view');
            Route::patch('settings/voting', [Admin\SettingsController::class, 'votingControl'])->middleware('permission:voting.control');

            // Reports
            Route::middleware('permission:reports.view')->group(function () {
                Route::get('reports/overview', [Admin\ReportController::class, 'overview']);
                Route::get('reports/votes', [Admin\ReportController::class, 'votes']);
                Route::get('reports/participants', [Admin\ReportController::class, 'participants']);
            });
            Route::get('reports/suspicious', [Admin\ReportController::class, 'suspicious'])->middleware('permission:security.view');
            Route::get('reports/export', [Admin\ReportController::class, 'export'])->middleware('permission:reports.export');

            // Administration
            Route::middleware('permission:admins.manage')->group(function () {
                Route::get('admin-users', [Admin\AdminUserController::class, 'index']);
                Route::post('admin-users', [Admin\AdminUserController::class, 'store']);
                Route::put('admin-users/{adminUser}', [Admin\AdminUserController::class, 'update']);
                Route::delete('admin-users/{adminUser}', [Admin\AdminUserController::class, 'destroy']);
                Route::get('roles', [Admin\RoleController::class, 'index']);
                Route::put('roles/{role}', [Admin\RoleController::class, 'update']);
            });
            Route::get('audit-logs', [Admin\AuditLogController::class, 'index'])->middleware('permission:audit.view');
        });
    });
});
