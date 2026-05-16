<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\MachinePerformanceOverviewStatsWidget;
use App\Filament\Widgets\MachinePerformanceRecentSamplesTableWidget;
use App\Filament\Widgets\MachinePerformanceThroughputChartWidget;
use App\Filament\Widgets\MachinePerformanceUtilizationChartWidget;
use BackedEnum;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class MachinePerformanceMonitoring extends Dashboard
{
    protected static string $routePath = 'machine-performance';

    public static function getNavigationGroup(): ?string
    {
        return 'Infraestrutura';
    }

    public static function getNavigationIcon(): string | BackedEnum | Htmlable | null
    {
        return Heroicon::OutlinedCpuChip;
    }

    public static function getNavigationLabel(): string
    {
        return 'Desempenho';
    }

    public static function getNavigationSort(): ?int
    {
        return 1;
    }

    public function getTitle(): string | Htmlable
    {
        return 'Desempenho da Maquina';
    }

    public function getSubheading(): string | Htmlable | null
    {
        return 'Amostras locais coletadas a cada 2 segundos pelo agente Python, prontas para evoluir para stream analytics com Flink.';
    }

    /**
     * @return array<class-string>
     */
    public function getWidgets(): array
    {
        return [
            MachinePerformanceOverviewStatsWidget::class,
            MachinePerformanceUtilizationChartWidget::class,
            MachinePerformanceThroughputChartWidget::class,
            MachinePerformanceRecentSamplesTableWidget::class,
        ];
    }

    /**
     * @return int | array<string, ?int>
     */
    public function getColumns(): int | array
    {
        return [
            'md' => 2,
            'xl' => 2,
        ];
    }
}
