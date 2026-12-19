<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class NotificationPreference extends Model
{
    /** Notice categories, in the order they are shown. */
    public const CATEGORIES = [
        'security' => 'Security: sign-ins, passwords, two-factor, users, backups taken, email settings, advisories',
        'health' => 'Site health: website errors, failed tasks, storage, certificate, scheduler',
        'backups' => 'Backups that fail',
        'updates' => 'Website updated, software, dependency and deployment updates',
        'messages' => 'New contact messages and testimonials',
        'seo' => 'SEO problems and broken pages',
        'github' => 'GitHub repositories to review',
    ];

    protected $fillable = ['user_id', 'categories', 'digest_frequency', 'last_sent_at', 'instant_alerts', 'daily_report', 'weekly_updates'];

    protected $attributes = [
        'categories' => '["security","health","backups","updates","messages","seo","github"]',
        'digest_frequency' => 'never',
        // Every alert is emailed unless the administrator turns it off (0.8.0).
        'instant_alerts' => true,
        'daily_report' => true,
        'weekly_updates' => true,
    ];

    protected function casts(): array
    {
        return ['categories' => 'array', 'last_sent_at' => 'datetime', 'instant_alerts' => 'boolean', 'daily_report' => 'boolean', 'weekly_updates' => 'boolean'];
    }

    public static function forUser(int $userId): self
    {
        return static::firstOrNew(['user_id' => $userId]);
    }

    /**
     * Administrators with their preferences (the defaults when they never saved any).
     *
     * @return Collection<int, array{user: User, preference: self}>
     */
    public static function administrators(): Collection
    {
        $saved = static::query()->get()->keyBy('user_id');

        return User::query()->where('is_admin', true)->whereNotNull('email')->orderBy('id')->get()
            ->map(fn (User $user) => ['user' => $user, 'preference' => $saved[$user->id] ?? new static(['user_id' => $user->id])]);
    }
}
