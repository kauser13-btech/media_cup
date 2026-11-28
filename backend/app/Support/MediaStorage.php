<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Stores competition media on the configured disk (local "public" or S3-compatible object storage). */
final class MediaStorage
{
    public static function store(UploadedFile $file, string $directory): string
    {
        return Storage::disk(config('filesystems.media_disk'))->putFile($directory, $file, 'public');
    }

    public static function delete(?string $path): void
    {
        if ($path) {
            Storage::disk(config('filesystems.media_disk'))->delete($path);
        }
    }
}
