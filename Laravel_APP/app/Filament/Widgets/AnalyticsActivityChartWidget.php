<?php

namespace App\Filament\Widgets;

use Filament\Widgets\ChartWidget;

class AnalyticsActivityChartWidget extends ChartWidget
{
    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected ?string $heading = 'Volume no intervalo';

    protected ?string $description = 'Serie temporal com eventos totais, eventos suspeitos e alertas no recorte consolidado.';

    public ?array $analysisSnapshot = null;

    protected function getType(): string
    {
        return 'line';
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
        return $this->analysisSnapshot['charts']['activity_timeline'] ?? [
            'labels' => [],
            'datasets' => [],
        ];
    }
}
