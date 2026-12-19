<?php

namespace App\Models;

use App\Services\Alerts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    protected $fillable = [
        'user_id', 'action', 'subject_type', 'subject_id', 'ip_address', 'details',
    ];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    protected static function booted(): void
    {
        // Rare, sensitive actions (passwords, two-factor, users, backups, personal data) are emailed.
        static::created(function (AuditLog $entry): void {
            try {
                app(Alerts::class)->activityRecorded($entry);
            } catch (\Throwable) {
                // Alerting must never block the action being recorded.
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
