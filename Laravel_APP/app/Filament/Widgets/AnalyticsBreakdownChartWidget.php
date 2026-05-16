<?php

namespace App\Filament\Widgets;

use Filament\Widgets\ChartWidget;

class AnalyticsBreakdownChartWidget extends ChartWidget
{
    protected static bool $isLazy = false;

    protected ?string $heading = 'Composicao dos suspeitos';

    protected ?string $description = 'Distribuicao dos tipos de evento que mais puxaram a suspeita no intervalo analisado.';

    public ?array $analysisSnapshot = null;

    protected function getType(): string
    {
        return 'doughnut';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getCachedData(): array
    {
        return $this->getData();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        return $this->analysisSnapshot['charts']['suspicious_event_breakdown'] ?? [
            'labels' => [],
            'datasets' => [],
        ];
    }
}
