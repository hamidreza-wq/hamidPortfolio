<?php

namespace App\Services;

use App\Models\MediaAsset;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class MediaLibrary
{
    public function options(): Collection
    {
        return MediaAsset::orderBy('label')->get();
    }

    public function selectionRules(): array
    {
        return ['nullable', 'integer', 'exists:media_assets,id', function ($attribute, $value, $fail) {
            $asset = MediaAsset::find($value);
            if ($asset && ! Storage::disk($asset->disk)->exists($asset->path)) {
                $fail('The selected library image is missing from storage. Restore the file or choose another image.');
            }
        }];
    }

    public function publicPayload(?int $id): ?array
    {
        $asset = $id ? MediaAsset::find($id) : null;
        if (! $asset || ! Storage::disk($asset->disk)->exists($asset->path)) {
            return null;
        }

        return ['id' => $asset->id, 'url' => $asset->publicUrl(), 'alt' => $asset->alt_text ?? '',
            'width' => $asset->width, 'height' => $asset->height,
            // A smaller WebP copy for browsers (social previews keep the original format).
            'webp' => $this->canConvert($asset) ? $asset->publicUrl().'&format=webp' : null];
    }

    public function canConvert(MediaAsset $asset): bool
    {
        return in_array($asset->mime_type, ['image/png', 'image/jpeg'], true) && function_exists('imagewebp')
            && $asset->width && $asset->height && $asset->width * $asset->height <= 16_000_000;
    }

    /**
     * Path of a WebP copy of the image, made on first request and kept beside it.
     * Null when the copy would not be smaller (or the server cannot make one).
     */
    public function webpPath(MediaAsset $asset): ?string
    {
        if (! $this->canConvert($asset)) {
            return null;
        }
        $disk = Storage::disk($asset->disk);
        $path = $asset->derivedDirectory().'/'.$asset->version().'.webp';
        $skip = $path.'.skip';
        if ($disk->exists($path)) {
            return $path;
        }
        if ($disk->exists($skip)) {
            return null;
        }
        $image = @imagecreatefromstring((string) $disk->get($asset->path));
        if ($image === false) {
            return null;
        }
        try {
            if (! imageistruecolor($image)) {
                imagepalettetotruecolor($image);
            }
            imagealphablending($image, false);
            imagesavealpha($image, true);
            ob_start();
            $written = imagewebp($image, null, 82);
            $bytes = (string) ob_get_clean();
        } finally {
            imagedestroy($image);
        }
        if (! $written || $bytes === '' || strlen($bytes) >= (int) ($asset->size_bytes * 0.95)) {
            $disk->put($skip, '');

            return null;
        }
        $disk->put($path, $bytes);

        return $path;
    }
}
