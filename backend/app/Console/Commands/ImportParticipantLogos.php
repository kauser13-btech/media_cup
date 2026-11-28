<?php

namespace App\Console\Commands;

use App\Models\Competition;
use App\Models\Participant;
use App\Services\Audit\AuditLogger;
use App\Services\Leaderboard\LeaderboardService;
use App\Support\MediaStorage;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;

/**
 * Attaches the official team logos (database/seeders/assets/participant-logos/<slug>.webp,
 * collected from the ABG Media Cup 2026 teams page and normalised to ≤512px WebP)
 * to participants by slug. Existing logos are kept unless --force is given, so logos
 * uploaded by administrators are never overwritten by accident.
 */
class ImportParticipantLogos extends Command
{
    protected $signature = 'participants:import-logos
        {--path= : Directory containing <participant-slug>.(webp|png|jpg) files}
        {--force : Replace logos that are already set}
        {--dry-run : Only report what would change}';

    protected $description = 'Import participant logos from a directory of <slug>.<ext> files';

    public function handle(AuditLogger $audit, LeaderboardService $leaderboard): int
    {
        $dir = $this->option('path') ?: database_path('seeders/assets/participant-logos');
        if (! is_dir($dir)) {
            $this->error("Directory not found: {$dir}");

            return self::FAILURE;
        }

        $files = collect(glob($dir.'/*.{webp,png,jpg,jpeg}', GLOB_BRACE))
            ->keyBy(fn ($f) => pathinfo($f, PATHINFO_FILENAME));

        $imported = $skipped = 0;
        $missing = [];
        foreach (Participant::withTrashed()->orderBy('display_order')->get() as $participant) {
            $file = $files->pull($participant->slug);
            if (! $file) {
                $missing[] = $participant->slug;

                continue;
            }
            if ($participant->logo_path && ! $this->option('force')) {
                $skipped++;

                continue;
            }
            if (! @getimagesize($file)) {
                $this->warn("Not a valid image, skipped: {$file}");

                continue;
            }
            if ($this->option('dry-run')) {
                $this->line("would import  {$participant->slug}");
                $imported++;

                continue;
            }

            $old = $participant->logo_path;
            $path = MediaStorage::store(new UploadedFile($file, basename($file), null, null, true), 'participants');
            $participant->forceFill(['logo_path' => $path])->save();
            if ($old && $old !== $path) {
                MediaStorage::delete($old);
            }
            $audit->log('participant.logo_imported', $participant, ['logo_path' => $old], ['logo_path' => $path, 'source' => basename($file)]);
            $imported++;
        }

        if ($imported && ! $this->option('dry-run')) {
            Competition::query()->each(fn (Competition $c) => $leaderboard->invalidate($c));   // cached entries carry logo URLs
        }

        $this->info(($this->option('dry-run') ? 'Would import' : 'Imported')." {$imported} logo(s); {$skipped} kept (already set, use --force to replace).");
        if ($missing) {
            $this->warn('No logo file for: '.implode(', ', $missing));
        }
        if ($files->isNotEmpty()) {
            $this->warn('Files without a matching participant: '.$files->keys()->implode(', '));
        }

        return self::SUCCESS;
    }
}
