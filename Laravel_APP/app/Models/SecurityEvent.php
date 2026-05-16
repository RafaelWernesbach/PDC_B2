<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'event_type',
    'user_id',
    'ip',
    'endpoint',
    'method',
    'status_code',
    'user_agent',
    'metadata',
    'status',
    'created_at',
    'processed_at',
])]
class SecurityEvent extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_PROCESSED = 'processed';

    public const STATUS_FAILED = 'failed';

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
            'processed_at' => 'datetime',
            'status_code' => 'integer',
        ];
    }

    /**
     * Get the user associated with the event.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
