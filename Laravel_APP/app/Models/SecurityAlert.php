<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'alert_type',
    'severity',
    'user_id',
    'ip',
    'message',
    'metadata',
])]
class SecurityAlert extends Model
{
    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Get the user associated with the alert.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
