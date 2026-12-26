<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

class ProcessProductPhoto implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public string $path) {}

    public function handle(): void
    {
        if (! extension_loaded('gd')) {
            return;
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($this->path)) {
            return;
        }

        $fullPath = $disk->path($this->path);
        $info = @getimagesize($fullPath);

        if ($info === false) {
            return;
        }

        [$width, $height, $type] = $info;
        $maxWidth = 1200;

        if ($width <= $maxWidth) {
            return;
        }

        $source = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($fullPath),
            IMAGETYPE_PNG => @imagecreatefrompng($fullPath),
            IMAGETYPE_WEBP => @imagecreatefromwebp($fullPath),
            default => false,
        };

        if ($source === false) {
            return;
        }

        $newWidth = $maxWidth;
        $newHeight = (int) round(($height * $maxWidth) / $width);
        $resized = imagecreatetruecolor($newWidth, $newHeight);

        if ($type === IMAGETYPE_PNG || $type === IMAGETYPE_WEBP) {
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
        }

        imagecopyresampled($resized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        match ($type) {
            IMAGETYPE_JPEG => imagejpeg($resized, $fullPath, 82),
            IMAGETYPE_PNG => imagepng($resized, $fullPath, 6),
            IMAGETYPE_WEBP => imagewebp($resized, $fullPath, 82),
            default => null,
        };
    }
}
