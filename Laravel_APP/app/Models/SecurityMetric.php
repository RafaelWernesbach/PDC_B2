<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'metric_type',
    'metric_key',
    'metric_value',
    'period_start',
    'period_end',
    'created_at',
    'metadata',
])]
class SecurityMetric extends Model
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
            'metric_value' => 'decimal:4',
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
