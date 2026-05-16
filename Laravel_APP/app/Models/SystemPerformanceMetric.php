<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'host_name',
    'cpu_usage_percent',
    'memory_usage_percent',
    'memory_used_bytes',
    'memory_total_bytes',
    'swap_usage_percent',
    'disk_usage_percent',
    'disk_used_bytes',
    'disk_total_bytes',
    'load_avg_1m',
    'load_avg_5m',
    'load_avg_15m',
    'disk_read_bytes_per_sec',
    'disk_write_bytes_per_sec',
    'network_sent_bytes_per_sec',
    'network_received_bytes_per_sec',
    'process_count',
    'cpu_logical_cores',
    'cpu_physical_cores',
    'booted_at',
    'metadata',
    'collected_at',
    'created_at',
])]
class SystemPerformanceMetric extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cpu_usage_percent' => 'decimal:2',
            'memory_usage_percent' => 'decimal:2',
            'swap_usage_percent' => 'decimal:2',
            'disk_usage_percent' => 'decimal:2',
            'load_avg_1m' => 'decimal:2',
            'load_avg_5m' => 'decimal:2',
            'load_avg_15m' => 'decimal:2',
            'metadata' => 'array',
            'booted_at' => 'datetime',
            'collected_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
