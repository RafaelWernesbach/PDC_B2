<?php

namespace App\Filament\Widgets;

use App\Services\SystemPerformanceMonitoringService;
use Filament\Widgets\ChartWidget;

class MachinePerformanceThroughputChartWidget extends ChartWidget
{
    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 1;

    protected ?string $pollingInterval = '2s';

    protected ?string $heading = 'Taxas de E/S';

    protected ?string $description = 'Rede e disco em MB/s para detectar bursts, gargalos e idle prolongado.';

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $timeline = app(SystemPerformanceMonitoringService::class)->getThroughputTimeline();

        return [
            'datasets' => [
                [
                    'label' => 'Rede RX',
                    'data' => $timeline['network_received'],
                    'borderColor' => '#22c55e',
                    'backgroundColor' => 'rgba(34, 197, 94, 0.10)',
                    'fill' => false,
                    'tension' => 0.35,
                ],
                [
                    'label' => 'Rede TX',
                    'data' => $timeline['network_sent'],
                    'borderColor' => '#3b82f6',
                    'backgroundColor' => 'rgba(59, 130, 246, 0.10)',
                    'fill' => false,
                    'tension' => 0.35,
                ],
                [
                    'label' => 'Disco leitura',
                    'data' => $timeline['disk_read'],
                    'borderColor' => '#a855f7',
                    'backgroundColor' => 'rgba(168, 85, 247, 0.10)',
                    'fill' => false,
                    'tension' => 0.35,
                ],
                [
                    'label' => 'Disco gravacao',
                    'data' => $timeline['disk_write'],
                    'borderColor' => '#f59e0b',
                    'backgroundColor' => 'rgba(245, 158, 11, 0.10)',
                    'fill' => false,
                    'tension' => 0.35,
                ],
            ],
            'labels' => $timeline['labels'],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    /**
     * @return array<string, mixed> | null
     */
    protected function getOptions(): ?array
    {
        return [
            'interaction' => [
                'mode' => 'index',
                'intersect' => false,
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'title' => [
                        'display' => true,
                        'text' => 'MB/s',
                    ],
                ],
            ],
        ];
    }
}
