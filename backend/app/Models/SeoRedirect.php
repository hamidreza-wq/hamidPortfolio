<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SeoRedirect extends Model
{
    public const STATUS_CODES = [301 => 'Permanent (301)', 302 => 'Temporary (302)', 410 => 'Gone (410)'];

    protected $fillable = ['from_path', 'to_path', 'status_code', 'note'];

    protected function casts(): array
    {
        return ['status_code' => 'integer', 'hits' => 'integer', 'last_hit_at' => 'datetime'];
    }
}
