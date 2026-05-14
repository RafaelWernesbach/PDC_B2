<?php

namespace App\Filament\Widgets;

use App\Services\SecurityMonitoringService;
use Filament\Widgets\ChartWidget;

class AlertSeverityChartWidget extends ChartWidget
{
    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 1;

    protected ?string $pollingInterval = '10s';

    protected ?string $heading = 'Severidade dos Alertas';

    protected ?string $description = 'Distribuicao dos alertas gerados nos ultimos 7 dias.';

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $breakdown = app(SecurityMonitoringService::class)->getAlertSeverityBreakdown();

        return [
            'datasets' => [
                [
                    'label' => 'Alertas',
                    'data' => $breakdown['values'],
                    'backgroundColor' => [
                        '#84cc16',
                        '#f59e0b',
                        '#f97316',
                        '#dc2626',
                    ],
                ],
            ],
            'labels' => $breakdown['labels'],
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    /**
     * @return array<string, mixed> | null
     */
    protected function getOptions(): ?array
    {
        return [
            'plugins' => [
                'legend' => [
                    'position' => 'bottom',
                ],
            ],
        ];
    }
}
