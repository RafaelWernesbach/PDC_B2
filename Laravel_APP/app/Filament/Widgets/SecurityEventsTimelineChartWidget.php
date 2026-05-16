<?php

namespace App\Filament\Widgets;

use App\Services\SecurityMonitoringService;
use Filament\Widgets\ChartWidget;

class SecurityEventsTimelineChartWidget extends ChartWidget
{
    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 1;

    protected ?string $pollingInterval = '10s';

    protected ?string $heading = 'Fluxo de Eventos';

    protected ?string $description = 'Volume horario das ultimas 24 horas.';

    protected string $color = 'warning';

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $timeline = app(SecurityMonitoringService::class)->getEventsTimeline();

        return [
            'datasets' => [
                [
                    'label' => 'Eventos',
                    'data' => $timeline['values'],
                    'borderColor' => '#d97706',
                    'backgroundColor' => 'rgba(217, 119, 6, 0.12)',
                    'fill' => true,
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
            'plugins' => [
                'legend' => [
                    'display' => false,
                ],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'ticks' => [
                        'precision' => 0,
                    ],
                ],
            ],
        ];
    }
}
