<?php

namespace App\Services;

use App\Models\SystemPerformanceMetric;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class SystemPerformanceMonitoringService
{
    public const HISTORY_POINTS = 60;

    public const STALE_AFTER_SECONDS = 6;

    public function getLatestMetric(): ?SystemPerformanceMetric
    {
        return SystemPerformanceMetric::query()
            ->latest('collected_at')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function getOverview(): array
    {
        $latest = $this->getLatestMetric();
        $history = $this->getRecentMetrics(20);

        if (! $latest) {
            return [
                'has_data' => false,
                'host_name' => null,
                'cpu_usage_percent' => 0.0,
                'memory_usage_percent' => 0.0,
                'disk_usage_percent' => 0.0,
                'cpu_label' => 'Sem amostras',
                'memory_label' => 'Sem amostras',
                'disk_label' => 'Sem amostras',
                'network_label' => 'Sem amostras',
                'collector_status' => 'Offline',
                'collector_details' => 'Execute o coletor Python para comecar a preencher o dashboard.',
                'cpu_details' => '-',
                'memory_details' => '-',
                'disk_details' => '-',
                'network_details' => '-',
                'collector_chart' => [],
                'cpu_chart' => [],
                'memory_chart' => [],
                'disk_chart' => [],
                'network_chart' => [],
            ];
        }

        $ageSeconds = now()->diffInSeconds($latest->collected_at);
        $isStale = $ageSeconds > self::STALE_AFTER_SECONDS;

        return [
            'has_data' => true,
            'host_name' => $latest->host_name,
            'cpu_usage_percent' => (float) $latest->cpu_usage_percent,
            'memory_usage_percent' => (float) $latest->memory_usage_percent,
            'disk_usage_percent' => (float) $latest->disk_usage_percent,
            'cpu_label' => $this->formatPercent($latest->cpu_usage_percent),
            'memory_label' => $this->formatPercent($latest->memory_usage_percent),
            'disk_label' => $this->formatPercent($latest->disk_usage_percent),
            'network_label' => 'RX ' . $this->formatThroughput($latest->network_received_bytes_per_sec)
                . ' | TX ' . $this->formatThroughput($latest->network_sent_bytes_per_sec),
            'collector_status' => $isStale ? 'Atrasado' : 'Online',
            'collector_details' => 'Ultima amostra em '
                . $latest->collected_at?->format('d/m/Y H:i:s')
                . ' (' . $this->formatAge($ageSeconds) . ')',
            'cpu_details' => 'Load 1m '
                . $this->formatNullableDecimal($latest->load_avg_1m)
                . ' | ' . ($latest->cpu_logical_cores ?? '-') . ' cores logicos',
            'memory_details' => $this->formatBytes($latest->memory_used_bytes)
                . ' / ' . $this->formatBytes($latest->memory_total_bytes),
            'disk_details' => $this->formatBytes($latest->disk_used_bytes)
                . ' / ' . $this->formatBytes($latest->disk_total_bytes),
            'network_details' => 'Leitura disco ' . $this->formatThroughput($latest->disk_read_bytes_per_sec)
                . ' | Gravacao ' . $this->formatThroughput($latest->disk_write_bytes_per_sec)
                . ' | ' . ($latest->process_count ?? 0) . ' processos',
            'collector_chart' => $history
                ->map(fn (SystemPerformanceMetric $metric): int => now()->diffInSeconds($metric->collected_at))
                ->all(),
            'cpu_chart' => $history
                ->map(fn (SystemPerformanceMetric $metric): float => round((float) $metric->cpu_usage_percent, 2))
                ->all(),
            'memory_chart' => $history
                ->map(fn (SystemPerformanceMetric $metric): float => round((float) $metric->memory_usage_percent, 2))
                ->all(),
            'disk_chart' => $history
                ->map(fn (SystemPerformanceMetric $metric): float => round((float) $metric->disk_usage_percent, 2))
                ->all(),
            'network_chart' => $history
                ->map(fn (SystemPerformanceMetric $metric): float => round($this->bytesToMegabytes($metric->network_received_bytes_per_sec), 2))
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getUtilizationTimeline(): array
    {
        $rows = $this->getRecentMetrics(self::HISTORY_POINTS);

        return [
            'labels' => $rows
                ->map(fn (SystemPerformanceMetric $metric): string => $metric->collected_at?->format('H:i:s') ?? '')
                ->all(),
            'cpu' => $rows
                ->map(fn (SystemPerformanceMetric $metric): float => round((float) $metric->cpu_usage_percent, 2))
                ->all(),
            'memory' => $rows
                ->map(fn (SystemPerformanceMetric $metric): float => round((float) $metric->memory_usage_percent, 2))
                ->all(),
            'disk' => $rows
                ->map(fn (SystemPerformanceMetric $metric): float => round((float) $metric->disk_usage_percent, 2))
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getThroughputTimeline(): array
    {
        $rows = $this->getRecentMetrics(self::HISTORY_POINTS);

        return [
            'labels' => $rows
                ->map(fn (SystemPerformanceMetric $metric): string => $metric->collected_at?->format('H:i:s') ?? '')
                ->all(),
            'network_received' => $rows
                ->map(fn (SystemPerformanceMetric $metric): float => round($this->bytesToMegabytes($metric->network_received_bytes_per_sec), 2))
                ->all(),
            'network_sent' => $rows
                ->map(fn (SystemPerformanceMetric $metric): float => round($this->bytesToMegabytes($metric->network_sent_bytes_per_sec), 2))
                ->all(),
            'disk_read' => $rows
                ->map(fn (SystemPerformanceMetric $metric): float => round($this->bytesToMegabytes($metric->disk_read_bytes_per_sec), 2))
                ->all(),
            'disk_write' => $rows
                ->map(fn (SystemPerformanceMetric $metric): float => round($this->bytesToMegabytes($metric->disk_write_bytes_per_sec), 2))
                ->all(),
        ];
    }

    /**
     * @return Builder<SystemPerformanceMetric>
     */
    public function getRecentSamplesQuery(): Builder
    {
        return SystemPerformanceMetric::query()->orderByDesc('collected_at');
    }

    /**
     * @return Collection<int, SystemPerformanceMetric>
     */
    protected function getRecentMetrics(int $limit): Collection
    {
        return SystemPerformanceMetric::query()
            ->latest('collected_at')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();
    }

    public function formatBytes(int | float | string | null $bytes): string
    {
        $value = max(0, (float) ($bytes ?? 0));
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $unitIndex = 0;

        while ($value >= 1024 && $unitIndex < count($units) - 1) {
            $value /= 1024;
            $unitIndex++;
        }

        return number_format($value, $unitIndex === 0 ? 0 : 2, ',', '.') . ' ' . $units[$unitIndex];
    }

    public function formatThroughput(int | float | string | null $bytesPerSecond): string
    {
        return $this->formatBytes($bytesPerSecond) . '/s';
    }

    protected function bytesToMegabytes(int | float | string | null $bytes): float
    {
        return max(0, (float) ($bytes ?? 0)) / 1024 / 1024;
    }

    protected function formatPercent(int | float | string | null $value): string
    {
        return number_format((float) ($value ?? 0), 2, ',', '.') . '%';
    }

    protected function formatNullableDecimal(int | float | string | null $value): string
    {
        if ($value === null) {
            return '-';
        }

        return number_format((float) $value, 2, ',', '.');
    }

    protected function formatAge(int $ageSeconds): string
    {
        if ($ageSeconds < 60) {
            return "ha {$ageSeconds}s";
        }

        $minutes = intdiv($ageSeconds, 60);
        $seconds = $ageSeconds % 60;

        return "ha {$minutes}m {$seconds}s";
    }
}
