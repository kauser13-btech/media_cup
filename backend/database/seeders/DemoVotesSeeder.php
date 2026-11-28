<?php

namespace Database\Seeders;

use App\Enums\VoteStatus;
use App\Models\Competition;
use App\Models\CompetitionParticipant;
use App\Models\Vote;
use App\Models\Voter;
use App\Services\Leaderboard\LeaderboardService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * DEVELOPMENT ONLY — generates realistic sample voters and votes so dashboards
 * and the leaderboard can be evaluated locally.
 *   php artisan db:seed --class=DemoVotesSeeder
 */
class DemoVotesSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoVotesSeeder must never run in production.');
        }

        $competition = Competition::default();
        $entries = CompetitionParticipant::query()->where('competition_id', $competition->id)->get();
        $weights = $entries->mapWithKeys(fn ($e) => [$e->participant_id => random_int(1, 30)]);
        $pool = [];
        foreach ($weights as $pid => $w) {
            $pool = array_merge($pool, array_fill(0, $w, $pid));
        }

        $first = ['Rahim', 'Karim', 'Fatema', 'Ayesha', 'Tanvir', 'Nusrat', 'Sabbir', 'Mitu', 'Arif', 'Sadia', 'Imran', 'Farhana'];
        $last = ['Ahmed', 'Hossain', 'Rahman', 'Islam', 'Akter', 'Chowdhury', 'Khan', 'Sarker', 'Uddin', 'Begum'];

        DB::transaction(function () use ($competition, $pool, $first, $last) {
            for ($i = 0; $i < 600; $i++) {
                $phone = '+88017'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
                if (Voter::query()->where('phone', $phone)->exists()) {
                    continue;
                }
                $at = now()->subMinutes(random_int(0, 60 * 24 * 10));
                $name = $first[array_rand($first)].' '.$last[array_rand($last)];
                $voter = Voter::query()->create([
                    'phone' => $phone, 'name' => $name,
                    'email' => Str::slug($name, '.').random_int(1, 999).'@example.com',
                    'phone_verified_at' => $at, 'registration_ip' => '103.'.random_int(1, 254).'.'.random_int(1, 254).'.'.random_int(1, 254),
                ]);
                $invalid = random_int(1, 100) <= 2;
                Vote::query()->create([
                    'uuid' => (string) Str::uuid(),
                    'competition_id' => $competition->id,
                    'participant_id' => $pool[array_rand($pool)],
                    'voter_id' => $voter->id,
                    'scope_key' => 0,
                    'status' => $invalid ? VoteStatus::Invalidated : VoteStatus::Valid,
                    'invalidated_at' => $invalid ? $at->copy()->addHour() : null,
                    'invalidation_reason' => $invalid ? 'Demo: suspicious pattern' : null,
                    'ip_address' => $voter->registration_ip,
                    'user_agent' => 'Mozilla/5.0 (Linux; Android 14) DemoSeeder',
                    'voted_at' => $at,
                    'created_at' => $at,
                    'updated_at' => $at,
                ]);
            }
        });

        $fixed = app(LeaderboardService::class)->recount($competition);
        $this->command?->info("Demo votes generated; {$fixed} counters reconciled.");
    }
}
