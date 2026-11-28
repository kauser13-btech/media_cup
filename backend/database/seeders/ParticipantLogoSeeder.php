<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

/** Attaches the official team logos to participants that don't have one yet. */
class ParticipantLogoSeeder extends Seeder
{
    public function run(): void
    {
        Artisan::call('participants:import-logos');
        $this->command?->line(trim(Artisan::output()));
    }
}
