<?php

namespace App\Filament\Widgets;

use Filament\Widgets\ChartWidget;

class AnalyticsEndpointsChartWidget extends ChartWidget
{
    protected static bool $isLazy = false;

    protected ?string $heading = 'Endpoints mais batidos';

    protected ?string $description = 'Comparativo rapido dos endpoints com maior volume dentro do recorte atual.';

    public ?array $analysisSnapshot = null;

    protected function getType(): string
    {
        return 'bar';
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
        return $this->analysisSnapshot['charts']['top_endpoints'] ?? [
            'labels' => [],
            'datasets' => [],
        ];
    }
}
