<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * A blog post at /blog/{slug}. published_at is the date readers see; a
 * published post with a future published_at is scheduled.
 */
class Post extends Model
{
    use SoftDeletes;

    public const STATUSES = ['draft' => 'Draft', 'published' => 'Published'];

    public const MAX_TAGS = 8;

    protected $fillable = [
        'title', 'slug', 'summary', 'body', 'tags', 'status', 'published_at', 'seo_title', 'seo_description',
        'media_asset_id', 'noindex', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'noindex' => 'boolean', 'media_asset_id' => 'integer', 'tags' => 'array'];
    }

    /** Visible to visitors: published, and the publish date has passed. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('status', 'published')->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function scopeScheduled(Builder $query): Builder
    {
        return $query->where('status', 'published')->where('published_at', '>', now());
    }

    public function isLive(): bool
    {
        return ! $this->trashed() && $this->status === 'published' && $this->published_at && $this->published_at->lte(now());
    }

    public function isScheduled(): bool
    {
        return $this->status === 'published' && $this->published_at && $this->published_at->isFuture();
    }

    public function stateLabel(): string
    {
        return match (true) {
            $this->trashed() => 'In the trash',
            $this->isScheduled() => 'Scheduled for '.$this->published_at->format('j M Y, H:i').' UTC',
            $this->status === 'published' => 'Published',
            default => 'Draft',
        };
    }

    public function url(): string
    {
        return url('/blog/'.$this->slug);
    }

    /** @return list<string> */
    public function tagList(): array
    {
        return array_values(array_filter($this->tags ?? [], 'is_string'));
    }

    /** Turns "Laravel, PHP , laravel" into ["Laravel", "PHP"]. */
    public static function parseTags(?string $input): array
    {
        $tags = [];
        foreach (explode(',', (string) $input) as $tag) {
            $tag = trim(preg_replace('/\s+/', ' ', $tag));
            if ($tag !== '' && ! isset($tags[self::tagSlug($tag)])) {
                $tags[self::tagSlug($tag)] = $tag;
            }
        }

        return array_values($tags);
    }

    public static function tagSlug(string $tag): string
    {
        return Str::slug($tag);
    }

    /** Roughly how long the post takes to read, at 220 words a minute. */
    public function readingMinutes(): int
    {
        return max(1, (int) ceil(str_word_count(strip_tags((string) $this->body)) / 220));
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
