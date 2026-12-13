<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SeoOverride extends Model
{
    protected $fillable = ['path', 'title', 'description', 'og_title', 'og_description', 'og_image_media_id', 'canonical_url', 'noindex'];

    protected function casts(): array
    {
        return ['noindex' => 'boolean', 'og_image_media_id' => 'integer'];
    }

    /** True when nothing is set, so the row can be removed. */
    public function isEmpty(): bool
    {
        return ! $this->noindex && collect(['title', 'description', 'og_title', 'og_description', 'og_image_media_id', 'canonical_url'])
            ->every(fn ($field) => blank($this->{$field}));
    }

    /** One lookup per request: overrides are few and every public page asks. */
    public static function forPath(string $path): ?self
    {
        static $cache = [];
        if (app()->runningUnitTests()) {
            $cache = [];
        }

        if (! array_key_exists($path, $cache)) {
            $cache[$path] = self::query()->where('path', $path)->first();
        }

        return $cache[$path];
    }
}
