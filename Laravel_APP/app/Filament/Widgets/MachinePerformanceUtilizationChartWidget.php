<?php

namespace App\Filament\Widgets;

use App\Services\SystemPerformanceMonitoringService;
use Filament\Widgets\ChartWidget;

class MachinePerformanceUtilizationChartWidget extends ChartWidget
{
    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 1;

    protected ?string $pollingInterval = '2s';

    protected ?string $heading = 'Uso de Recursos';

    protected ?string $description = 'CPU, memoria e disco nas ultimas amostras do coletor.';

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $timeline = app(SystemPerformanceMonitoringService::class)->getUtilizationTimeline();

        return [
            'datasets' => [
                [
                    'label' => 'CPU %',
                    'data' => $timeline['cpu'],
                    'borderColor' => '#f97316',
                    'backgroundColor' => 'rgba(249, 115, 22, 0.10)',
                    'fill' => false,
                    'tension' => 0.35,
                ],
                [
                    'label' => 'Memoria %',
                    'data' => $timeline['memory'],
                    'borderColor' => '#0ea5e9',
                    'backgroundColor' => 'rgba(14, 165, 233, 0.10)',
                    'fill' => false,
                    'tension' => 0.35,
                ],
                [
                    'label' => 'Disco %',
                    'data' => $timeline['disk'],
                    'borderColor' => '#ef4444',
                    'backgroundColor' => 'rgba(239, 68, 68, 0.10)',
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
                    'max' => 100,
                ],
            ],
        ];
    }
}
