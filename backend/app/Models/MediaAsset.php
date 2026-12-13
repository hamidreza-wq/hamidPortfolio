<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class MediaAsset extends Model
{
    protected $fillable = [
        'label', 'original_name', 'disk', 'path', 'mime_type', 'size_bytes',
        'width', 'height', 'alt_text', 'uploaded_by', 'reencoded',
    ];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'width' => 'integer', 'height' => 'integer', 'reencoded' => 'boolean'];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    protected static function booted(): void
    {
        // Converted copies (WebP) belong to one version of the file; drop them with it.
        static::deleted(fn (MediaAsset $asset) => Storage::disk($asset->disk)->deleteDirectory($asset->derivedDirectory()));
        static::updated(function (MediaAsset $asset): void {
            if ($asset->wasChanged('path')) {
                Storage::disk($asset->getOriginal('disk') ?? $asset->disk)->deleteDirectory($asset->derivedDirectory());
            }
        });
    }

    /**
     * The address carries a short fingerprint of the stored file, so browsers and
     * the CDN can keep the image for a year and still see a replacement at once.
     */
    public function publicUrl(): string
    {
        return route('media.show', $this).'?v='.$this->version();
    }

    public function version(): string
    {
        return substr(hash('sha256', $this->path.'|'.$this->size_bytes), 0, 12);
    }

    public function derivedDirectory(): string
    {
        return 'derived/media-'.$this->id;
    }
}
