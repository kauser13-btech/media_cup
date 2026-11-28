<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Turns the number CAPTCHA off on the voting form for existing competitions.
 * It can be switched back on from Admin → Settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('competition_settings')->where('key', 'number_captcha_enabled')->pluck('competition_id');
        DB::table('competition_settings')->where('key', 'number_captcha_enabled')->update(['value' => json_encode(false)]);
        $ids->each(fn ($id) => Cache::forget("competition:{$id}:settings:v2"));
    }

    public function down(): void
    {
        // No-op: the previous per-competition value is not recorded.
    }
};
