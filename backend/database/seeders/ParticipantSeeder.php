<?php

namespace Database\Seeders;

use App\Models\Participant;
use App\Models\ParticipantCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Official ABG MEDIA CUP participant list. Official team logos are attached by
 * ParticipantLogoSeeder (participants:import-logos) and can be replaced in the admin panel.
 */
class ParticipantSeeder extends Seeder
{
    public const CATEGORIES = [
        'television' => ['Television', 'Television channels broadcasting in Bangladesh', 1],
        'newspaper' => ['Newspaper', 'National daily newspapers', 2],
        'online-media' => ['Online Media', 'Digital media and online news portals', 3],
        'radio' => ['Radio', 'Radio stations', 4],
    ];

    public const PARTICIPANTS = [
        'television' => [
            'DEEPTO TV', 'ATN BANGLA', 'DESH TV', 'NTV', 'CHANNEL I', 'MAASRANGA TV', 'GREEN TV', 'RTV',
            'NAGORIK TV', 'DBC NEWS', 'CHANNEL ONE', 'STAR NEWS', 'BANGLAVISION', 'BTV', 'ATN NEWS',
            'EKHON TV', 'ASIAN TV', 'JAMUNA TV', 'SOMOY TV', 'T SPORTS', 'NEWS24',
        ],
        'radio' => ['RADIO CAPITAL'],
        'newspaper' => [
            'DAILY KALBELA', 'DAILY TIMES OF BANGLADESH', 'DAILY AMADER SOMOY', 'AJKER PATRIKA', 'SAMAKAL',
            'JUGANTOR', 'PROTIDINER BANGLADESH', 'DHAKA TRIBUNE', 'DESH RUPANTOR', 'THE DAILY ITTEFAQ',
            'THE NEW NATION', 'KHOBORER KAGOJ', 'NAYA DIGANTA', 'DAILY KALERKANTHO', 'BANGLADESH PRATIDIN', 'DAILY SUN',
        ],
        'online-media' => [
            'CRICFRENZY.COM', 'BDCRICTIME', 'THE NEWS', 'TIMES TODAY', 'DHAKA POST', 'THE WAVE 24',
            'DHAKA JOURNAL', 'JAGONEWS24.COM', 'ASIA-POST', 'BANGLANEWS24.COM',
        ],
    ];

    private const DESCRIPTIONS = [
        'television' => 'a participating television channel',
        'radio' => 'a participating radio station',
        'newspaper' => 'a participating newspaper',
        'online-media' => 'a participating digital media and online news portal',
    ];

    public function run(): void
    {
        foreach (self::CATEGORIES as $slug => [$name, $description, $order]) {
            ParticipantCategory::query()->updateOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'description' => $description, 'display_order' => $order]
            );
        }
        $categories = ParticipantCategory::query()->pluck('id', 'slug');

        $order = 0;
        foreach (['television', 'radio', 'newspaper', 'online-media'] as $categorySlug) {
            foreach (self::PARTICIPANTS[$categorySlug] as $name) {
                $order++;
                Participant::withTrashed()->firstOrCreate(
                    ['slug' => Str::slug(str_replace('.', ' ', $name))],
                    [
                        'category_id' => $categories[$categorySlug],
                        'name' => $name,
                        'description' => "{$name} is ".self::DESCRIPTIONS[$categorySlug].' in ABG MEDIA CUP.',
                        'is_active' => true,
                        'display_order' => $order,
                    ]
                );
            }
        }
    }
}
