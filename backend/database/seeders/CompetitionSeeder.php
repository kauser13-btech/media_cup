<?php

namespace Database\Seeders;

use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionParticipant;
use App\Models\CompetitionSetting;
use App\Models\Participant;
use Illuminate\Database\Seeder;

class CompetitionSeeder extends Seeder
{
    /** Participants highlighted on the homepage by default (editable in the admin panel). */
    private const FEATURED = ['ntv', 'channel-i', 'jamuna-tv', 'somoy-tv', 'samakal', 'jugantor', 'dhaka-post', 'radio-capital'];

    public function run(): void
    {
        $competition = Competition::withTrashed()->firstOrCreate(
            ['slug' => 'abg-media-cup'],
            [
                'name' => 'ABG MEDIA CUP',
                'tagline' => 'One Vote. One Voice. One Champion.',
                'description' => 'A national media competition where audiences vote for their preferred media organizations — television channels, newspapers, online news portals and radio stations across Bangladesh.',
                'status' => CompetitionStatus::Active,
                'voting_enabled' => true,
                'is_default' => true,
                'starts_at' => now()->startOfDay(),
                'ends_at' => now()->addDays(30)->endOfDay(),
            ]
        );

        // Current launch configuration (changeable in Admin → Settings):
        // SMS OTP is disabled for now and the built-in number CAPTCHA protects the form instead;
        // email is optional.
        foreach (['otp_required' => false, 'number_captcha_enabled' => true, 'email_required' => false] as $key => $value) {
            CompetitionSetting::query()->firstOrCreate(['competition_id' => $competition->id, 'key' => $key], ['value' => $value]);
        }

        Participant::query()->orderBy('display_order')->get()->each(function (Participant $p) use ($competition) {
            CompetitionParticipant::query()->firstOrCreate(
                ['competition_id' => $competition->id, 'participant_id' => $p->id],
                [
                    'voting_enabled' => true,
                    'is_featured' => in_array($p->slug, self::FEATURED, true),
                    'display_order' => $p->display_order,
                ]
            );
        });
    }
}
